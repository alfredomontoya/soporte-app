<?php

use App\BackupStatus;
use App\Contracts\DatabaseDumper;
use App\Contracts\DatabaseRestorer;
use App\Exceptions\BackupException;
use App\Models\BackupLog;
use App\Models\BackupRecord;
use App\Models\BackupSchedule;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Storage::fake('local');
});

function backupsApiAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    return $admin;
}

function backupsApiTechnician(): User
{
    $technician = User::factory()->create();
    $technician->assignRole(Role::TECHNICIAN->value);

    return $technician;
}

function backupsApiFakeDumper(string $sql = 'SELECT 1;'): void
{
    $dumper = Mockery::mock(DatabaseDumper::class);
    $dumper->shouldReceive('dump')->andReturn($sql);
    app()->instance(DatabaseDumper::class, $dumper);
}

test('the backups page is only available to administrators', function () {
    $admin = backupsApiAdmin();
    $technician = backupsApiTechnician();

    $this->actingAs($admin)
        ->get(route('admin.backups.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/backups/index'));

    $this->actingAs($technician)
        ->get(route('admin.backups.index'))
        ->assertForbidden();
});

test('an administrator can list backups with their summary', function () {
    $admin = backupsApiAdmin();
    BackupRecord::factory()->count(2)->create(['created_by' => $admin->id]);
    BackupRecord::factory()->create(['status' => BackupStatus::FAILED->value]);

    $this->actingAs($admin)
        ->getJson(route('api.backups.index'))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.total', 3);

    $this->actingAs($admin)
        ->getJson(route('api.backups.summary'))
        ->assertOk()
        ->assertJsonPath('total', 3)
        ->assertJsonPath('completed', 2)
        ->assertJsonPath('failed', 1)
        ->assertJsonPath('running', 0);
});

test('an administrator can create a backup through the api', function () {
    $admin = backupsApiAdmin();
    backupsApiFakeDumper('CREATE TABLE example (id int);');

    $response = $this->actingAs($admin)
        ->postJson(route('api.backups.store'))
        ->assertCreated()
        ->assertJsonPath('status', BackupStatus::COMPLETED->value)
        ->assertJsonPath('creator.id', $admin->id);

    Storage::disk('local')->assertExists(
        BackupRecord::query()->findOrFail($response->json('id'))->path,
    );
});

test('a failed backup creation returns the real error to the client', function () {
    $admin = backupsApiAdmin();

    $dumper = Mockery::mock(DatabaseDumper::class);
    $dumper->shouldReceive('dump')->andThrow(new BackupException('mysqldump no está configurado.'));
    app()->instance(DatabaseDumper::class, $dumper);

    $this->actingAs($admin)
        ->postJson(route('api.backups.store'))
        ->assertStatus(422)
        ->assertJsonPath('message', 'mysqldump no está configurado.')
        ->assertJsonPath('errors.backup.0', 'mysqldump no está configurado.');
});

test('an administrator can download a stored backup', function () {
    $admin = backupsApiAdmin();
    $record = BackupRecord::factory()->create(['path' => 'backups/download.sql']);
    Storage::disk('local')->put($record->path, 'SELECT 1;');

    $this->actingAs($admin)
        ->get(route('api.backups.download', $record))
        ->assertOk()
        ->assertDownload($record->filename);
});

test('an administrator can restore a completed backup through the api', function () {
    $admin = backupsApiAdmin();
    $sql = 'SELECT 1;';
    $record = BackupRecord::factory()->create([
        'path' => 'backups/restore.sql',
        'checksum' => hash('sha256', $sql),
    ]);
    Storage::disk('local')->put($record->path, $sql);

    $restorer = Mockery::mock(DatabaseRestorer::class);
    $restorer->shouldReceive('restore')->once()->with($sql);
    app()->instance(DatabaseRestorer::class, $restorer);

    $this->actingAs($admin)
        ->postJson(route('api.backups.restore', $record))
        ->assertOk()
        ->assertJsonPath('message', 'Respaldo restaurado correctamente.')
        ->assertJsonPath('log.action', 'restore')
        ->assertJsonPath('log.status', BackupStatus::COMPLETED->value);
});

test('a running backup cannot be restored through the api', function () {
    $admin = backupsApiAdmin();
    $record = BackupRecord::factory()->create(['status' => BackupStatus::RUNNING->value]);

    $this->actingAs($admin)
        ->postJson(route('api.backups.restore', $record))
        ->assertForbidden();
});

