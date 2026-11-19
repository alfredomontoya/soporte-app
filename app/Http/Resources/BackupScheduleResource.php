<?php

namespace App\Http\Resources;

use App\BackupFrequency;
use App\Models\BackupSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BackupSchedule */
class BackupScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BackupSchedule $schedule */
        $schedule = $this->resource;
        $frequency = BackupFrequency::tryFrom($schedule->frequency);

        return [
            'id' => $schedule->id,
            'frequency' => $schedule->frequency,
            'frequency_label' => $frequency?->label() ?? $schedule->frequency,
            'frequency_description' => $frequency?->description(),
            'time' => $schedule->time,
            'retention_days' => (int) $schedule->retention_days,
            'is_active' => $schedule->is_active,
            'last_run_at' => $schedule->last_run_at,
            'next_run_at' => $schedule->next_run_at,
            'created_at' => $schedule->created_at,
        ];
    }
}
