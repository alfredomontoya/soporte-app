<?php

use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

test('the admin role receives every backend permission', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    expect($admin->getAllPermissions()->pluck('name')->all())
        ->toContain(
            'manage requests',
            'approve quotations',
            'assign technicians',
            'manage backups',
            'restore backups',
            'configure integrations',
        );
});

test('the technician role receives field-work permissions only', function () {
    $technician = User::factory()->create();
    $technician->assignRole(Role::TECHNICIAN->value);

    $permissions = $technician->getAllPermissions()->pluck('name');

    expect($permissions)
        ->toContain('update job status', 'register diagnostics', 'respond assigned conversations')
        ->and($permissions)
        ->not->toContain('manage backups', 'approve quotations', 'manage users');
});

test('the customer role receives self-service permissions only', function () {
    $customer = User::factory()->create();
    $customer->assignRole(Role::CUSTOMER->value);

    $permissions = $customer->getAllPermissions()->pluck('name');

    expect($permissions)
        ->toContain('chat with bot', 'request quotations', 'view own requests')
        ->and($permissions)
        ->not->toContain('manage requests', 'manage backups', 'schedule visits');
});
