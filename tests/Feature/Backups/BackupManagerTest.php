<?php

use App\BackupStatus;
use App\Contracts\DatabaseDumper;
use App\Contracts\DatabaseRestorer;
use App\Exceptions\BackupException;
use App\Models\BackupLog;
use App\Models\BackupRecord;
use App\Models\BackupSchedule;
use App\Models\User;
use App\Services\Backup\BackupManager;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

function backupManagerWithFakes(?string $sql = null, ?Throwable $dumpError = null, ?Throwable $restoreError = null): BackupManager
{
    $dumper = Mockery::mock(DatabaseDumper::class);

    if ($dumpError !== null) {
        $dumper->shouldReceive('dump')->once()->andThrow($dumpError);
    } else {
        $dumper->shouldReceive('dump')->once()->andReturn($sql ?? '');
    }

    $restorer = Mockery::mock(DatabaseRestorer::class);

    if ($restoreError !== null) {
        $restorer->shouldReceive('restore')->once()->andThrow($restoreError);
    }

    app()->instance(DatabaseDumper::class, $dumper);
    app()->instance(DatabaseRestorer::class, $restorer);

    return app(BackupManager::class);
}

test('a backup stores the dump, its checksum and a completed log', function () {
    $sql = "CREATE TABLE example (id int);\n";
    $manager = backupManagerWithFakes($sql);

    $record = $manager->create();

    expect($record->status)->toBe(BackupStatus::COMPLETED->value)
        ->and((int) $record->size_bytes)->toBe(strlen($sql))
        ->and($record->checksum)->toBe(hash('sha256', $sql))
        ->and($record->finished_at)->not->toBeNull();

    Storage::disk('local')->assertExists($record->path);

    $log = BackupLog::query()->where('backup_record_id', $record->id)->sole();

    expect($log->action)->toBe('create')
        ->and($log->status)->toBe(BackupStatus::COMPLETED->value);
});

test('a failed dump marks the record and its log as failed and removes the file', function () {
    $manager = backupManagerWithFakes(
        dumpError: new BackupException('mysqldump no está disponible.'),
    );

    $record = $manager->create();

    expect($record->status)->toBe(BackupStatus::FAILED->value)
        ->and($record->checksum)->toBeNull()
        ->and($record->finished_at)->not->toBeNull();

    Storage::disk('local')->assertMissing($record->path);

    $log = BackupLog::query()->where('backup_record_id', $record->id)->sole();

    expect($log->status)->toBe(BackupStatus::FAILED->value)
        ->and($log->message)->toContain('mysqldump');
});

test('a completed backup is restored after verifying its checksum', function () {
    $sql = "INSERT INTO users VALUES (1);\n";
    $record = BackupRecord::factory()->create([
        'path' => 'backups/verified.sql',
        'checksum' => hash('sha256', $sql),
        'status' => BackupStatus::COMPLETED->value,
    ]);

    Storage::disk('local')->put($record->path, $sql);

    $restorer = Mockery::mock(DatabaseRestorer::class);
    $restorer->shouldReceive('restore')->once()->with($sql);
    app()->instance(DatabaseRestorer::class, $restorer);

    $user = User::factory()->create();
    $log = app(BackupManager::class)->restore($record, $user);

    expect($log->action)->toBe('restore')
        ->and($log->status)->toBe(BackupStatus::COMPLETED->value)
        ->and($log->executed_by)->toBe($user->id);
});

test('only completed backups can be restored', function () {
    $record = BackupRecord::factory()->create([
        'status' => BackupStatus::RUNNING->value,
    ]);

    expect(fn () => app(BackupManager::class)->restore($record, User::factory()->create()))
        ->toThrow(BackupException::class, 'Solo se pueden restaurar respaldos completados.');
});

test('a backup whose checksum does not match cannot be restored', function () {
    $record = BackupRecord::factory()->create([
        'path' => 'backups/tampered.sql',
        'checksum' => hash('sha256', 'original'),
    ]);

    Storage::disk('local')->put($record->path, 'tampered');

    expect(fn () => app(BackupManager::class)->restore($record, User::factory()->create()))
        ->toThrow(BackupException::class, 'La verificación de integridad del respaldo falló.');
});

