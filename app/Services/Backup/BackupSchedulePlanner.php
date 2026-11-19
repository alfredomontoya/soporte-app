<?php

namespace App\Services\Backup;

use App\BackupFrequency;
use App\Models\BackupSchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Calculates the next execution of a backup schedule. */
class BackupSchedulePlanner
{
    public function nextRunAt(BackupSchedule $schedule, ?CarbonInterface $from = null): CarbonImmutable
    {
        $from = $from instanceof CarbonImmutable
            ? $from
            : CarbonImmutable::instance($from ?? now());

        [$hour, $minute] = $this->timeParts($schedule->time);
        $candidate = $from->setTime($hour, $minute, 0);
        $frequency = BackupFrequency::tryFrom($schedule->frequency) ?? BackupFrequency::DAILY;

        return match ($frequency) {
            BackupFrequency::DAILY => $candidate->greaterThan($from)
                ? $candidate
                : $candidate->addDay(),
            BackupFrequency::WEEKLY => $this->nextWeekly($candidate, $from),
            BackupFrequency::MONTHLY => $this->nextMonthly($candidate, $from),
        };
    }

    /** Recalculate and persist the next execution, or clear it when inactive. */
    public function sync(BackupSchedule $schedule, ?CarbonInterface $from = null): BackupSchedule
    {
        $schedule->forceFill([
            'next_run_at' => $schedule->is_active
                ? $this->nextRunAt($schedule, $from)
                : null,
        ])->save();

        return $schedule->refresh();
    }

    private function nextWeekly(CarbonImmutable $candidate, CarbonImmutable $from): CarbonImmutable
    {
        if ($candidate->isMonday() && $candidate->greaterThan($from)) {
            return $candidate;
        }

        return $candidate->next(CarbonInterface::MONDAY)
            ->setTime($candidate->hour, $candidate->minute, 0);
    }

    private function nextMonthly(CarbonImmutable $candidate, CarbonImmutable $from): CarbonImmutable
    {
        if ($candidate->day === 1 && $candidate->greaterThan($from)) {
            return $candidate;
        }

        return $candidate->startOfMonth()
            ->addMonthNoOverflow()
            ->setTime($candidate->hour, $candidate->minute, 0);
    }

    /** @return array{0: int, 1: int} */
    private function timeParts(string $time): array
    {
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $matches)) {
            return [2, 0];
        }

        return [(int) $matches[1], (int) $matches[2]];
    }
}
