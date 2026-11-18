# Instalación local

## Requisitos

- PHP 8.3+ con extensiones `pdo_mysql`, `pdo_sqlite`, `mbstring`, `intl`, `zip`
- Composer 2
- MySQL 8 (desarrollo actual: WAMP con MySQL 8.4.7; **despliegue objetivo: Windows + XAMPP**)
- Node + pnpm

> **Entorno de despliegue confirmado:** Windows con XAMPP (Apache/MySQL/PHP). Las rutas de ejemplo para binarios usan `C:\xampp\...`; en el equipo de desarrollo actual con WAMP equivalen a `C:\wamp64\...`.

## Pasos

```bash
cd D:\progra\soporte\soporte-app
composer install
pnpm install
cp .env.example .env
php artisan key:generate
```

Crear la base de datos:

```sql
CREATE DATABASE IF NOT EXISTS soporte_app
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Configurar `.env`:

```dotenv
DB_CONNECTION=mysql
DB_DATABASE=soporte_app
DB_USERNAME=root
DB_PASSWORD=
```

Migrar y sembrar:

```bash
php artisan migrate:fresh --force
php artisan db:seed --force
```

> `DemoUsersSeeder` solo se ejecuta con `APP_ENV=local`. Genera:
> `admin@example.com`, `technician@example.com`, `customer@example.com` (contraseña `password`).

Levantar la aplicación:

```bash
composer run dev
```

### Wayfinder y assets

Los archivos de `resources/js/actions` y `resources/js/routes` se generan automáticamente con el plugin de Vite. Si faltan (por ejemplo, al trabajar sin el servidor de desarrollo), regenérelos con:

```bash
php artisan wayfinder:generate --with-form
```

Para producción, compile los assets con `pnpm run build`.

## Configuración específica del entorno

### MySQL con límite de índice de 1000 bytes

`AppServiceProvider::boot()` aplica `Schema::defaultStringLength(100)` y las migraciones usan nombres de índice cortos. No es necesario modificar la configuración del servidor MySQL.

### Binarios de backup

`config/support.php` lee rutas absolutas desde el entorno porque `mysqldump` y `mysql` no están en el `PATH` de Windows. Ejemplo para XAMPP (despliegue objetivo):

```dotenv
BACKUP_MYSQLDUMP_PATH=C:\xampp\mysql\bin\mysqldump.exe
BACKUP_MYSQL_PATH=C:\xampp\mysql\bin\mysql.exe
```

En el equipo de desarrollo con WAMP:

```dotenv
BACKUP_MYSQLDUMP_PATH=C:\wamp64\bin\mysql\mysql8.4.7\bin\mysqldump.exe
BACKUP_MYSQL_PATH=C:\wamp64\bin\mysql\mysql8.4.7\bin\mysql.exe
```

En `.env.example` estas variables se dejan vacías a propósito.

### Integraciones simuladas

```dotenv
WHATSAPP_DRIVER=simulator
MESSENGER_DRIVER=simulator
MAPS_DRIVER=simulator
```

No se necesitan tokens mientras los drivers sigan en modo simulador. Decisión confirmada: no hay tokens de WhatsApp Business Cloud ni de Messenger, así que se mantiene el simulador.

## Verificación

```bash
php artisan test --compact
vendor/bin/phpstan analyse --no-progress
pnpm run types:check
pnpm run check
vendor/bin/pint --dirty --format agent
```

Los tests usan SQLite en memoria (`phpunit.xml`), por lo que no afectan la base de datos local `soporte_app`.
