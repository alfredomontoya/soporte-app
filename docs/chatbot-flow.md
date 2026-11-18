# Chatbot de soporte

El chatbot es un flujo **guiado y determinista**: no usa IA generativa ni lenguaje libre. El motor hace preguntas con opciones del catálogo real y todos los importes se calculan en el backend con `QuotationEngine`. Ver `docs/quotations.md`.

## 1. Canales

El mismo motor atiende los tres canales definidos en `App\ChannelType`:

| Canal     | Código      | Estado                                                          |
| --------- | ----------- | --------------------------------------------------------------- |
| Web       | `web`       | Implementado                                                    |
| WhatsApp  | `whatsapp`  | Webhook + transporte implementados (driver `simulator`/`cloud`) |
| Messenger | `messenger` | Webhook + transporte implementados (driver `simulator`/`graph`) |

La conversación web se crea desde `ChatbotController@start`. Para WhatsApp y Messenger el webhook identifica al contacto y llama a `ChatbotEngine::startOnChannel`, por lo que no hay lógica duplicada: solo cambia el transporte de entrada/salida. El detalle de configuración, firma, idempotencia y transports está en `docs/channels.md`.

## 2. Persistencia del estado

| Tabla / columna                     | Uso                                                                                     |
| ----------------------------------- | --------------------------------------------------------------------------------------- |
| `conversations.status`              | `bot`, `human_requested`, `assigned`, `in_progress`, `closed`                           |
| `conversations.bot_state` (JSON)    | Paso actual, selección de categoría/servicio/modalidad, dirección, distancia y datos    |
| `conversations.public_token`        | Token opaco de 48 caracteres que permite a un invitado reanudar su conversación         |
| `conversations.customer_id`         | Cliente vinculado (invitado creado como «Cliente web» o perfil del usuario autenticado) |
| `conversations.external_contact_id` | `wa_id` de WhatsApp o PSID de Messenger; identifica al contacto externo                 |
| `messages.metadata` (JSON)          | `kind` de la burbuja y `options` (opciones rápidas)                                     |
| `messages.external_id`              | Id del mensaje en el proveedor; evita duplicados en reintentos de webhooks              |
| `messages.sender_type`              | `bot`, `customer`, `agent`, `system`                                                    |

El estado se guarda después de cada mensaje, así que cerrar el navegador no pierde el avance: el frontend conserva el token en `localStorage` y llama a `GET /api/chat/{token}`.

## 3. Flujo

```text
Bienvenida + categorías
        │
Categoría ──► Servicio ──► Detalle del servicio
        │                        │
        │                        ▼
        │                    Modalidad
        │                   ┌────┴────┐
        │                   ▼         ▼
        │               Sucursal   Domicilio/recojo
        │                   │         │
        │                   │         ▼
        │                   │   Dirección + ubicación
        │                   │         │
        │                   ▼         ▼
        │                 Cotización (backend) ◄──┘
        │                        │
        │                        ▼
        │                Nombre ──► Teléfono ──► Correo (opcional)
        │                        │
        │                        ▼
        │                Confirmación ──► Solicitud + cotización
        │
        ├──► Consultar estado (código de solicitud)
        └──► Hablar con un técnico (atención humana)
```

### Pasos del motor

| Paso (`bot_state.step`) | Pregunta                          | Entrada aceptada                                |
| ----------------------- | --------------------------------- | ----------------------------------------------- |
| `category`              | Tipo de equipo                    | `category:{id}`, nombre o número de la lista    |
| `service`               | Servicio                          | `service:{id}`, nombre o número                 |
| `service_details`       | Precio, duración y alcance        | `details:continue`, `details:back`              |
| `modality`              | Forma de entrega                  | `modality:{id}`, nombre o número                |
| `address`               | Dirección (solo domicilio/recojo) | Texto, `latitud, longitud` o botón de ubicación |
| `quote`                 | Resumen calculado por el backend  | `quote:continue`, `quote:back`                  |
| `customer_name`         | Nombre completo                   | Texto de al menos 2 caracteres                  |
| `customer_phone`        | Teléfono                          | 6–30 caracteres numéricos y `+ - ( )`           |
| `customer_email`        | Correo (opcional)                 | Email válido u `omitir`                         |
| `confirm`               | Resumen de datos                  | `confirm:yes`, `confirm:no`                     |
| `completed`             | Acciones posteriores              | `menu:new`, `menu:lookup`, `menu:human`         |
| `lookup`                | Código de solicitud               | Código `SOL-…` o `menu:back`                    |
| `human`                 | Atención humana                   | Solo registra mensajes                          |

Las opciones rápidas viajan en `messages.metadata.options` como `{value, label}`; el frontend las muestra como botones y envía el `value`. En WhatsApp y Messenger el texto saliente incluye una lista numerada y el webhook traduce el número de vuelta al `value`.

## 4. Reglas de negocio

