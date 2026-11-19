# Soporte Técnico

Aplicación de soporte técnico construida con Laravel 13 + Inertia 3 + React 19. Cubre desde el catálogo público y el chatbot de autogestión hasta la administración de técnicos, cotizaciones, solicitudes, agenda, bandeja de atención, integraciones y respaldos.

## Stack

| Capa          | Tecnología                                                      |
| ------------- | --------------------------------------------------------------- |
| Backend       | PHP 8.3, Laravel 13, Eloquent, Pest 4, Spatie Permission        |
| Frontend      | React 19, Inertia.js 3, TypeScript, Tailwind CSS 4, shadcn/ui   |
| Build         | Vite (vite-plus), pnpm, Wayfinder                               |
| Base de datos | MySQL (local), SQLite `:memory:` en pruebas                     |
| Autenticación | Laravel Fortify (registro, verificación, reset, 2FA y passkeys) |

## Funcionalidades

### Portal público

- Portada con tema futurista y carrusel automático/manual de los 3 servicios destacados, con transiciones direccionales suaves.
- Catálogo en `/servicios` con búsqueda, filtro por categoría, tarjetas de servicio, combos y promociones vigentes.
- Precios base mostrados como **“desde”**; el importe final siempre lo calcula el backend.
- Chatbot embebido en el catálogo y página dedicada en `/chat`, con precarga de servicio/categoría y traspaso a atención humana.
- Asistente técnico opcional: modo explícito con guías curadas, respuestas Gemini Flash-Lite y sugerencias de servicios activos. Nunca calcula precios ni crea solicitudes.

### Operación interna

- **Cotizaciones**: motor único de cálculo con precios vigentes, modalidad, transporte, visita a domicilio, descuentos, combos y topes configurables.
- **Solicitudes y agenda**: creación de solicitudes, programación de visitas por slots, asignación de técnicos y detección de solapamientos.
- **Bandeja**: conversaciones, asignación/aceptación, respuesta humana, respuestas rápidas y notificaciones.
- **Administración**: usuarios, clientes, técnicos, sucursales, catálogo, precios, promociones, combos, cupones y respaldos.
- **Integraciones**: WhatsApp y Messenger con driver `simulator` por defecto, webhooks firmados y proveedor de distancias simulado u OSRM.
- **Respaldos**: creación, restauración, programación, retención y Logs; comandos `backups:run` y `backups:prune` agendados en `routes/console.php`.

### Roles

Los permisos se siembran con `RolesAndPermissionsSeeder` usando Spatie Permission:

| Rol          | Alcance principal                                                                                                |
| ------------ | ---------------------------------------------------------------------------------------------------------------- |
| `admin`      | Administración completa del sistema, aprobación de cotizaciones y respaldos.                                     |
| `technician` | Ver agenda y asignaciones, registrar diagnósticos/observaciones/materiales y responder conversaciones asignadas. |
| `customer`   | Autoservicio: catálogo, precios, solicitudes, cotizaciones, historial y chat.                                    |

El acceso a rutas y endpoints sensibles se controla con middleware `permission:*`, policies y el middleware `EnsureUserIsActive`.

## Requisitos

- PHP 8.3 con extensiones MySQL, mbstring, XML, etc. (las del starter de Laravel).
- Composer 2.
- Node.js 22 y pnpm.
- MySQL con una base de datos llamada `soporte_app` (o ajustar `DB_*` en `.env`).

## Instalación

```bash
# 1. Dependencias, .env, APP_KEY, migraciones y build
composer setup

# 2. Datos base (roles, catálogo, promociones, sucursales, respuestas rápidas)
php artisan db:seed

# 3. Levantar el entorno de desarrollo
composer dev
```

`composer setup` copia `.env.example` a `.env`, genera la clave, ejecuta las migraciones e instala/compila el frontend. Si prefieres levantar solo el frontend, usa `pnpm dev`; la URL base es `http://localhost:8000`.

### Cuentas de demostración

El seeder de usuarios demo **solo se ejecuta cuando `APP_ENV=local`**:

| Correo                   | Contraseña | Rol           |
| ------------------------ | ---------- | ------------- |
| `admin@example.com`      | `password` | Administrador |
| `technician@example.com` | `password` | Técnico       |
| `customer@example.com`   | `password` | Cliente       |

> No uses estas credenciales en producción.

## Comandos útiles

| Comando                                                 | Descripción                                                     |
| ------------------------------------------------------- | --------------------------------------------------------------- |
| `composer dev`                                          | Entorno de desarrollo Laravel + Vite + cola + logs.             |
| `pnpm dev`                                              | Servidor de Vite para el frontend.                              |
| `pnpm run build`                                        | Build de producción de assets.                                  |
| `php artisan test --compact`                            | Suite completa de Pest.                                         |
| `composer test`                                         | Pint + PHPStan + pruebas.                                       |
| `composer ci:check`                                     | Chequeo de estilo TS, tipos y suite completa (lo que corre CI). |
| `pnpm run check` / `pnpm run types:check`               | Formato/lint y tipos de TypeScript.                             |
| `vendor/bin/pint --dirty --format agent`                | Formateo de archivos PHP modificados.                           |
| `php artisan wayfinder:generate --with-form`            | Regenera actions y routes tipados para el frontend.             |
| `php artisan backups:run` / `php artisan backups:prune` | Ejecución y limpieza manual de respaldos.                       |

