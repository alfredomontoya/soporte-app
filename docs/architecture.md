# Arquitectura del sistema de soporte técnico

## 1. Stack y convenciones

| Capa | Tecnología |
| --- | --- |
| Backend | Laravel 13, PHP 8.3 |
| Base de datos | MySQL 8.4 (producción y local), SQLite en memoria para pruebas |
| Frontend | React 19 + TypeScript + Inertia 3 + Tailwind 4 + shadcn/ui |
| Auth | Fortify (starter kit React) + Spatie Laravel Permission 8.5 |
| Pruebas | Pest 4.7 |
| Build | Vite 7 vía `vp` (pnpm) |

Los identificadores de clases, métodos, tablas y columnas son en inglés; la documentación comercial y la interfaz son en español.

## 2. Estructura de directorios

Se conserva la estructura estándar de Laravel en lugar de crear `app/Domain/**`. El prompt maestro lo permite explícitamente: *"La estructura definitiva debe adaptarse a las convenciones de Laravel sin crear directorios innecesarios"*. La modularización se logra por dominio dentro de los directorios canónicos:

```text
app/
├── Enums (archivos sueltos en app/)   # Role, RequestStatus, QuotationStatus, ...
├── Actions/Catalog/                    # Altas y versiones de catálogo y tarifas
├── Actions/Promotions/                 # Altas de promociones, combos y cupones
├── Actions/Quotations/                 # Crear, revisar, cambiar estado y canjear
├── Contracts/                          # DistanceProvider
├── Data/                               # DTOs de entrada/salida del motor y descuentos
├── Exceptions/                         # PricingException, DistanceProviderException
├── Http/Controllers/Api/               # Catálogo, tarifas, cotizaciones, promociones (JSON)
├── Http/Requests/                      # Validación y autorización por endpoint
├── Http/Resources/                     # Serialización plana de respuestas
├── Models/                             # 40 modelos Eloquent, uno por tabla de negocio
├── Policies/                           # Autorización por recurso
├── Providers/                          # AppServiceProvider (índice MySQL, JSON sin wrapper, driver de mapas)
├── Services/Distance/                  # Simulador y OSRM
├── Services/Pricing/                   # Motor de cotización, motor de descuentos, precios y parámetros
└── Actions/Fortify/                    # Acciones de autenticación del starter kit

config/
├── permission.php                      # Spatie (guard 'web')
└── support.php                         # Tarifas, integraciones y backups

database/
├── migrations/                         # Esquema completo (22 migraciones)
├── seeders/                            # Roles, catálogo, promociones y usuarios demo
└── factories/                          # Factories para pruebas de dominio

docs/                                   # Esta documentación y el motor de cotizaciones
resources/js/                           # Starter kit React/Inertia
tests/Feature/
├── Catalog/                            # API de catálogo y tarifas
├── Pricing/                            # Distancias, motor de cotización y descuentos
├── Promotions/                         # API de promociones, combos y cupones
├── Quotations/                         # API de cotizaciones
└── Policies/, Seeders/, Settings/, Auth/ ...
```

## 3. Módulos y tablas responsables

| Módulo (fase) | Tablas principales |
| --- | --- |
| Usuarios y roles (1/4) | `users`, `roles`, `permissions`, `model_has_roles`, `role_has_permissions` |
| Clientes | `customers`, `customer_addresses` |
| Catálogo (2) | `service_categories`, `services`, `service_tasks`, `modalities`, `service_modalities`, `service_prices`, `diagnostic_prices`, `pricing_settings`, `additional_charges` |
| Promociones (3) | `promotions`, `promotion_services`, `promotion_modalities`, `combos`, `combo_items`, `combo_modalities`, `coupons`, `coupon_services`, `coupon_redemptions` |
| Conversaciones y chatbot (5/6) | `channels`, `conversations`, `messages`, `conversation_assignments`, `webhook_events` |
| Solicitudes (7) | `service_requests`, `request_items`, `equipment`, `request_status_history`, `service_visits` |
| Técnicos y agenda (8) | `technicians`, `technician_specialties`, `technician_availability` |
| Cotizaciones (2/3) | `quotations`, `quotation_items`, `quotation_approvals` |
| Pagos | `payments`, `payment_receipts` |
| Notificaciones | `notifications`, `notification_preferences` |
| Backups | `backup_records`, `backup_schedules`, `backup_logs` |
| Auditoría | `audit_logs` |

La tabla `coupon_redemptions` se crea en la migración de cotizaciones porque referencia a `quotations`. En Fase 3 se agregaron los pivotes `promotion_modalities`, `combo_modalities` y `coupon_services`, y las columnas de alcance y canje en `promotions`, `combos`, `coupons` y `quotations`.

## 4. Roles y permisos

