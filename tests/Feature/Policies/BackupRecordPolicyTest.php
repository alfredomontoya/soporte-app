<?php

use App\Models\BackupRecord;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

test('an administrator can manage a completed backup', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);
    $backup = BackupRecord::factory()->create();

    expect(Gate::forUser($admin)->allows('viewAny', BackupRecord::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $backup))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('create', BackupRecord::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('restore', $backup))->toBeTrue();
});

test('a running backup cannot be restored', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);
    $backup = BackupRecord::factory()->create(['status' => 'running']);

    expect(Gate::forUser($admin)->allows('restore', $backup))->toBeFalse();
});

test('a technician has no access to backups', function () {
    $technician = User::factory()->create();
    $technician->assignRole(Role::TECHNICIAN->value);
    $backup = BackupRecord::factory()->create();

    expect(Gate::forUser($technician)->allows('viewAny', BackupRecord::class))->toBeFalse()
        ->and(Gate::forUser($technician)->allows('view', $backup))->toBeFalse()
        ->and(Gate::forUser($technician)->allows('restore', $backup))->toBeFalse();
});
