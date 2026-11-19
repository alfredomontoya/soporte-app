<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupManager;
use Illuminate\Console\Command;

class PruneBackupsCommand extends Command
{
    /** @var string */
    protected $signature = 'backups:prune {--days= : Días de retención (por defecto BACKUP_RETENTION_DAYS)}';

    /** @var string */
    protected $description = 'Elimina respaldos vencidos y marca ejecuciones abandonadas como fallidas';

    public function handle(BackupManager $manager): int
    {
        $days = $this->option('days');
        $retention = is_numeric($days) ? max(1, (int) $days) : null;

        $stale = $manager->failStaleRunning();
        $deleted = $manager->prune($retention);

        $this->components->info("Ejecuciones abandonadas marcadas como fallidas: {$stale}.");
        $this->components->info("Respaldos eliminados por retención: {$deleted}.");

        return self::SUCCESS;
    }
}
