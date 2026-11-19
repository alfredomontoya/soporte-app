# Base de datos

Motor: MySQL 8.4 (`utf8mb4` / `utf8mb4_unicode_ci`). Base local: `soporte_app`. Pruebas: SQLite `:memory:` con `RefreshDatabase`.

## 1. Inventario de tablas de negocio

### Identidad y permisos

| Tabla                                                                                      | Propósito                                                                |
| ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------ |
| `users`                                                                                    | Cuentas. Añade `phone` e `is_active` sobre la migración del starter kit. |
| `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | Tablas de Spatie Permission (guard `web`).                               |

### Clientes

| Tabla                | Propósito                                                                                           |
| -------------------- | --------------------------------------------------------------------------------------------------- |
| `customers`          | Cliente con `user_id` opcional y único (clientes anónimos de chat no tienen cuenta). `softDeletes`. |
| `customer_addresses` | Direcciones con coordenadas y `is_default`.                                                         |

### Sucursales

| Tabla      | Propósito                                                                                                                                                             |
| ---------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `branches` | Sucursal con `code` único, dirección, ciudad, teléfono, coordenadas, horario e `is_active`. Es el origen del cálculo de transporte y el punto de atención del taller. |

### Catálogo y precios

| Tabla                | Propósito                                                                                                         |
| -------------------- | ----------------------------------------------------------------------------------------------------------------- |
| `service_categories` | Categorías con `slug` único y `sort_order`.                                                                       |
| `services`           | Servicio con descripción comercial, problemas que resuelve, inclusiones, exclusiones y requisitos. `softDeletes`. |
| `service_tasks`      | Tareas ordenadas de un servicio.                                                                                  |
| `modalities`         | `branch`, `pickup`, `home`.                                                                                       |
| `service_modalities` | Pivot servicio ↔ modalidad.                                                                                       |
| `service_prices`     | Historial de precios por servicio con vigencia.                                                                   |
| `diagnostic_prices`  | Precio del diagnóstico con vigencia.                                                                              |
| `pricing_settings`   | Parámetros de transporte y vigencia de cotización en JSON.                                                        |
| `additional_charges` | Cargos adicionales configurables.                                                                                 |

### Promociones

| Tabla                  | Propósito                                                                                                                            |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| `promotions`           | Descuento por porcentaje o monto fijo, alcance (`all`, `service`, `category`, `customer`), vigencia, mínimos, usos y acumulabilidad. |
| `promotion_services`   | Servicios afectados por una promoción.                                                                                               |
| `promotion_modalities` | Modalidades en las que aplica una promoción (vacío = todas).                                                                         |
| `combos`               | Paquete con precio individual, precio promocional, descuento calculado y vigencia.                                                   |
| `combo_items`          | Servicios del combo con cantidad.                                                                                                    |
| `combo_modalities`     | Modalidades en las que se ofrece un combo (vacío = todas).                                                                           |
| `coupons`              | Cupón con mínimo, tope, límites de uso, acumulabilidad y vigencia.                                                                   |
| `coupon_services`      | Servicios elegibles de un cupón (vacío = todos).                                                                                     |
| `coupon_redemptions`   | Canje por cliente y cotización (evita reutilización).                                                                                |

### Conversaciones

| Tabla                      | Propósito                                                                                             |
| -------------------------- | ----------------------------------------------------------------------------------------------------- |
| `channels`                 | `web`, `whatsapp`, `messenger`.                                                                       |
| `conversations`            | Estado actual, prioridad, agente asignado, `external_contact_id` (wa_id/PSID) y timestamps de cierre. |
| `messages`                 | Mensajes con `sender_type`, `sender_id`, `external_id` único (idempotencia de webhooks) y `is_read`.  |
| `conversation_assignments` | Historial de asignaciones con `assigned_at`/`released_at`.                                            |
| `webhook_events`           | Eventos externos con firma verificada, intentos y error. `unique(channel, external_id)`.              |

### Solicitudes y ejecución

| Tabla                     | Propósito                                                                                       |
| ------------------------- | ----------------------------------------------------------------------------------------------- |
| `service_requests`        | Solicitud con `code` único, `branch_id` opcional, modalidad, distancia y estado. `softDeletes`. |
| `request_items`           | Servicios o combos solicitados con cantidad.                                                    |
| `equipment`               | Equipo reparado (tipo, marca, modelo, serie).                                                   |
| `request_status_history`  | Transiciones `from_status` → `to_status` con actor.                                             |
| `service_visits`          | Visita programada, técnico, horario y estado.                                                   |
| `technicians`             | Perfil de técnico con `max_daily_visits`.                                                       |
| `technician_specialties`  | Especialidades por categoría.                                                                   |
| `technician_availability` | Franjas por día de semana.                                                                      |

### Cotizaciones y pagos

| Tabla                 | Propósito                                                                                                                                 |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `quotations`          | Importes calculados, moneda, vigencia, aceptación, aprobador, cupón y descuento manual autorizado. `unique(service_request_id, version)`. |
| `quotation_items`     | Conceptos con `unit_price_snapshot`, `discount_amount` y total.                                                                           |
| `quotation_approvals` | Decisiones de aprobación con nota.                                                                                                        |
| `payments`            | Pagos con método, estado y referencia externa. Por ahora solo registro contable interno, sin pasarela en línea.                           |
| `payment_receipts`    | Comprobantes con ruta, MIME, tamaño y checksum.                                                                                           |

### Transversales

| Tabla                                               | Propósito                                              |
| --------------------------------------------------- | ------------------------------------------------------ |
| `notifications`                                     | Notificaciones Laravel (`uuid` PK, `notifiable` morf). |
| `notification_preferences`                          | Preferencia por usuario, tipo y canal.                 |
| `backup_records`, `backup_schedules`, `backup_logs` | Respaldos, programación y trazabilidad.                |
| `audit_logs`                                        | Cambios críticos con actor, IP y user agent.           |

Tablas de infraestructura del starter kit: `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions`, `password_reset_tokens`, `passkeys`, `migrations`.

## 2. Relaciones principales

```text
users 1─0..1 customers ─1..* customer_addresses
                       └─1..* service_requests ─1..* request_items
                                               ├─1..* equipment
                                               ├─1..* request_status_history
                                               ├─1..* service_visits ─*─1 technicians ─1─1 users
                                               ├─1..* quotations ─1..* quotation_items
                                               │                 └─1..* quotation_approvals
                                               └─1..* payments ─1..* payment_receipts

