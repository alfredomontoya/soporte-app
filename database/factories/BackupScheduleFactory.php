<?php

namespace Database\Factories;

use App\BackupFrequency;
use App\Models\BackupSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BackupSchedule>
 */
class BackupScheduleFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'frequency' => BackupFrequency::DAILY->value,
            'time' => '02:00',
            'retention_days' => 30,
            'is_active' => true,
            'last_run_at' => null,
            'next_run_at' => now()->addDay(),
        ];
    }
}
