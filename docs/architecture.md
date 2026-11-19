# Arquitectura del sistema de soporte técnico

## 1. Stack y convenciones

| Capa          | Tecnología                                                     |
| ------------- | -------------------------------------------------------------- |
| Backend       | Laravel 13, PHP 8.3                                            |
| Base de datos | MySQL 8.4 (producción y local), SQLite en memoria para pruebas |
| Frontend      | React 19 + TypeScript + Inertia 3 + Tailwind 4 + shadcn/ui     |
| Auth          | Fortify (starter kit React) + Spatie Laravel Permission 8.5    |
| Pruebas       | Pest 4.7                                                       |
| Build         | Vite 7 vía `vp` (pnpm)                                         |

Los identificadores de clases, métodos, tablas y columnas son en inglés; la documentación comercial y la interfaz son en español.

## 2. Estructura de directorios

Se conserva la estructura estándar de Laravel en lugar de crear `app/Domain/**`. El prompt maestro lo permite explícitamente: _"La estructura definitiva debe adaptarse a las convenciones de Laravel sin crear directorios innecesarios"_. La modularización se logra por dominio dentro de los directorios canónicos:

```text
app/
├── Enums (archivos sueltos en app/)   # Role, RequestStatus, QuotationStatus, ChannelType, ...
├── Actions/Admin/                     # Altas y bajas de usuarios, clientes, técnicos y sucursales
├── Actions/Catalog/                   # Altas y versiones de catálogo y tarifas
├── Actions/Promotions/                # Altas de promociones, combos y cupones
├── Actions/Quotations/                # Crear, revisar, cambiar estado y canjear
├── Actions/ServiceRequests/           # Crear solicitudes y sincronizar ítems
├── Contracts/                         # DistanceProvider, ChannelTransport, DatabaseDumper, DatabaseRestorer
├── Data/                              # DTOs de entrada/salida del motor y descuentos
├── Exceptions/                        # PricingException, DistanceProviderException, ChannelTransportException, BackupException
├── Http/Controllers/Api/              # Catálogo, tarifas, cotizaciones, bandeja, notificaciones y webhooks
├── Http/Controllers/DashboardController.php # Indicadores por rol (Inertia)
├── Http/Requests/                     # Validación y autorización por endpoint
├── Http/Resources/                    # Serialización plana de respuestas
├── Models/                            # 43 modelos Eloquent, uno por tabla de negocio
├── Policies/                          # Autorización por recurso
├── Providers/                         # AppServiceProvider (índice MySQL, JSON sin wrapper, drivers)
├── Services/Backup/                   # Dump MySQL, restauración, retención y programación
├── Services/Chatbot/                  # Motor conversacional determinista
├── Services/Distance/                 # Simulador y OSRM
├── Services/Messaging/                # Transports, procesamiento de webhooks y envío saliente
├── Services/Pricing/                  # Motor de cotización, motor de descuentos, precios y parámetros
└── Actions/Fortify/                   # Acciones de autenticación del starter kit

config/
├── permission.php                     # Spatie (guard 'web')
└── support.php                        # Tarifas, integraciones y backups

database/
├── migrations/                        # Esquema completo (27 migraciones)
├── seeders/                           # Roles, catálogo, promociones, sucursales, respuestas rápidas y usuarios demo
└── factories/                         # Factories para pruebas de dominio

docs/                                   # Esta documentación y el motor de cotizaciones
resources/js/                           # Starter kit React/Inertia + páginas de administración
tests/Feature/
├── Admin/                              # Usuarios, clientes, técnicos, sucursales y dashboard
├── Catalog/                            # API de catálogo y tarifas
├── Channels/                           # Webhooks, idempotencia y transports de WhatsApp/Messenger
├── Chatbot/                            # Flujo guiado del chat web
├── Inbox/                              # Bandeja de atención humana y notificaciones
├── Pricing/                            # Distancias, motor de cotización y descuentos
├── Promotions/                         # API de promociones, combos y cupones
├── Quotations/                         # API de cotizaciones
├── Backups/                            # Dump, restauración, retención, programación y API
└── Policies/, Seeders/, Settings/, Auth/ ...
```