Para que los respaldos programados funcionen, agrega el cron estándar de Laravel:

```cron
* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

## Configuración relevante

Las variables principales están en `.env.example`:

- **Moneda y negocio**: `SUPPORT_CURRENCY=BOB`, `SUPPORT_LOCALE=es`, tarifas de transporte, visita a domicilio, distancia máxima, vigencia de cotización y topes de descuento. Los impuestos están desactivados (`TAX_RATE=0`) hasta definir el régimen fiscal.
- **Integraciones**: `WHATSAPP_DRIVER`, `MESSENGER_DRIVER` y `MAPS_DRIVER` en `simulator` permiten operar sin credenciales. Para producción se configuran tokens, verify tokens, app secrets y IDs.
- **Respaldos**: rutas absolutas a `mysqldump`/`mysql` (`BACKUP_MYSQLDUMP_PATH`, `BACKUP_MYSQL_PATH`), disco, directorio, retención y timeout.
- **Carrusel**: `config/support.php` mapea los slugs de los servicios destacados con los SVG locales en `public/images/services/`. Un servicio puede overriding con su propio `image_path`.
- **Asistente técnico**: `AI_SUPPORT_ENABLED`, `AI_SUPPORT_DRIVER=null|gemini`, `GEMINI_API_KEY`, `GEMINI_MODEL`, `AI_SUPPORT_TIMEOUT`, `AI_SUPPORT_MAX_QUESTION_CHARS` y `AI_SUPPORT_MAX_PER_CONVERSATION`. El driver `null` responde solo con las guías locales, sin llamadas externas; las guías, el prompt y el filtro de dominio viven en `config/support.php`.

### Reglas de negocio importantes

- El precio mostrado públicamente es el `current_price` vigente con etiqueta “desde”.
- Todo total, descuento, transporte e impuesto se calcula en `App\Services\Pricing\QuotationEngine`; React nunca calcula importes finales.
- Las promociones y combos vigentes se filtran por fecha; las promociones de cliente no se muestran en el catálogo público.
- Los pagos se registran como contabilidad interna; no se procesan cobros en línea.

## Estructura principal

```text
app/
  Actions/            Acciones de dominio (catálogo, promociones, cotizaciones, agenda…)
  Http/Controllers/   Controladores API y ServiceCatalogController (páginas públicas)
  Models/             Modelos Eloquent
  Policies/           Autorización por rol/permiso
  Services/           Motores de precios, chatbot, mensajería, distancias y respaldos
database/
  factories/          Factories para pruebas y seeders
  seeders/            Roles, catálogo, promociones, sucursales y usuarios demo
resources/js/
  components/         Componentes compartidos (carrusel, chat, UI)
  pages/              Páginas Inertia (welcome, services, dashboard, admin, …)
  types/              Tipos compartidos de props y entidades
public/images/        Arte SVG local del carrusel
tests/Feature/        Pruebas de endpoints, policies, motores, integraciones y UI
```

## Rutas públicas

| Ruta              | Descripción                                                         |
| ----------------- | ------------------------------------------------------------------- |
| `/`               | Portada con carrusel de servicios top.                              |
| `/servicios`      | Catálogo con buscador, categorías, combos, promociones y chat.      |
| `/chat`           | Conversación con el asistente.                                      |
| `/api/chat/*`     | Inicio, consulta, mensajes y solicitud de humano (throttle 60/min). |
| `/api/webhooks/*` | Webhooks de WhatsApp y Messenger (throttle 120/min, sin CSRF).      |

El resto de rutas requieren autenticación; muchas además revisan permisos específicos.

## Pruebas y CI

La suite está escrita en Pest y usa SQLite en memoria. GitHub Actions ejecuta `composer setup` y `composer ci:check` en push a `main` y en pull requests. Antes de finalizar cambios se recomienda:

```bash
vendor/bin/pint --dirty --format agent
pnpm run check
pnpm run types:check
pnpm run build
php artisan test --compact
```

## Notas de despliegue

Para producción: configurar `.env` con `APP_ENV=production`, `APP_DEBUG=false`, credenciales reales de MySQL e integraciones; ejecutar `composer install --optimize-autoloader --no-dev`, `pnpm run build`, `php artisan migrate --force`, `php artisan config:cache`, `route:cache`, `view:cache` y `event:cache`. No ejecutar el seeder de usuarios demo fuera de `local`.
