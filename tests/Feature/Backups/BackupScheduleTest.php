<?php

use App\BackupStatus;
use App\Contracts\DatabaseDumper;
use App\Contracts\DatabaseRestorer;
use App\Models\BackupRecord;
use App\Models\BackupSchedule;
use App\Services\Backup\BackupSchedulePlanner;
use App\Services\Backup\BackupScheduleRunner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    $dumper = Mockery::mock(DatabaseDumper::class);
    $dumper->shouldReceive('dump')->andReturn('SELECT 1;');
    app()->instance(DatabaseDumper::class, $dumper);

    $restorer = Mockery::mock(DatabaseRestorer::class);
    app()->instance(DatabaseRestorer::class, $restorer);
});

test('a daily schedule runs at the configured time', function () {
    $schedule = BackupSchedule::factory()->make(['frequency' => 'daily', 'time' => '02:30']);
    $planner = app(BackupSchedulePlanner::class);

    $sameDay = $planner->nextRunAt($schedule, CarbonImmutable::parse('2026-11-18 01:00:00'));
    $nextDay = $planner->nextRunAt($schedule, CarbonImmutable::parse('2026-11-18 03:00:00'));

    expect($sameDay->toDateTimeString())->toBe('2026-11-18 02:30:00')
        ->and($nextDay->toDateTimeString())->toBe('2026-11-19 02:30:00');
});

test('a weekly schedule runs on the next monday', function () {
    $schedule = BackupSchedule::factory()->make(['frequency' => 'weekly', 'time' => '02:00']);
    $planner = app(BackupSchedulePlanner::class);

    $fromWednesday = $planner->nextRunAt($schedule, CarbonImmutable::parse('2026-11-18 10:00:00'));
    $fromMondayBefore = $planner->nextRunAt($schedule, CarbonImmutable::parse('2026-11-23 01:00:00'));
    $fromMondayAfter = $planner->nextRunAt($schedule, CarbonImmutable::parse('2026-11-23 03:00:00'));

    expect($fromWednesday->toDateTimeString())->toBe('2026-11-23 02:00:00')
        ->and($fromMondayBefore->toDateTimeString())->toBe('2026-11-23 02:00:00')
        ->and($fromMondayAfter->toDateTimeString())->toBe('2026-11-30 02:00:00');
});

test('a monthly schedule runs on the first day of the next month', function () {
    $schedule = BackupSchedule::factory()->make(['frequency' => 'monthly', 'time' => '02:00']);
    $planner = app(BackupSchedulePlanner::class);

    $midMonth = $planner->nextRunAt($schedule, CarbonImmutable::parse('2026-11-18 10:00:00'));
    $firstDayBefore = $planner->nextRunAt($schedule, CarbonImmutable::parse('2026-11-01 01:00:00'));
    $firstDayAfter = $planner->nextRunAt($schedule, CarbonImmutable::parse('2026-11-01 03:00:00'));

    expect($midMonth->toDateTimeString())->toBe('2026-12-01 02:00:00')
        ->and($firstDayBefore->toDateTimeString())->toBe('2026-11-01 02:00:00')
        ->and($firstDayAfter->toDateTimeString())->toBe('2026-12-01 02:00:00');
});

test('an inactive schedule clears its next run', function () {
    $schedule = BackupSchedule::factory()->create([
        'is_active' => true,
        'next_run_at' => now()->addDay(),
    ]);

    $schedule->forceFill(['is_active' => false])->save();
    app(BackupSchedulePlanner::class)->sync($schedule);

    expect($schedule->refresh()->next_run_at)->toBeNull();
});

test('the runner executes only schedules whose next run is due', function () {
    $due = BackupSchedule::factory()->create([
        'next_run_at' => now()->subMinute(),
        'is_active' => true,
    ]);
    $future = BackupSchedule::factory()->create([
        'next_run_at' => now()->addDay(),
        'is_active' => true,
    ]);
    $inactive = BackupSchedule::factory()->create([
        'next_run_at' => now()->subMinute(),
        'is_active' => false,
    ]);

    $records = app(BackupScheduleRunner::class)->runDue();

    expect($records)->toHaveCount(1)
        ->and($records[0]->status)->toBe(BackupStatus::COMPLETED->value)
        ->and($records[0]->filename)->toStartWith('backup-')
        ->and($records[0]->backup_schedule_id)->toBe($due->id);

    expect($due->refresh()->last_run_at)->not->toBeNull()
        ->and($due->refresh()->next_run_at->isFuture())->toBeTrue()
        ->and($future->refresh()->last_run_at)->toBeNull()
        ->and($inactive->refresh()->last_run_at)->toBeNull();
});

test('the backup commands run and prune without errors', function () {
    BackupSchedule::factory()->create(['next_run_at' => now()->subMinute()]);
    BackupRecord::factory()->create(['created_at' => now()->subDays(60)]);

    $this->artisan('backups:run')
        ->expectsOutputToContain('completado')
        ->assertSuccessful();

    $this->artisan('backups:prune')
        ->expectsOutputToContain('Respaldos eliminados por retención: 1.')
        ->assertSuccessful();

    expect(BackupRecord::query()->where('created_at', '<', now()->subDays(30))->count())->toBe(0);
});
