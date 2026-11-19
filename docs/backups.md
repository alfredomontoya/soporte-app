# Respaldos de base de datos

La Fase 9 agrega respaldos administrados de la base de datos MySQL, restauración controlada, programación automática, retención e historial. Todas las operaciones están restringidas al rol `admin` mediante los permisos `manage backups` y `restore backups`.

## 1. Componentes

| Componente                                  | Responsabilidad                                                  |
| ------------------------------------------- | ---------------------------------------------------------------- |
| `App\Contracts\DatabaseDumper`              | Contrato para generar un dump SQL.                               |
| `App\Contracts\DatabaseRestorer`            | Contrato para reemplazar la base con un dump.                    |
| `App\Services\Backup\MySqlDumper`           | Ejecuta `mysqldump` con `Symfony Process`.                       |
| `App\Services\Backup\MySqlRestorer`         | Ejecuta `mysql` y envía el SQL por `stdin`.                      |
| `App\Services\Backup\BackupManager`         | Crea, restaura, elimina, depura y marca ejecuciones abandonadas. |
| `App\Services\Backup\BackupSchedulePlanner` | Calcula `next_run_at` según la frecuencia.                       |
| `App\Services\Backup\BackupScheduleRunner`  | Ejecuta las programaciones vencidas.                             |
| `App\Exceptions\BackupException`            | Error legible de dump, restauración o integridad.                |

El contenedor resuelve ambos contratos hacia las implementaciones MySQL en `AppServiceProvider`. Las pruebas los reemplazan por fakes, por lo que no requieren binarios MySQL.

## 2. Configuración

Las rutas absolutas se configuran en `.env` y se exponen en `config/support.php`:

```dotenv
BACKUP_MYSQLDUMP_PATH=C:\wamp64\bin\mysql\mysql8.4.7\bin\mysqldump.exe
BACKUP_MYSQL_PATH=C:\wamp64\bin\mysql\mysql8.4.7\bin\mysql.exe
BACKUP_DISK=local
BACKUP_DIRECTORY=backups
BACKUP_RETENTION_DAYS=30
BACKUP_TIMEOUT=600
```

- En Windows no se asume que los binarios estén en el `PATH`; se usan rutas absolutas.
- La contraseña se pasa por la variable de entorno `MYSQL_PWD`, nunca como argumento de la línea de comandos.
- El dump se ejecuta con `--single-transaction`, `--quick`, `--no-tablespaces` y `utf8mb4`.
- `BACKUP_TIMEOUT` limita tanto el tiempo total como el tiempo de inactividad del proceso.
- Los archivos se guardan en el disco configurado (`local` por defecto) dentro del directorio indicado.

## 3. Creación y estados

`BackupManager::create()` crea primero el registro `backup_records` en estado `running` y un `backup_logs` de acción `create`. Después ejecuta el dump y:

- Si termina bien, guarda el archivo, calcula tamaño y checksum SHA-256, marca `completed` y cierra el log.
- Si falla, elimina el archivo parcial, marca `failed` y guarda el mensaje real en el log.

Estados posibles (`App\BackupStatus`): `running`, `completed`, `failed`.

Los respaldos `running` que superan 12 horas se consideran abandonados y `backups:prune` los marca como `failed`.

## 4. Restauración

Solo se restauran respaldos `completed`. Antes de ejecutar `mysql`, `BackupManager::restore()`:

1. Comprueba que el archivo exista en el disco.
2. Recalcula el SHA-256 y lo compara con el checksum guardado.
3. Envía el SQL a `mysql` por `stdin`.
4. Registra el resultado en `backup_logs` con acción `restore`.

La restauración reemplaza la base de datos completa, incluidas las tablas `backup_records`, `backup_logs` y `sessions`. Por eso puede cerrar sesiones activas y hacer que el historial vuelva al estado del respaldo. La interfaz advierte esta condición antes de confirmar.

Si la restauración falla, el log queda en `failed` y el endpoint responde `422` con `message` y `errors.backup`, de modo que la interfaz muestra el motivo real.

## 5. Programación

Cada fila de `backup_schedules` define:

- `frequency`: `daily`, `weekly` o `monthly`.
- `time`: hora `HH:MM`.
- `retention_days`: días de retención (1–3650).
- `is_active`, `last_run_at` y `next_run_at`.

`BackupSchedulePlanner` calcula la próxima ejecución:

