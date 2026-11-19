<?php

namespace App\Services\Backup;

use App\Models\BackupRecord;
use App\Models\BackupSchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Runs every active backup schedule whose next execution is due. */
class BackupScheduleRunner
{
    public function __construct(
        private BackupManager $manager,
        private BackupSchedulePlanner $planner,
    ) {}

    /**
     * @return list<BackupRecord>
     */
    public function runDue(?CarbonInterface $now = null): array
    {
        $now = $now instanceof CarbonImmutable
            ? $now
            : CarbonImmutable::instance($now ?? now());

        $schedules = BackupSchedule::query()
            ->where('is_active', true)
            ->where(function ($query) use ($now): void {
                $query->whereNull('next_run_at')
                    ->orWhere('next_run_at', '<=', $now);
            })
            ->orderBy('next_run_at')
            ->get();

        $records = [];

        foreach ($schedules as $schedule) {
            $records[] = $this->manager->create(null, $schedule);

            $schedule->forceFill([
                'last_run_at' => $now,
                // Add a minute so a second run inside the same minute cannot repeat it.
                'next_run_at' => $this->planner->nextRunAt($schedule, $now->addMinute()),
            ])->save();
        }

        return $records;
    }
}
