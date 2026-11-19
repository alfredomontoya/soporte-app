<?php

namespace App\Http\Resources;

use App\Models\BackupLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BackupLog */
class BackupLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BackupLog $log */
        $log = $this->resource;

        return [
            'id' => $log->id,
            'backup_record_id' => $log->backup_record_id,
            'backup_schedule_id' => $log->backup_schedule_id,
            'action' => $log->action,
            'action_label' => $this->actionLabel($log->action),
            'status' => $log->status,
            'message' => $log->message,
            'executed_by' => $log->executed_by,
            'executor' => $log->executor === null ? null : [
                'id' => $log->executor->id,
                'name' => $log->executor->name,
            ],
            'record' => $log->record === null ? null : [
                'id' => $log->record->id,
                'filename' => $log->record->filename,
            ],
            'schedule' => $log->schedule === null ? null : [
                'id' => $log->schedule->id,
                'frequency' => $log->schedule->frequency,
                'time' => $log->schedule->time,
            ],
            'executed_at' => $log->executed_at,
            'created_at' => $log->created_at,
        ];
    }

    private function actionLabel(string $action): string
    {
        return match ($action) {
            'create' => 'Creación',
            'restore' => 'Restauración',
            'delete' => 'Eliminación',
            'prune' => 'Limpieza por retención',
            default => $action,
        };
    }
}