1. **Importes solo del backend.** `presentQuote` calcula con `QuotationEngine` y muestra el resultado; no persiste la cotización. La cotización se crea únicamente en la confirmación final (`finalize`).
2. **Cotización al confirmar.** `CreateQuotationAction` guarda versión, snapshot de precios y totales; la solicitud pasa a `quoted` y se registra en `request_status_history`.
3. **Transporte.** En modalidad domicilio se guarda `customer_addresses` y la distancia. Si el navegador comparte coordenadas, se usa el `DistanceProvider`; si no, en modo `simulator` se aplica `support.integrations.maps.simulated_distance_km`. El motor de cotización suma transporte y visita a domicilio.
4. **Sucursal.** La solicitud toma la primera sucursal activa (`branches.is_active`), igual que el resto del sistema, y el snapshot congela la sucursal usada.
5. **Invitados.** Se crea un `Customer` con nombre «Cliente web»; al finalizar se actualiza con los datos capturados. Los usuarios autenticados se vinculan a su `Customer` existente o se crea uno con sus datos. Los contactos externos usan su teléfono (WhatsApp) o quedan anónimos (Messenger).
6. **Atención humana.** `POST /api/chat/{token}/human` cambia el estado a `human_requested`, sube la prioridad a `high` y guarda el paso `human`. Mientras `conversations.status` no sea `bot`, el motor **guarda** los mensajes entrantes pero **no responde**: el asesor los ve en el panel.
7. **Reanudación.** El token es la única credencial del invitado; no se expone en listados ni en otras respuestas. Un token desconocido devuelve `404`.
8. **Errores de cálculo.** Si `QuotationEngine` lanza `PricingException`, el bot explica el motivo y reinicia el flujo sin dejar una solicitud a medias.
9. **Sin persistencia prematura.** Volver atrás o cambiar de modalidad reutiliza la misma solicitud en borrador (`ensureRequest`) hasta que el cliente confirma.
10. **Idempotencia externa.** Los webhooks registran cada evento en `webhook_events` y cada mensaje entrante en `messages.external_id`; un reintento de Meta no duplica mensajes ni respuestas.

## 5. Endpoints

Las rutas del chat viven en el grupo `web` (por eso requieren CSRF) y usan `throttle:60,1`. Los webhooks están excluidos de CSRF y usan `throttle:120,1`:

| Método | Ruta                         | Acción                         | Respuesta                            |
| ------ | ---------------------------- | ------------------------------ | ------------------------------------ |
| GET    | `/chat`                      | Página Inertia `chat/index`    | HTML                                 |
| POST   | `/api/chat`                  | Inicia conversación            | `201` con `ChatConversationResource` |
| GET    | `/api/chat/{token}`          | Reanuda conversación           | `ChatConversationResource`           |
| POST   | `/api/chat/{token}/messages` | Procesa un mensaje             | `ChatConversationResource`           |
| POST   | `/api/chat/{token}/human`    | Solicita atención humana       | `ChatConversationResource`           |
| GET    | `/api/webhooks/whatsapp`     | Verifica suscripción WhatsApp  | `hub.challenge` en texto plano       |
| POST   | `/api/webhooks/whatsapp`     | Recibe mensajes de WhatsApp    | `{ "processed": n }`                 |
| GET    | `/api/webhooks/messenger`    | Verifica suscripción Messenger | `hub.challenge` en texto plano       |
| POST   | `/api/webhooks/messenger`    | Recibe mensajes de Messenger   | `{ "processed": n }`                 |

`ChatConversationResource` devuelve `token`, `status`, `is_bot_active`, `step`, `request_code` y la lista de `messages` (`id`, `sender`, `body`, `kind`, `options`, `sent_at`).

`StoreChatMessageRequest` valida `message` (obligatorio, máximo 2000) y coordenadas opcionales (`latitude`/`longitude`, ambas o ninguna).

## 6. Frontend

`resources/js/pages/chat/index.tsx`:

- Sin layout de administración (se registra como `null` en `app.tsx`).
- Burbujas diferenciadas para bot, cliente y agente, con `aria-live`, `role="log"` y etiquetas accesibles.
- Opciones rápidas solo en el último mensaje del bot y mientras el bot está activo.
- Botón «Usar mi ubicación» cuando el paso es `address`; si el navegador lo niega, se puede escribir la dirección o las coordenadas.
- Indicador de escritura, skeleton inicial, reintento ante fallos y toasts de error.
- Entrada deshabilitada durante la atención humana con un aviso visible.
- Modo claro/oscuro heredado de las variables de Tailwind.

El cliente HTTP usa `fetch` con `X-XSRF-TOKEN` leído de la cookie `XSRF-TOKEN`, porque los endpoints públicos siguen pasando por el grupo `web` y Laravel exige CSRF en los POST.

## 7. Pruebas

`tests/Feature/Chatbot/ChatbotFlowTest.php` cubre:

- Apertura de la página y creación de la conversación web con menú de bienvenida.
- Reanudación por token y rechazo de tokens desconocidos.
- Flujo completo en sucursal hasta solicitud + cotización.
- Domicilio con transporte y visita a domicilio.
- Atención humana y silencio automático del bot.
- Consulta de estado por código.
- Vinculación de usuarios autenticados a su `Customer`.
- Validación de mensajes obligatorios y acotados.

`tests/Feature/Channels/` cubre los webhooks, la idempotencia y los transports de WhatsApp y Messenger. Ver `docs/channels.md`.

## 8. Pendientes

- Notificaciones al cliente cuando cambia el estado de su solicitud.
- Botones/listas interactivas nativas de WhatsApp en lugar de menús numerados.
- Adjuntos (imágenes, audio, documentos) en los canales externos.