## 3. Módulos y tablas responsables

| Módulo (fase)                | Tablas principales                                                                                                                                                     |
| ---------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Usuarios y roles (1/4)       | `users`, `roles`, `permissions`, `model_has_roles`, `role_has_permissions`                                                                                             |
| Clientes                     | `customers`, `customer_addresses`                                                                                                                                      |
| Sucursales (4)               | `branches`                                                                                                                                                             |
| Catálogo (2)                 | `service_categories`, `services`, `service_tasks`, `modalities`, `service_modalities`, `service_prices`, `diagnostic_prices`, `pricing_settings`, `additional_charges` |
| Promociones (3)              | `promotions`, `promotion_services`, `promotion_modalities`, `combos`, `combo_items`, `combo_modalities`, `coupons`, `coupon_services`, `coupon_redemptions`            |
| Conversaciones y chatbot (6) | `channels`, `conversations` (`public_token`, `bot_state`, `external_contact_id`), `messages` (`metadata`, `external_id`), `conversation_assignments`, `webhook_events` |
| Atención humana (7)          | `quick_responses` y la tabla `notifications` del canal `database`                                                                                                      |
| Canales externos (8)         | `conversations.external_contact_id`, `messages.external_id`, `webhook_events`                                                                                          |
| Solicitudes (7)              | `service_requests` (incluye `branch_id`), `request_items`, `equipment`, `request_status_history`, `service_visits`                                                     |
| Técnicos y agenda (8)        | `technicians`, `technician_specialties`, `technician_availability`                                                                                                     |
| Cotizaciones (2/3/4)         | `quotations`, `quotation_items`, `quotation_approvals`                                                                                                                 |
| Pagos                        | `payments`, `payment_receipts`                                                                                                                                         |
| Notificaciones               | `notifications`, `notification_preferences`                                                                                                                            |
| Backups                      | `backup_records`, `backup_schedules`, `backup_logs`                                                                                                                    |
| Auditoría                    | `audit_logs`                                                                                                                                                           |

La tabla `coupon_redemptions` se crea en la migración de cotizaciones porque referencia a `quotations`. En Fase 3 se agregaron los pivotes `promotion_modalities`, `combo_modalities` y `coupon_services`, y las columnas de alcance y canje en `promotions`, `combos`, `coupons` y `quotations`. En Fase 8 se agregó `conversations.external_contact_id` con índice `(channel_id, external_contact_id)`.

## 4. Roles y permisos

Roles definidos en `App\Role`: `admin`, `technician`, `customer`. `RolesAndPermissionsSeeder` registra 43 permisos en el guard `web` (19 de administrador, 13 de técnico, 11 de cliente).

| Rol          | Responsabilidad                                                                                                                                 |
| ------------ | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| `admin`      | Catálogo, tarifas, promociones, usuarios, conversaciones, cotizaciones, agenda, reportes, integraciones, backups y restauración.                |
| `technician` | Ver agenda y solicitudes asignadas, registrar diagnóstico/observaciones/fotos/materiales, proponer trabajos adicionales y finalizar el trabajo. |
| `customer`   | Ver catálogo y precios, solicitar servicios y cotizaciones, responder cotizaciones, chatear, pedir atención humana y consultar su historial.    |

Las policies traducen esos permisos en decisiones por recurso:

- `ServiceRequestPolicy`: administrador gestiona todo; técnico solo lo asignado; cliente solo lo propio.
- `UserPolicy`, `CustomerPolicy`, `TechnicianPolicy` y `BranchPolicy`: la administración exige los permisos `manage users`, `manage customers`, `manage technicians` y `manage branches`; las lecturas necesarias para operar (por ejemplo, el catálogo de sucursales activas) quedan disponibles para usuarios autenticados.
- `QuotationPolicy`: el cliente ve las suyas y no puede aprobar; administra el envío y la revisión; nadie puede aprobar dos veces una cotización `accepted` ni revisar una versión `accepted`/`superseded`.
- `ConversationPolicy`: aplica el traspaso bot → humano; los técnicos ven pendientes sin asignar y sus propios casos, aceptan solo pendientes o propios, responden solo lo asignado y no pueden actuar sobre conversaciones `closed`.
- `QuickResponsePolicy`: lectura para cualquier agente; creación, edición y desactivación solo con `respond conversations` (administrador).
- `BackupRecordPolicy`: solo administrador, y solo restaura backups `completed`.