- `daily`: todos los días a la hora indicada.
- `weekly`: cada lunes a la hora indicada.
- `monthly`: el día 1 de cada mes a la hora indicada.

Al crear o actualizar una programación se sincroniza `next_run_at`; si se desactiva, queda en `null`. `BackupScheduleRunner::runDue()` ejecuta solo las programaciones activas cuya fecha ya venció, crea el respaldo, registra `last_run_at` y avanza `next_run_at` para evitar repeticiones dentro del mismo minuto.

`routes/console.php` programa:

```php
Schedule::command('backups:run')->everyMinute()->withoutOverlapping();
Schedule::command('backups:prune')->dailyAt('03:30')->withoutOverlapping();
```

Comandos disponibles:

```bash
php artisan backups:run
php artisan backups:prune
php artisan backups:prune --days=90
```

## 6. Retención y limpieza

`backups:prune` ejecuta dos tareas:

1. Marca como `failed` las ejecuciones `running` con más de 12 horas.
2. Elimina los respaldos `completed` o `failed` cuyo tiempo de vida superó su retención.

La retención se resuelve así:

- Un respaldo automático usa `backup_schedules.retention_days` de su programación.
- Un respaldo manual usa `BACKUP_RETENTION_DAYS`.
- `php artisan backups:prune --days=N` fuerza una retención única para todos los registros.

Cada eliminación por retención deja un log con acción `prune` y el número de días aplicado. Los archivos también se eliminan del disco.

## 7. API

Todas las rutas viven bajo `auth`, `verified` y los permisos indicados.

| Método   | Ruta                                | Permiso           | Propósito                                             |
| -------- | ----------------------------------- | ----------------- | ----------------------------------------------------- |
| `GET`    | `/api/backups`                      | `manage backups`  | Lista paginada con búsqueda y filtro por estado.      |
| `GET`    | `/api/backups/summary`              | `manage backups`  | Totales, tamaño, último respaldo y próxima ejecución. |
| `POST`   | `/api/backups`                      | `manage backups`  | Genera un respaldo manual.                            |
| `GET`    | `/api/backups/{backup}/download`    | `manage backups`  | Descarga el archivo.                                  |
| `POST`   | `/api/backups/{backup}/restore`     | `restore backups` | Restaura un respaldo `completed`.                     |
| `DELETE` | `/api/backups/{backup}`             | `manage backups`  | Elimina archivo y registro.                           |
| `GET`    | `/api/backups/schedules`            | `manage backups`  | Lista programaciones.                                 |
| `POST`   | `/api/backups/schedules`            | `manage backups`  | Crea una programación.                                |
| `PATCH`  | `/api/backups/schedules/{schedule}` | `manage backups`  | Actualiza o activa/desactiva.                         |
| `DELETE` | `/api/backups/schedules/{schedule}` | `manage backups`  | Elimina una programación.                             |
| `GET`    | `/api/backups/logs`                 | `manage backups`  | Historial paginado con filtros.                       |

Los errores de creación o restauración devuelven `422` con:

```json
{
    "message": "mysqldump no está configurado.",
    "errors": { "backup": ["mysqldump no está configurado."] }
}
```

## 8. Interfaz

La página `admin/backups` se organiza en tres pestañas:

- **Respaldos**: tarjetas de resumen, búsqueda, filtro por estado, paginación y acciones de descarga, restauración y eliminación.
- **Programación**: alta, edición, activación/desactivación y eliminación de programaciones.
- **Historial**: actividad paginada con filtros por acción y estado.

El acceso aparece en el menú lateral de administración con el icono `DatabaseBackup` solo cuando el usuario tiene `manage backups`. Las acciones destructivas y la restauración piden confirmación explícita.

## 9. Pruebas

`tests/Feature/Backups` cubre:

- Creación exitosa y fallida, checksum, tamaño y logs.
- Restauración solo de `completed`, verificación de integridad y fallo del restaurador.
- Retención y marcado de ejecuciones abandonadas.
- Cálculo diario, semanal y mensual, y ejecución de programaciones vencidas.
- Comandos `backups:run` y `backups:prune`.
- Endpoints, validación, autorización y página Inertia.

Los tests enlazan fakes de `DatabaseDumper` y `DatabaseRestorer`; por eso no dependen de `mysqldump` ni de `mysql` reales.
