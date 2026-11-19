<?php

namespace App\Console\Commands;

use App\BackupStatus;
use App\Services\Backup\BackupScheduleRunner;
use Illuminate\Console\Command;

class RunBackupsCommand extends Command
{
    /** @var string */
    protected $signature = 'backups:run';

    /** @var string */
    protected $description = 'Ejecuta los respaldos automáticos cuya programación está vencida';

    public function handle(BackupScheduleRunner $runner): int
    {
        $records = $runner->runDue();

        if ($records === []) {
            $this->components->info('No hay respaldos programados pendientes.');

            return self::SUCCESS;
        }

        foreach ($records as $record) {
            $completed = $record->status === BackupStatus::COMPLETED->value;

            $this->components->{$completed ? 'info' : 'error'}(
                "{$record->filename}: ".($completed ? 'completado' : 'fallido'),
            );
        }

        return self::SUCCESS;
    }
}
