# Canales externos: WhatsApp y Messenger

La Fase 8 conecta WhatsApp Business Cloud y Facebook Messenger con el mismo motor del chatbot web. No hay lógica de negocio duplicada: los webhooks solo identifican al contacto y entregan el texto a `ChatbotEngine`; las respuestas salen por un transporte propio del canal.

## 1. Modos de operación

| Integración | Driver por defecto | Driver real | Requiere credenciales |
| ----------- | ------------------ | ----------- | --------------------- |
| WhatsApp    | `simulator`        | `cloud`     | Sí                    |
| Messenger   | `simulator`        | `graph`     | Sí                    |

Con `simulator` no se llama a Meta: `SimulatorChannelTransport` registra cada envío en el log y en memoria, lo que permite probar el flujo completo sin tokens. En producción se cambia el driver y se configuran los secretos.

```dotenv
WHATSAPP_DRIVER=cloud
WHATSAPP_TOKEN=...
WHATSAPP_VERIFY_TOKEN=...
WHATSAPP_APP_SECRET=...
WHATSAPP_PHONE_NUMBER_ID=...
WHATSAPP_GRAPH_VERSION=v21.0

MESSENGER_DRIVER=graph
MESSENGER_TOKEN=...
MESSENGER_VERIFY_TOKEN=...
MESSENGER_APP_SECRET=...
MESSENGER_PAGE_ID=...
MESSENGER_GRAPH_VERSION=v21.0
```

`WHATSAPP_APP_SECRET` y `MESSENGER_APP_SECRET` son los secretos de la app de Meta. Si están vacíos, el webhook acepta el evento pero lo guarda con `signature_valid = false`; en producción deben estar siempre configurados.

## 2. Endpoints

| Método | Ruta                      | Uso                                  |
| ------ | ------------------------- | ------------------------------------ |
| GET    | `/api/webhooks/whatsapp`  | Verificación `hub.challenge` de Meta |
| POST   | `/api/webhooks/whatsapp`  | Recepción de mensajes de WhatsApp    |
| GET    | `/api/webhooks/messenger` | Verificación `hub.challenge` de Meta |
| POST   | `/api/webhooks/messenger` | Recepción de mensajes de Messenger   |

Las rutas viven en el grupo `web`, pero están excluidas de CSRF porque Meta autentica con la firma `X-Hub-Signature-256`. El grupo aplica `throttle:120,1`.

### Verificación de suscripción

Meta llama una vez con `hub.mode=subscribe`, `hub.verify_token` y `hub.challenge`. El controlador compara el token con `support.integrations.{canal}.verify_token` y devuelve el challenge como texto plano. Un token incorrecto responde `403`.

### Firma de los eventos

Cada POST se valida con HMAC-SHA256 sobre el cuerpo crudo:

```text
sha256=HMAC_SHA256(raw_body, app_secret)
```

La comparación usa `hash_equals`. Una firma inválida responde `403` y no crea conversaciones ni eventos.

## 3. Flujo de entrada

```text
POST /api/webhooks/{canal}
        │
        ▼
ChannelWebhookController@receive
        │  valida firma
        ▼
InboundMessageProcessor
        │  extrae id externo, contacto y texto
        ▼
WebhookEventStore.begin(channel, external_id)
        │  si ya fue procesado → no hace nada
        ▼
Conversation (channel_id + external_contact_id)
        │  si no existe o está cerrada → ChatbotEngine::startOnChannel
        ▼
ChatbotEngine::handle(..., externalMessageId)
        │
        ▼
OutboundMessenger → ChannelTransport
```

### Identidad del contacto

- WhatsApp: `external_contact_id` es el `wa_id` (teléfono) y el `Customer` se crea con ese teléfono.
- Messenger: `external_contact_id` es el PSID; el `Customer` queda sin teléfono y con nombre `Cliente Messenger`.
- Si ya existe una conversación abierta para ese canal y contacto, se reutiliza. Si está `closed`, se abre una nueva conservando el mismo `Customer`.
- El nombre visible se toma del perfil de WhatsApp (`contacts[].profile.name`) cuando está disponible.

No se agregó una tabla de identidades externas: la pareja `(channel_id, external_contact_id)` en `conversations` es suficiente para esta fase y mantiene el modelo pequeño.

### Idempotencia