test('a restore failure returns the real error to the client', function () {
    $admin = backupsApiAdmin();
    $sql = 'SELECT 1;';
    $record = BackupRecord::factory()->create([
        'path' => 'backups/restore-fails.sql',
        'checksum' => hash('sha256', $sql),
    ]);
    Storage::disk('local')->put($record->path, $sql);

    $restorer = Mockery::mock(DatabaseRestorer::class);
    $restorer->shouldReceive('restore')->andThrow(new BackupException('mysql rechazó el archivo.'));
    app()->instance(DatabaseRestorer::class, $restorer);

    $this->actingAs($admin)
        ->postJson(route('api.backups.restore', $record))
        ->assertStatus(422)
        ->assertJsonPath('message', 'mysql rechazó el archivo.')
        ->assertJsonPath('errors.backup.0', 'mysql rechazó el archivo.');
});

test('an administrator can delete a backup', function () {
    $admin = backupsApiAdmin();
    $record = BackupRecord::factory()->create(['path' => 'backups/delete.sql']);
    Storage::disk('local')->put($record->path, 'SELECT 1;');

    $this->actingAs($admin)
        ->deleteJson(route('api.backups.destroy', $record))
        ->assertNoContent();

    expect(BackupRecord::query()->find($record->id))->toBeNull();
    Storage::disk('local')->assertMissing($record->path);
    expect(BackupLog::query()->where('action', 'delete')->count())->toBe(1);
});

test('technicians cannot use the backup api', function () {
    $technician = backupsApiTechnician();
    $record = BackupRecord::factory()->create();

    $this->actingAs($technician)->getJson(route('api.backups.index'))->assertForbidden();
    $this->actingAs($technician)->postJson(route('api.backups.store'))->assertForbidden();
    $this->actingAs($technician)->getJson(route('api.backups.summary'))->assertForbidden();
    $this->actingAs($technician)->postJson(route('api.backups.restore', $record))->assertForbidden();
});

test('an administrator can manage backup schedules', function () {
    $admin = backupsApiAdmin();

    $response = $this->actingAs($admin)
        ->postJson(route('api.backups.schedules.store'), [
            'frequency' => 'weekly',
            'time' => '03:15',
            'retention_days' => 45,
            'is_active' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('frequency', 'weekly')
        ->assertJsonPath('retention_days', 45)
        ->assertJsonPath('is_active', true);

    $scheduleId = $response->json('id');

    $this->actingAs($admin)
        ->patchJson(route('api.backups.schedules.update', $scheduleId), [
            'is_active' => false,
        ])
        ->assertOk()
        ->assertJsonPath('is_active', false)
        ->assertJsonPath('next_run_at', null);

    $this->actingAs($admin)
        ->getJson(route('api.backups.schedules.index'))
        ->assertOk()
        ->assertJsonCount(1);

    $this->actingAs($admin)
        ->deleteJson(route('api.backups.schedules.destroy', $scheduleId))
        ->assertNoContent();

    expect(BackupSchedule::query()->count())->toBe(0);
});

test('backup schedule validation rejects unsupported values', function () {
    $admin = backupsApiAdmin();

    $this->actingAs($admin)
        ->postJson(route('api.backups.schedules.store'), [
            'frequency' => 'hourly',
            'time' => '25:00',
            'retention_days' => 0,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['frequency', 'time', 'retention_days']);
});

test('an administrator can read the backup activity log', function () {
    $admin = backupsApiAdmin();
    $record = BackupRecord::factory()->create();
    BackupLog::factory()->create([
        'backup_record_id' => $record->id,
        'action' => 'restore',
        'status' => BackupStatus::COMPLETED->value,
    ]);

    $this->actingAs($admin)
        ->getJson(route('api.backups.logs.index'))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.action', 'restore')
        ->assertJsonPath('data.0.action_label', 'Restauración');
});

test('non administrators cannot download backups or read schedules and logs', function () {
    $record = BackupRecord::factory()->create();
    Storage::disk('local')->put($record->path, 'SELECT 1;');

    $customer = User::factory()->create();
    $customer->assignRole(Role::CUSTOMER->value);

    foreach ([backupsApiTechnician(), $customer] as $user) {
        $this->actingAs($user)
            ->get(route('api.backups.download', $record))
            ->assertForbidden();

        $this->actingAs($user)
            ->getJson(route('api.backups.logs.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->getJson(route('api.backups.schedules.index'))
            ->assertForbidden();
    }
});