branches ─1..* service_requests

service_categories ─1..* services ─1..* service_tasks
                            ├─*..* modalities (service_modalities)
                            ├─1..* service_prices
                            └─*..* promotions (promotion_services) / combos (combo_items)

channels ─1..* conversations ─1..* messages
                             └─1..* conversation_assignments ─*─1 users
```

## 3. Invariantes y decisiones

- **Precios inmutables por cotización.** `quotation_items.unit_price_snapshot` congela el precio; `quotations.currency` congela la moneda.
- **Sucursal de origen congelada.** `service_requests.branch_id` define el origen del transporte; `quotations.calculation_snapshot.branch` guarda código, nombre, dirección y coordenadas usados, de modo que mover o desactivar la sucursal no altera una cotización emitida.
- **Versiones de cotización.** Una misma solicitud puede tener varias versiones; la aceptación no reescribe la anterior.
- **Clientes anónimos.** `customers.user_id` es nullable y único: un cliente de WhatsApp o web puede no tener cuenta.
- **Identidad externa por canal.** `conversations.external_contact_id` guarda el `wa_id` de WhatsApp o el PSID de Messenger; la pareja `(channel_id, external_contact_id)` reutiliza la conversación abierta sin una tabla de identidades.
- **Idempotencia de webhooks.** `messages.external_id` y `webhook_events.(channel, external_id)` evitan duplicar eventos reenviados.
- **Sin tabla de estados de conversación.** `conversations.status` es la fuente de verdad; el historial se deriva de mensajes y asignaciones.
- **Canje único por cotización.** `coupon_redemptions` relaciona cupón, cliente y cotización; el canje se ejecuta al aceptar y es idempotente.
- **Descuento manual trazable.** `quotations` guarda importe, motivo y autorizador (`manual_discount_authorized_by`), y `audit_logs` registra `manual_discount_applied` y `discounts_redeemed`.
- **Auditoría durable.** Las FK de `audit_logs`, `request_status_history` y `backup_logs` usan `nullOnDelete` para no perder el registro aunque se elimine el actor.
- **Respaldos con archivo y checksum.** `backup_records` guarda `disk`, `path`, tamaño y `checksum` SHA-256; solo los registros `completed` pueden restaurarse. El archivo se elimina si el dump falla y la retención borra archivo y registro dejando el rastro en `backup_logs`.
- **Programación con próxima ejecución.** `backup_schedules` guarda `frequency`, `time`, `retention_days`, `is_active`, `last_run_at` y `next_run_at`; el planificador mantiene `next_run_at` sincronizado y lo limpia al desactivar la programación. `backup_records.backup_schedule_id` vincula cada respaldo automático con su programación para aplicar su retención.
- **Nombres de índice cortos.** MySQL local limita identificadores y tamaño de índice; ver `docs/architecture.md`.

## 4. Enums

`App\Role`, `ModalityType`, `ConversationStatus`, `RequestStatus`, `QuotationStatus`, `ChannelType`, `VisitStatus`, `DiscountType`, `DiscountScope`, `PaymentStatus`, `BackupStatus`, `BackupFrequency`. Todos son string-backed y sus valores coinciden con los guardados en las columnas `status`, `code`, `type`, etc.
