# Atención humana

La Fase 7 conecta el chatbot con el equipo de soporte: cuando el cliente pide un asesor, la conversación entra en una bandeja compartida, se asigna a un técnico y se responde desde el panel. El bot deja de contestar mientras una persona es responsable del caso.

## 1. Ciclo de vida

`App\ConversationStatus` define los estados y `ConversationPolicy` las transiciones permitidas:

| Estado            | Significado                                                       |
| ----------------- | ----------------------------------------------------------------- |
| `bot`             | El asistente responde automáticamente.                            |
| `human_requested` | El cliente pidió un asesor; la conversación espera en la bandeja. |
| `assigned`        | Un técnico o administrador tomó el caso.                          |
| `in_progress`     | El responsable ya envió al menos una respuesta.                   |
| `closed`          | La conversación terminó y no admite más mensajes.                 |

```text
bot ──"Hablar con un técnico"──▶ human_requested ──tomar/asignar──▶ assigned
                                                                       │
                                                              responder│
                                                                       ▼
                                                                 in_progress
                                                                       │
                                          devolver al bot ◀────────────┤
                                                                       │
                                                             cerrar    ▼
                                                                    closed
```

- **Tomar conversación:** un técnico solo puede aceptar conversaciones sin asignar o ya asignadas a él. Un administrador puede tomar cualquiera que no esté cerrada.
- **Asignar:** requiere el permiso `assign technicians` y valida que el destinatario pueda responder conversaciones. Se registra en `conversation_assignments` y se notifica al asignado.
- **Responder:** el primer mensaje del responsable mueve la conversación a `in_progress` y marca como leídos los mensajes del cliente.
- **Devolver al bot:** libera la asignación, reinicia `bot_state` en el paso de categoría y el asistente vuelve a responder.
- **Cerrar:** libera la asignación, guarda `closed_at` y bloquea nuevos mensajes (`respond` devuelve `403`).

Cada asignación libera la anterior (`released_at`) para conservar el historial sin duplicar responsables activos.

## 2. Permisos

| Acción                       | Administrador (`view conversations`) | Técnico (`respond assigned conversations`) |
| ---------------------------- | ------------------------------------ | ------------------------------------------ |
| Ver la bandeja               | Todas las conversaciones             | Pendientes sin asignar y las suyas         |
| Tomar una conversación       | Cualquiera no cerrada                | Solo pendientes o propias                  |
| Asignar a otro responsable   | Sí (`assign technicians`)            | No                                         |
| Responder                    | Cualquiera no cerrada                | Solo las asignadas a él                    |
| Devolver al bot / cerrar     | Cualquiera no cerrada                | Solo las asignadas a él                    |
| Gestionar respuestas rápidas | Sí                                   | Solo lectura                               |

La bandeja se filtra en el backend: un técnico nunca recibe conversaciones de otros compañeros aunque manipule los parámetros de la URL. Los clientes no tienen acceso a los endpoints ni a la página.

## 3. Endpoints

Todos viven en el grupo `web` (por eso requieren CSRF) y devuelven JSON. Las rutas de staff están protegidas por `permission:view conversations|respond assigned conversations`.

| Método | Ruta                                              | Acción                                   |
| ------ | ------------------------------------------------- | ---------------------------------------- |
| GET    | `/api/conversations`                              | Lista paginada con filtros e indicadores |
| GET    | `/api/conversations/agents`                       | Responsables activos para asignar        |
| GET    | `/api/conversations/{conversation}`               | Detalle con historial de mensajes        |
| POST   | `/api/conversations/{conversation}/accept`        | Tomar la conversación                    |
| POST   | `/api/conversations/{conversation}/assign`        | Asignar a otro responsable               |
| POST   | `/api/conversations/{conversation}/messages`      | Enviar respuesta del asesor              |
| POST   | `/api/conversations/{conversation}/read`          | Marcar mensajes del cliente como leídos  |
| POST   | `/api/conversations/{conversation}/return-to-bot` | Devolver el caso al bot                  |
| POST   | `/api/conversations/{conversation}/close`         | Cerrar la conversación                   |

`GET /api/conversations` acepta `status`, `scope` (`pending`, `mine`), `priority`, `search` y `page`. La respuesta paginada agrega `summary` con `pending`, `mine` y `unread` calculados sobre el alcance visible del usuario.

`ConversationResource` incluye cliente, canal, responsable, último mensaje, `unread_count` y `waiting_minutes` (minutos desde el último mensaje del cliente sin respuesta).

Cuando la conversación pertenece a WhatsApp o Messenger, cada respuesta del asesor también se entrega al contacto externo mediante `OutboundMessenger`; si el proveedor falla, el mensaje permanece en el historial y el error se registra. Ver `docs/channels.md`.