Roles definidos en `App\Role`: `admin`, `technician`, `customer`. `RolesAndPermissionsSeeder` registra 42 permisos en el guard `web` (18 de administrador, 13 de técnico, 11 de cliente).

| Rol | Responsabilidad |
| --- | --- |
| `admin` | Catálogo, tarifas, promociones, usuarios, conversaciones, cotizaciones, agenda, reportes, integraciones, backups y restauración. |
| `technician` | Ver agenda y solicitudes asignadas, registrar diagnóstico/observaciones/fotos/materiales, proponer trabajos adicionales y finalizar el trabajo. |
| `customer` | Ver catálogo y precios, solicitar servicios y cotizaciones, responder cotizaciones, chatear, pedir atención humana y consultar su historial. |

Las policies traducen esos permisos en decisiones por recurso:

- `ServiceRequestPolicy`: administrador gestiona todo; técnico solo lo asignado; cliente solo lo propio.
- `QuotationPolicy`: el cliente ve las suyas y no puede aprobar; administra el envío y la revisión; nadie puede aprobar dos veces una cotización `accepted` ni revisar una versión `accepted`/`superseded`.
- `ConversationPolicy`: aplica el traspaso bot → humano y bloquea conversaciones `closed`.
- `BackupRecordPolicy`: solo administrador, y solo restaura backups `completed`.

No se usa un método `before()` con bypass de administrador: las reglas de estado se aplican también al administrador.

## 5. Decisiones de diseño

1. **Estado de conversación sin tabla propia.** El estado actual vive en `conversations.status`; la transición se observa en `messages` y `conversation_assignments`. Evita una tabla de estados que solo duplicaría datos.
2. **Precios con versión temporal.** `service_prices` y `diagnostic_prices` tienen `valid_from`/`valid_to`. Cada `quotation_item` guarda `unit_price_snapshot`, de modo que una cotización aceptada nunca cambia si se actualiza una tarifa.
3. **Cotizaciones versionadas.** `unique(service_request_id, version)` permite reemitir una cotización sin sobrescribir la anterior.
4. **Plataformas en modo simulador.** WhatsApp, Messenger y mapas usan `driver = simulator` por defecto en `config/support.php`; no se requieren tokens para trabajar en local.
5. **Integridad referencial deliberada.** `restrictOnDelete` en catálogo y clientes referencedos; `cascadeOnDelete` en hijos dependientes; `nullOnDelete` en auditoría e historial para conservar el registro.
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
16. **Chatbot guiado determinista.** El flujo del chatbot será de pasos fijos con opciones del catálogo, sin conversación libre ni IA generativa. El estado se persiste en `conversations`/`messages` y la transición a humano sigue `ConversationPolicy`.
17. **Múltiples sucursales (decisión confirmada, implementación pendiente).** Requiere una tabla `branches` (nombre, dirección, coordenadas, horario, `is_active`), `service_requests.branch_id`, el origen de distancia tomado de la sucursal de la solicitud y el snapshot de la sucursal en la cotización. Mientras no se implemente, `BRANCH_LATITUDE`/`BRANCH_LONGITUDE` representan una única sucursal y son un placeholder.
18. **Integraciones en simulador confirmadas.** No hay tokens de WhatsApp Business Cloud ni de Messenger; `WHATSAPP_DRIVER`, `MESSENGER_DRIVER` y `MAPS_DRIVER` permanecen en `simulator` hasta que existan credenciales reales.
19. **Despliegue Windows + XAMPP.** El objetivo es Windows con XAMPP (Apache/MySQL/PHP). Se mantienen las mitigaciones ya aplicadas (límite de índice de MySQL, rutas absolutas para `mysqldump`/`mysql`) y no se asume Linux ni Laravel Cloud.

## 6. Mapeo de fases

- **Fase 1 (completada):** módulos, relaciones, migraciones, modelos, roles, seeders y documentación.
- **Fase 2 (implementada):** catálogo administrable, tarifas con vigencia, modalidades, transporte, motor centralizado de cotizaciones y API JSON. Detalle en `docs/quotations.md`.
- **Fase 3 (implementada):** promociones, combos, cupones, descuento manual autorizado y canje al aceptar. Detalle en `docs/promotions.md`.
- Fases 4 en adelante: UI, chatbot, solicitudes, agenda, notificaciones, pagos y backups.

Las fases posteriores **no** están implementadas y requieren autorización explícita para iniciarse.

## 7. Verificación

- `php artisan test --compact`: 111 pruebas, 377 aserciones (incluye las 12 del motor de descuentos y las 7 de la API de promociones).
- `vendor/bin/phpstan analyse --memory-limit=1G --no-progress`: 0 errores.
- `vendor/bin/pint --dirty --format agent` y `pnpm run types:check`: sin cambios pendientes/errores.
- Migraciones de Fase 3 (`2026_11_18_100000`, `..._100100`, `..._100200`) aplicadas y seeders ejecutados en MySQL local.