Cada mensaje entrante se registra en `webhook_events` con `unique(channel, external_id)`:

- Si el evento ya tiene `processed_at`, el reintento de Meta responde `200` con `processed: 0` y no duplica nada.
- Si el evento quedó fallido, el reintento vuelve a procesarlo e incrementa `attempts`.
- `messages.external_id` guarda el id del proveedor y el motor también evita duplicar el texto si el evento se reintenta después de guardarlo.

## 4. Flujo de salida

`OutboundMessenger` resuelve el canal de la conversación:

- `web`: no hace nada; la respuesta vive en la interfaz del chat.
- `whatsapp` / `messenger`: obtiene el transporte configurado y envía el texto al `external_contact_id`.

El envío ocurre en dos puntos:

1. Cada mensaje del bot dentro de `ChatbotEngine::say()`.
2. Cada respuesta de un agente desde `ConversationController@message`.

Un fallo del proveedor no borra el mensaje ya guardado: `OutboundMessenger` captura la excepción, la reporta y devuelve `false`. El mensaje sigue visible en la bandeja y en el historial.

### Contrato de transporte

```php
interface ChannelTransport
{
    public function send(string $recipient, string $body): void;
}
```

Implementaciones:

| Clase                       | Destino                                                        |
| --------------------------- | -------------------------------------------------------------- |
| `SimulatorChannelTransport` | Log y arreglo en memoria (singleton para pruebas)              |
| `WhatsAppTransport`         | `POST graph.facebook.com/{version}/{phone_number_id}/messages` |
| `MessengerTransport`        | `POST graph.facebook.com/{version}/{page_id}/messages`         |

`ChannelTransportFactory` decide según `support.integrations.{canal}.driver`.

## 5. Menús en canales de texto

WhatsApp y Messenger no reciben los botones de la interfaz web. Para que el flujo siga siendo usable:

- `ChatbotEngine` agrega las opciones como lista numerada al texto saliente.
- `InboundMessageProcessor` traduce una respuesta numérica al `value` de la opción del último mensaje del bot (`category:1`, `menu:human`, `confirm:yes`, etc.).
- Si el número no corresponde a ninguna opción, el texto se entrega sin cambios.

Los mensajes guardados en `messages.body` conservan el texto original; las opciones siguen en `messages.metadata.options` para la UI web.

## 6. Seguridad

- Firma HMAC obligatoria cuando hay `app_secret`.
- Token de verificación distinto por canal.
- Webhooks fuera de CSRF y con límite de 120 peticiones por minuto.
- Los secretos viven solo en `.env`; `config/support.php` los lee con `env()`.
- El webhook no recibe importes: cualquier cotización se calcula en el backend.
- Las respuestas de error de Meta se registran en `webhook_events.error` y en el log de Laravel.

## 7. Pruebas

`tests/Feature/Channels/` cubre:

- Verificación `hub.challenge` y rechazo de token incorrecto.
- Rechazo de firma inválida sin crear datos.
- Alta de cliente, conversación y respuesta del bot en WhatsApp.
- Alta de contacto anónimo y respuesta en Messenger.
- Reintento del mismo evento sin duplicar mensajes ni envíos.
- Reutilización de la conversación abierta para mensajes posteriores.
- Mensajes `is_echo` ignorados.
- Envío por simulador y por los drivers reales con `Http::fake`.
- Respuesta de agente entregada al canal externo.
- Conversaciones web sin llamadas a transportes externos.

## 8. Puesta en producción

1. Crear la app en Meta y configurar WhatsApp Business Cloud y/o la página de Messenger.
2. Exponer el dominio con HTTPS público.
3. Registrar los webhooks:
    - WhatsApp: `https://{dominio}/api/webhooks/whatsapp` con el campo `messages`.
    - Messenger: `https://{dominio}/api/webhooks/messenger` con `messages` y `messaging_postbacks`.
4. Copiar `verify_token` y `app_secret` al `.env`.
5. Configurar `WHATSAPP_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`, `MESSENGER_TOKEN` y `MESSENGER_PAGE_ID`.
6. Cambiar `WHATSAPP_DRIVER=cloud` y `MESSENGER_DRIVER=graph`.
7. Ejecutar `php artisan config:clear` (o `optimize:clear`) y verificar los envíos en el log antes de desactivar el simulador.
