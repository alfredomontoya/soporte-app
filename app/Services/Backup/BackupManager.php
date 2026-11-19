<?php

namespace App\Services\Backup;

use App\BackupStatus;
use App\Contracts\DatabaseDumper;
use App\Contracts\DatabaseRestorer;
use App\Exceptions\BackupException;
use App\Models\BackupLog;
use App\Models\BackupRecord;
use App\Models\BackupSchedule;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Creates, restores, deletes and prunes database backups. */
class BackupManager
{
    public function __construct(
        private DatabaseDumper $dumper,
        private DatabaseRestorer $restorer,
    ) {}

    /**
     * Run a new dump and persist its metadata.
     *
     * The record always exists, even when the dump fails, so administrators
     * can see the failure in the history.
     */
    public function create(?User $user = null, ?BackupSchedule $schedule = null): BackupRecord
    {
        $disk = (string) config('support.backup.disk', 'local');
        $directory = trim((string) config('support.backup.directory', 'backups'), '/');
        $filename = 'backup-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.sql';
        $path = $directory === '' ? $filename : $directory.'/'.$filename;

        $record = BackupRecord::query()->create([
            'filename' => $filename,
            'disk' => $disk,
            'path' => $path,
            'status' => BackupStatus::RUNNING->value,
            'created_by' => $user?->id,
            'backup_schedule_id' => $schedule?->id,
        ]);

        $log = $this->startLog($record, $schedule, 'create', 'Respaldo en ejecución.', $user);

        try {
            $sql = $this->dumper->dump();

            if (! Storage::disk($disk)->put($path, $sql)) {
                throw new BackupException('No se pudo escribir el archivo del respaldo en el disco configurado.');
            }

            $record->forceFill([
                'size_bytes' => strlen($sql),
                'checksum' => hash('sha256', $sql),
                'status' => BackupStatus::COMPLETED->value,
                'finished_at' => now(),
            ])->save();

            $this->finishLog($log, BackupStatus::COMPLETED, 'Respaldo completado.');
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($path);

            $record->forceFill([
                'status' => BackupStatus::FAILED->value,
                'finished_at' => now(),
            ])->save();

            $this->finishLog($log, BackupStatus::FAILED, $this->message($exception));
        }

        return $record->refresh();
    }

    /**
     * Replace the current database with a completed backup.
     *
     * @throws BackupException
     */
    public function restore(BackupRecord $record, User $user): BackupLog
    {
        if ($record->status !== BackupStatus::COMPLETED->value) {
            throw new BackupException('Solo se pueden restaurar respaldos completados.');
        }

        $disk = Storage::disk($record->disk);

        if (! $disk->exists($record->path)) {
            throw new BackupException('El archivo del respaldo ya no está disponible en el disco.');
        }

        $sql = $disk->get($record->path);

        if ($record->checksum !== null && ! hash_equals($record->checksum, hash('sha256', $sql))) {
            throw new BackupException('La verificación de integridad del respaldo falló.');
        }

        $log = $this->startLog($record, null, 'restore', 'Restauración en ejecución.', $user);

        try {
            $this->restorer->restore($sql);
        } catch (Throwable $exception) {
            $this->finishLog($log, BackupStatus::FAILED, $this->message($exception));

            throw new BackupException($this->message($exception), previous: $exception);
        }

        $this->finishLog($log, BackupStatus::COMPLETED, 'Respaldo restaurado correctamente.');

        return $log->refresh();
    }

    /** Remove the file and its record, keeping the audit trail in backup_logs. */
    public function delete(BackupRecord $record, User $user): void
    {
        Storage::disk($record->disk)->delete($record->path);

        $log = $this->startLog($record, null, 'delete', "Respaldo {$record->filename} eliminado.", $user);
        $this->finishLog($log, BackupStatus::COMPLETED, "Respaldo {$record->filename} eliminado.");

        $record->delete();
    }

    /**
     * Delete backups older than their retention window.
     *
     * An explicit number applies to every record; otherwise each automatic
     * backup uses the retention of its schedule and manual backups use the
     * global default.
     *
     * @return int Number of records removed.
     */
    public function prune(?int $retentionDays = null): int
    {
        $override = $retentionDays !== null ? max(1, $retentionDays) : null;
        $defaultDays = max(1, (int) config('support.backup.retention_days', 30));

        $deleted = 0;

        BackupRecord::query()
            ->select(['id', 'filename', 'disk', 'path', 'created_at', 'backup_schedule_id'])
            ->with('schedule:id,retention_days')
            ->whereIn('status', [BackupStatus::COMPLETED->value, BackupStatus::FAILED->value])
            ->when(
                $override !== null,
                fn ($query) => $query->where('created_at', '<', now()->subDays((int) $override)),
            )
            ->chunkById(200, function ($records) use (&$deleted, $defaultDays, $override): void {
                foreach ($records as $record) {
                    $days = $override ?? $this->retentionDaysFor($record, $defaultDays);

                    if ($record->created_at->gte(now()->subDays($days))) {
                        continue;
                    }

                    Storage::disk($record->disk)->delete($record->path);

                    $log = $this->startLog($record, null, 'prune', "Respaldo {$record->filename} eliminado por retención de {$days} días.", null);
                    $this->finishLog($log, BackupStatus::COMPLETED, $log->message ?? '');

                    $record->delete();
                    $deleted++;
                }
            });

        return $deleted;
    }

    /**
     * Mark executions abandoned by a crashed process as failed.
     *
     * @return int Number of records updated.
     */
    public function failStaleRunning(int $hours = 12): int
    {
        $records = BackupRecord::query()
            ->where('status', BackupStatus::RUNNING->value)
            ->where('created_at', '<', now()->subHours($hours))
            ->get();

        foreach ($records as $record) {
            $record->forceFill([
                'status' => BackupStatus::FAILED->value,
                'finished_at' => now(),
            ])->save();

            $log = $this->startLog($record, null, 'create', 'Ejecución abandonada marcada como fallida.', null);
            $this->finishLog($log, BackupStatus::FAILED, 'La ejecución no terminó dentro del tiempo esperado.');
        }

        return $records->count();
    }

    /** Resolve the retention window of an automatic backup, or the default. */
    private function retentionDaysFor(BackupRecord $record, int $defaultDays): int
    {
        $schedule = $record->getRelation('schedule');

        if ($schedule instanceof BackupSchedule) {
            return max(1, (int) $schedule->retention_days);
        }

        return $defaultDays;
    }

    private function startLog(
        BackupRecord $record,
        ?BackupSchedule $schedule,
        string $action,
        string $message,
        ?User $user,
    ): BackupLog {
        return BackupLog::query()->create([
            'backup_record_id' => $record->id,
            'backup_schedule_id' => $schedule?->id,
            'action' => $action,
            'status' => BackupStatus::RUNNING->value,
            'message' => $message,
            'executed_by' => $user?->id,
            'executed_at' => now(),
        ]);
    }

    private function finishLog(BackupLog $log, BackupStatus $status, string $message): void
    {
        $log->forceFill([
            'status' => $status->value,
            'message' => $message,
            'executed_at' => now(),
        ])->save();
    }

    private function message(Throwable $exception): string
    {
        $message = trim($exception->getMessage());

        return $message === '' ? 'La operación de respaldo falló.' : $message;
    }
}