No se usa un método `before()` con bypass de administrador: las reglas de estado se aplican también al administrador.

## 5. Decisiones de diseño

1. **Estado de conversación sin tabla propia.** El estado actual vive en `conversations.status`; la transición se observa en `messages` y `conversation_assignments`. Evita una tabla de estados que solo duplicaría datos.
2. **Precios con versión temporal.** `service_prices` y `diagnostic_prices` tienen `valid_from`/`valid_to`. Cada `quotation_item` guarda `unit_price_snapshot`, de modo que una cotización aceptada nunca cambia si se actualiza una tarifa.
3. **Cotizaciones versionadas.** `unique(service_request_id, version)` permite reemitir una cotización sin sobrescribir la anterior.
4. **Plataformas en modo simulador.** WhatsApp, Messenger y mapas usan `driver = simulator` por defecto en `config/support.php`; no se requieren tokens para trabajar en local.
5. **Integridad referencial deliberada.** `restrictOnDelete` en catálogo y clientes referenciados; `cascadeOnDelete` en hijos dependientes; `nullOnDelete` en auditoría e historial para conservar el registro.
6. **Límite de índice de MySQL local.** WAMP aplica un máximo de 1000 bytes; `Schema::defaultStringLength(100)` y nombres de índice cortos (`tech_availability_slot_unique`, `notification_pref_unique`) resuelven el problema sin cambiar el servidor.
7. **Cuentas demo solo en local.** `DatabaseSeeder` ejecuta `DemoUsersSeeder` únicamente cuando `app()->isLocal()`, para no publicar contraseñas conocidas.
8. **Importes calculados solo en backend.** Los endpoints de cálculo y emisión ignoran cualquier importe enviado por el cliente; el motor resuelve precios vigentes, distancias y parámetros desde la base de datos y `config/support.php`. Ver `docs/quotations.md`.
9. **Distancias de ruta, nunca línea recta.** `DistanceProvider` tiene un driver simulador por defecto y uno OSRM; la distancia manual solo se acepta con el permiso `configure integrations`.
10. **Parámetros administrables con fallback.** `PricingSettings` lee de `pricing_settings` y, si no existe la clave, de configuración; convierte los strings de `.env` a booleanos con `filter_var` (`'false'` no es `true`).
11. **JSON sin envoltorio.** `JsonResource::withoutWrapping()` mantiene las respuestas API planas para React.
12. **Descuentos deterministas y auditables.** `DiscountEngine` aplica descuento global heredado, promociones por `id`, cupón y descuento manual en ese orden; las reglas no acumulables se omiten si ya hay otra y todas quedan acotadas por `discount.max_percent`/`discount.max_amount`. Cada rechazo se explica en el snapshot.
13. **El descuento manual requiere autorización real.** No basta con que el cliente envíe un autorizador: el motor vuelve a comprobar `approve quotations` contra la base de datos y la cotización guarda quién autorizó y por qué.
14. **Canje al aceptar, no al cotizar.** Los usos de cupones y promociones se consumen cuando la cotización pasa a `accepted`, leyendo el snapshot inmutable, de modo que los borradores y rechazos no agotan campañas.
15. **Impuestos configurables y pagos internos.** Moneda BOB; los precios de catálogo son sin impuestos y una única tasa `tax.rate` (0 por ahora) se suma al total cuando el negocio active IVA/IT. `payments`/`payment_receipts` son solo registro contable interno: no hay pasarela de pago en línea por el momento.
16. **Chatbot guiado determinista (implementado en Fase 6).** El flujo es de pasos fijos con opciones del catálogo, sin conversación libre ni IA generativa. El estado se persiste en `conversations.bot_state`, el invitado reanuda con `conversations.public_token` y las burbujas/opciones se guardan en `messages.metadata`. El bot calcula con `QuotationEngine` pero solo crea la solicitud y la cotización al confirmar. Cuando la conversación pasa a `human_requested`, el motor guarda los mensajes y deja de responder. Detalle en `docs/chatbot-flow.md`.
17. **Múltiples sucursales (implementado en Fase 4).** `branches` guarda nombre, dirección, coordenadas, horario y `is_active`; `service_requests.branch_id` define el origen de la solicitud y `QuotationEngine` toma la distancia desde esa sucursal. La sucursal usada queda congelada en `calculation_snapshot.branch`. Si una solicitud histórica no tiene sucursal, se mantienen `BRANCH_LATITUDE`/`BRANCH_LONGITUDE` como respaldo de una sola sucursal.
18. **Integraciones en simulador confirmadas.** No hay tokens de WhatsApp Business Cloud ni de Messenger; `WHATSAPP_DRIVER`, `MESSENGER_DRIVER` y `MAPS_DRIVER` permanecen en `simulator` hasta que existan credenciales reales.
19. **Despliegue Windows + XAMPP.** El objetivo es Windows con XAMPP (Apache/MySQL/PHP). Se mantienen las mitigaciones ya aplicadas (límite de índice de MySQL, rutas absolutas para `mysqldump`/`mysql`) y no se asume Linux ni Laravel Cloud.
20. **Administración sobre la API JSON existente.** Las páginas Inertia de Fase 4 no duplican la lógica del backend: consumen los endpoints `/api/*` con `useHttp` para mutaciones y `fetch` para lecturas, y la navegación lateral se construye con los roles/permisos compartidos desde `HandleInertiaRequests`. Los formularios muestran errores de validación del backend y las acciones destructivas piden confirmación.
21. **Ciclo de vida explícito para solicitudes y visitas (implementado en Fase 5).** `ChangeServiceRequestStatusAction` concentra las transiciones (`approve`, `reject`, `needs_information`, `schedule`, `start`, `complete`, `deliver`, `cancel`), registra cada cambio en `request_status_history` y cierra visitas abiertas al cancelar o rechazar. `ScheduleVisitAction` valida técnico activo, disponibilidad por día/hora, solapamiento por franja y máximo diario antes de reservar o reprogramar; `ChangeVisitStatusAction` avanza la visita y sincroniza el estado de la solicitud. Los errores de flujo se exponen como `422` con un mensaje legible mediante `WorkflowException`.
22. **Atención humana con polling y notificaciones de base de datos (implementado en Fase 7).** La bandeja se actualiza cada 15 segundos y la campana cada 30; no se agregaron Reverb ni Pusher. Las notificaciones usan el canal `database` de Laravel (`HumanSupportRequested`, `ConversationAssigned`, `CustomerMessageReceived`) y se exponen en `/notificaciones` y en el encabezado. La asignación se audita en `conversation_assignments` liberando la anterior, y las respuestas rápidas se desactivan en lugar de borrarse. Detalle en `docs/human-support.md`.
23. **Canales externos con transports e idempotencia (implementado en Fase 8).** WhatsApp y Messenger comparten `ChatbotEngine`; el webhook solo identifica al contacto y entrega el texto. `ChannelTransport` abstrae el envío (`SimulatorChannelTransport`, `WhatsAppTransport`, `MessengerTransport`) y `ChannelTransportFactory` decide por driver. La identidad externa vive en `conversations.external_contact_id` (`wa_id` o PSID), sin tabla adicional. `WebhookEventStore` y `messages.external_id` evitan duplicados en reintentos. Las rutas están fuera de CSRF, validan `X-Hub-Signature-256` cuando hay `app_secret` y usan `throttle:120,1`. Detalle en `docs/channels.md`.
24. **Respaldos administrados con binarios nativos (implementado en Fase 9).** `DatabaseDumper` y `DatabaseRestorer` abstraen `mysqldump`/`mysql`; `BackupManager` crea el registro antes del dump, guarda tamaño y checksum SHA-256, registra cada operación en `backup_logs` y elimina el archivo si el dump falla. Solo los respaldos `completed` se restauran y la integridad se verifica antes de reemplazar la base. `BackupSchedulePlanner` calcula `next_run_at` para frecuencias diaria, semanal (lunes) y mensual (día 1); `backups:run` se ejecuta cada minuto y `backups:prune` diariamente aplicando la retención de cada programación. En Windows las rutas absolutas se configuran en `config/support.php` y la contraseña viaja por `MYSQL_PWD`, nunca en la línea de comandos. Detalle en `docs/backups.md`.