test('a restore failure is logged and rethrown', function () {
    $sql = 'SELECT 1;';
    $record = BackupRecord::factory()->create([
        'path' => 'backups/failing.sql',
        'checksum' => hash('sha256', $sql),
    ]);

    Storage::disk('local')->put($record->path, $sql);

    $restorer = Mockery::mock(DatabaseRestorer::class);
    $restorer->shouldReceive('restore')->once()->andThrow(new BackupException('mysql rechazó el archivo.'));
    app()->instance(DatabaseRestorer::class, $restorer);

    expect(fn () => app(BackupManager::class)->restore($record, User::factory()->create()))
        ->toThrow(BackupException::class, 'mysql rechazó el archivo.');

    $log = BackupLog::query()->where('backup_record_id', $record->id)->sole();

    expect($log->action)->toBe('restore')
        ->and($log->status)->toBe(BackupStatus::FAILED->value);
});

test('retention removes expired backups and keeps recent ones', function () {
    $expired = BackupRecord::factory()->create([
        'path' => 'backups/expired.sql',
        'created_at' => now()->subDays(40),
    ]);
    $recent = BackupRecord::factory()->create([
        'path' => 'backups/recent.sql',
    ]);

    Storage::disk('local')->put($expired->path, 'old');
    Storage::disk('local')->put($recent->path, 'new');

    $deleted = app(BackupManager::class)->prune(30);

    expect($deleted)->toBe(1)
        ->and(BackupRecord::query()->find($expired->id))->toBeNull()
        ->and(BackupRecord::query()->find($recent->id))->not->toBeNull();

    Storage::disk('local')->assertMissing($expired->path);
    Storage::disk('local')->assertExists($recent->path);

    expect(BackupLog::query()->where('action', 'prune')->count())->toBe(1);
});

test('retention uses the schedule window when the backup is automatic', function () {
    $short = BackupSchedule::factory()->create(['retention_days' => 10]);
    $long = BackupSchedule::factory()->create(['retention_days' => 60]);

    $expired = BackupRecord::factory()->create([
        'path' => 'backups/schedule-short.sql',
        'backup_schedule_id' => $short->id,
        'created_at' => now()->subDays(20),
    ]);
    $kept = BackupRecord::factory()->create([
        'path' => 'backups/schedule-long.sql',
        'backup_schedule_id' => $long->id,
        'created_at' => now()->subDays(20),
    ]);

    Storage::disk('local')->put($expired->path, 'old');
    Storage::disk('local')->put($kept->path, 'new');

    expect(app(BackupManager::class)->prune())->toBe(1)
        ->and(BackupRecord::query()->find($expired->id))->toBeNull()
        ->and(BackupRecord::query()->find($kept->id))->not->toBeNull();
});

test('an explicit retention override applies to every backup', function () {
    $schedule = BackupSchedule::factory()->create(['retention_days' => 365]);
    $record = BackupRecord::factory()->create([
        'path' => 'backups/override.sql',
        'backup_schedule_id' => $schedule->id,
        'created_at' => now()->subDays(10),
    ]);

    Storage::disk('local')->put($record->path, 'old');

    expect(app(BackupManager::class)->prune(5))->toBe(1)
        ->and(BackupRecord::query()->find($record->id))->toBeNull();
});

test('abandoned running backups are marked as failed', function () {
    $stale = BackupRecord::factory()->create([
        'status' => BackupStatus::RUNNING->value,
        'created_at' => now()->subHours(20),
    ]);
    $active = BackupRecord::factory()->create([
        'status' => BackupStatus::RUNNING->value,
    ]);

    $updated = app(BackupManager::class)->failStaleRunning(12);

    expect($updated)->toBe(1)
        ->and($stale->refresh()->status)->toBe(BackupStatus::FAILED->value)
        ->and($active->refresh()->status)->toBe(BackupStatus::RUNNING->value);

    expect(BackupLog::query()->where('backup_record_id', $stale->id)->count())->toBe(1);
});

test('retention prunes more than one batch of expired backups', function () {
    BackupRecord::factory()->count(210)->create([
        'status' => BackupStatus::COMPLETED->value,
        'created_at' => now()->subDays(60),
    ]);
    $recent = BackupRecord::factory()->create([
        'status' => BackupStatus::COMPLETED->value,
        'created_at' => now(),
    ]);

    $deleted = app(BackupManager::class)->prune(30);

    expect($deleted)->toBe(210)
        ->and(BackupRecord::query()->count())->toBe(1)
        ->and(BackupRecord::query()->firstOrFail()->id)->toBe($recent->id)
        ->and(BackupLog::query()->where('action', 'prune')->count())->toBe(210);
});
