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
├── Models/                            # 40 modelos Eloquent, uno por tabla de negocio
├── Policies/                          # Autorización por recurso
├── Providers/                         # AppServiceProvider (límite de índice MySQL)
└── Actions/Fortify/                    # Acciones de autenticación del starter kit

config/
├── permission.php                      # Spatie (guard 'web')
└── support.php                         # Tarifas, integraciones y backups

database/
├── migrations/                         # Esquema completo (20 migraciones)
├── seeders/                            # Roles, catálogo y usuarios demo
└── factories/                          # Factories para pruebas de dominio

docs/                                   # Esta documentación
resources/js/                           # Starter kit React/Inertia
tests/Feature/                          # Seeders y policies
```

## 3. Módulos y tablas responsables

| Módulo (fase) | Tablas principales |
| --- | --- |
| Usuarios y roles (1/4) | `users`, `roles`, `permissions`, `model_has_roles`, `role_has_permissions` |
| Clientes | `customers`, `customer_addresses` |
| Catálogo (2) | `service_categories`, `services`, `service_tasks`, `modalities`, `service_modalities`, `service_prices`, `diagnostic_prices`, `pricing_settings`, `additional_charges` |
| Promociones (3) | `promotions`, `promotion_services`, `combos`, `combo_items`, `coupons`, `coupon_redemptions` |
| Conversaciones y chatbot (5/6) | `channels`, `conversations`, `messages`, `conversation_assignments`, `webhook_events` |
| Solicitudes (7) | `service_requests`, `request_items`, `equipment`, `request_status_history`, `service_visits` |
| Técnicos y agenda (8) | `technicians`, `technician_specialties`, `technician_availability` |
| Cotizaciones (2) | `quotations`, `quotation_items`, `quotation_approvals` |
| Pagos | `payments`, `payment_receipts` |
| Notificaciones | `notifications`, `notification_preferences` |
| Backups | `backup_records`, `backup_schedules`, `backup_logs` |
| Auditoría | `audit_logs` |

La tabla `coupon_redemptions` se crea en la migración de cotizaciones porque referencia a `quotations`.

## 4. Roles y permisos

Roles definidos en `App\Role`: `admin`, `technician`, `customer`. `RolesAndPermissionsSeeder` registra 42 permisos en el guard `web` (18 de administrador, 13 de técnico, 11 de cliente).

| Rol | Responsabilidad |
| --- | --- |
| `admin` | Catálogo, tarifas, promociones, usuarios, conversaciones, cotizaciones, agenda, reportes, integraciones, backups y restauración. |
| `technician` | Ver agenda y solicitudes asignadas, registrar diagnóstico/observaciones/fotos/materiales, proponer trabajos adicionales y finalizar el trabajo. |
| `customer` | Ver catálogo y precios, solicitar servicios y cotizaciones, responder cotizaciones, chatear, pedir atención humana y consultar su historial. |

Las policies traducen esos permisos en decisiones por recurso:

- `ServiceRequestPolicy`: administrador gestiona todo; técnico solo lo asignado; cliente solo lo propio.
- `QuotationPolicy`: el cliente ve las suyas y no puede aprobar; nadie puede aprobar dos veces una cotización `accepted`.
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

## 6. Mapeo de fases

- **Fase 1 (esta entrega):** módulos, relaciones, migraciones, modelos, roles, seeders y documentación.
- Fase 2: catálogo, tarifas y motor de cotizaciones (tablas ya creadas; lógica pendiente).
- Fase 3: promociones (tablas ya creadas; reglas pendientes).
- Fases 4 en adelante: UI, chatbot, solicitudes, agenda, notificaciones, pagos y backups.

Las fases posteriores **no** están implementadas y requieren autorización explícita para iniciarse.