## 6. Mapeo de fases

- **Fase 1 (completada):** módulos, relaciones, migraciones, modelos, roles, seeders y documentación.
- **Fase 2 (implementada):** catálogo administrable, tarifas con vigencia, modalidades, transporte, motor centralizado de cotizaciones y API JSON. Detalle en `docs/quotations.md`.
- **Fase 3 (implementada):** promociones, combos, cupones, descuento manual autorizado y canje al aceptar. Detalle en `docs/promotions.md`.
- **Fase 4 (implementada):** autenticación y cuentas activas, roles/permisos, dashboard por rol, administración de usuarios, clientes, técnicos y sucursales, y navegación lateral condicionada por permisos.
- **Fase 5 (implementada):** registro y ciclo de vida de solicitudes, aprobación/rechazo, cotización asociada, asignación manual de técnicos, agenda de visitas por día con filtros, reprogramación, cancelación, control de disponibilidad y conflictos, e historial de estados.
- **Fase 6 (implementada):** chatbot web guiado sobre el catálogo y el motor de cotizaciones, con reanudación por token, transporte a domicilio, consulta de estado y atención humana. Detalle en `docs/chatbot-flow.md`.
- **Fase 7 (implementada):** bandeja de atención humana con toma y asignación de conversaciones, mensajería desde el panel, devolución al bot, cierre, notificaciones con historial y respuestas rápidas. Detalle en `docs/human-support.md`.
- **Fase 8 (implementada):** integración de WhatsApp Business Cloud y Messenger mediante webhooks verificados, idempotencia, transports simulados/reales y respuestas del bot y del agente por el canal externo. Detalle en `docs/channels.md`.
- **Fase 9 (implementada):** respaldos de base de datos con dump nativo, restauración controlada con verificación de checksum, programación diaria/semanal/mensual, retención automática, historial de operaciones y pantalla administrativa. Detalle en `docs/backups.md`.
- **Fase 10 (implementada):** pruebas integrales de regresión y optimización de consultas: agregados condicionales en el dashboard, filtrado en SQL y cupones cargados en el listado de cotizaciones, resumen de bandeja en una sola consulta, resolución por lote de precios de servicio, poda de respaldos por lotes, índices compuestos y aislamiento del chatbot por cliente. El suite usa `withoutVite()` y bloquea peticiones HTTP no simuladas.

Las fases posteriores a la 10 **no** están implementadas y requieren autorización explícita para iniciarse. Las pruebas de carga con Pest Stressless quedan fuera del alcance porque requieren instalar `pestphp/pest-plugin-stressless`.

## 7. Verificación

- `php artisan test --compact`: 237 pruebas, 1099 aserciones (incluye administración, dashboard por rol, motor de descuentos, API de promociones, flujo del chatbot, solicitudes, agenda de visitas, bandeja de atención humana, canales externos, respaldos y regresiones de autorización Fase 10).
- `vendor/bin/phpstan analyse --memory-limit=1G --no-progress`: 0 errores.
- `vendor/bin/pint --dirty --format agent`, `pnpm run types:check`, `pnpm run check` y `pnpm run build`: sin errores.
- Migraciones de Fase 3 (`2026_11_18_100000`, `..._100100`, `..._100200`), Fase 4 (`2026_11_18_124337`, `..._124338`), Fase 6 (`2026_11_18_130000`), Fase 7 (`2026_11_18_180931`), Fase 8 (`2026_11_18_191643`), Fase 9 (`2026_11_17_200900`) y Fase 10 (`2026_11_19_100000`) aplicadas y seeders ejecutados en MySQL local.
