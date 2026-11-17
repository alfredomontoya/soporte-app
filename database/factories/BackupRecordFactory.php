<?php

namespace Database\Factories;

use App\BackupStatus;
use App\Models\BackupRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BackupRecord>
 */
class BackupRecordFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'filename' => 'backup-'.fake()->unique()->numerify('########').'.sql',
            'disk' => 'local',
            'path' => 'backups/'.fake()->uuid().'.sql',
            'size_bytes' => fake()->numberBetween(1024, 1048576),
            'status' => BackupStatus::COMPLETED->value,
            'finished_at' => now(),
        ];
    }
}