## 4. Notificaciones

Se usa el canal `database` de Laravel; no hay Reverb ni Pusher. Las clases viven en `app/Notifications`:

| Notificación              | Cuándo se envía                                              | Destinatarios                         |
| ------------------------- | ------------------------------------------------------------ | ------------------------------------- |
| `HumanSupportRequested`   | El cliente pide atención humana desde el chatbot.            | Staff activo con permiso de respuesta |
| `ConversationAssigned`    | Un administrador asigna la conversación.                     | El responsable asignado               |
| `CustomerMessageReceived` | El cliente escribe mientras un humano tiene la conversación. | El responsable asignado               |

Cada notificación guarda `title`, `body`, `conversation_id`, `url`, `level` y la fecha. El staff se resuelve consultando primero los permisos existentes en la base de datos, de modo que el chatbot no falla en instalaciones sin seed.

### Campana e historial

- `HandleInertiaRequests` comparte `notifications` con `unread_count` y las últimas cinco entradas.
- `NotificationBell` (en `app-sidebar-header`) muestra el contador, permite marcar todas como leídas y navega a la conversación. Se refresca cada 30 segundos.
- `/notificaciones` es el centro con historial paginado, marcas individuales y la acción "marcar todas como leídas".
- Solo el dueño puede marcar una notificación; un identificador ajeno responde `404`.

| Método | Ruta                                     | Acción                              |
| ------ | ---------------------------------------- | ----------------------------------- |
| GET    | `/api/notifications`                     | Historial paginado + `unread_count` |
| POST   | `/api/notifications/{notification}/read` | Marcar una como leída               |
| POST   | `/api/notifications/read-all`            | Marcar todas como leídas            |

## 5. Respuestas rápidas

`quick_responses` guarda plantillas reutilizables (`title`, `body`, `sort_order`, `is_active`). El seeder deja seis plantillas base (saludo, solicitud de datos, fotos, disponibilidad, registro y cierre).

- Lectura: cualquier usuario que pueda responder conversaciones.
- Creación y edición: permiso `respond conversations` (administrador).
- "Eliminar" desactiva la plantilla (`is_active = false`) en lugar de borrarla, para no romper el historial.

| Método | Ruta                                   | Acción               |
| ------ | -------------------------------------- | -------------------- |
| GET    | `/api/quick-responses?active_only=1`   | Listar plantillas    |
| POST   | `/api/quick-responses`                 | Crear plantilla      |
| PATCH  | `/api/quick-responses/{quickResponse}` | Editar plantilla     |
| DELETE | `/api/quick-responses/{quickResponse}` | Desactivar plantilla |

## 6. Frontend

`resources/js/pages/inbox/index.tsx` implementa la bandeja en dos columnas (lista + hilo) que colapsa a una vista en móvil:

- Tarjetas de resumen para pendientes, conversaciones propias y mensajes sin leer.
- Búsqueda con retardo de 300 ms, filtros por estado y alcance, y paginación.
- Actualización automática cada 15 segundos (lista e hilo) y botón "Actualizar" manual.
- Acciones de tomar, asignar, devolver al bot y cerrar, con diálogos de confirmación para las destructivas.
- Compositor con `Enter` para enviar, `Shift+Enter` para salto de línea y selector de respuestas rápidas.
- Gestión de plantillas desde el mismo diálogo para administradores.
- Skeletons, estados vacíos, reintento ante errores, toasts y etiquetas accesibles.

`resources/js/lib/http.ts` centraliza las peticiones JSON autenticadas: agrega `Accept`, `X-Requested-With` y el token CSRF leído de la cookie `XSRF-TOKEN`. La bandeja, la campana y el centro de notificaciones lo reutilizan.

## 7. Pruebas

`tests/Feature/Inbox/ConversationInboxTest.php` (21 pruebas) cubre:

- Listado por rol, filtros, búsqueda e indicadores de pendientes.
- Toma de conversaciones y rechazo de casos ajenos.
- Asignación con validación del destinatario y notificación.
- Respuesta, marcado de leídos y bloqueo tras el cierre.
- Devolución al bot con reinicio del flujo.
- CRUD de respuestas rápidas y permisos de técnico.
- Notificaciones: listado, marcas de leídas, aislamiento por usuario y avisos de handoff.
- Acceso a las páginas de bandeja y notificaciones.

## 8. Pendientes

- Entrega en tiempo real: hoy la actualización es por polling; se evaluará Reverb/Pusher si el negocio lo aprueba.
- Notificaciones por correo o WhatsApp para el cliente cuando su caso cambia de estado.
- Métricas históricas de atención (tiempo de primera respuesta, carga por técnico) para reportes.
