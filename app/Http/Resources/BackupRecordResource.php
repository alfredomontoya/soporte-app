<?php

namespace App\Http\Resources;

use App\Models\BackupRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BackupRecord */
class BackupRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BackupRecord $record */
        $record = $this->resource;

        return [
            'id' => $record->id,
            'filename' => $record->filename,
            'disk' => $record->disk,
            'size_bytes' => $record->size_bytes !== null ? (int) $record->size_bytes : null,
            'checksum' => $record->checksum,
            'status' => $record->status,
            'created_by' => $record->created_by,
            'backup_schedule_id' => $record->backup_schedule_id,
            'creator' => $record->creator === null ? null : [
                'id' => $record->creator->id,
                'name' => $record->creator->name,
            ],
            'finished_at' => $record->finished_at,
            'created_at' => $record->created_at,
            'can_restore' => $request->user()?->can('restore', $record) ?? false,
            'download_url' => route('api.backups.download', $record),
        ];
    }
}
