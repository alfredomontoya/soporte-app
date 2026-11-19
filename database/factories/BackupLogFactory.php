<?php

namespace Database\Factories;

use App\BackupStatus;
use App\Models\BackupLog;
use App\Models\BackupRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BackupLog>
 */
class BackupLogFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'backup_record_id' => BackupRecord::factory(),
            'backup_schedule_id' => null,
            'action' => 'create',
            'status' => BackupStatus::COMPLETED->value,
            'message' => 'Respaldo completado.',
            'executed_by' => null,
            'executed_at' => now(),
        ];
    }
}
