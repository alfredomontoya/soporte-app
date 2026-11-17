<?php

use App\Models\Customer;
use App\Models\ServiceRequest;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

test('an administrator can manage every service request', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);
    $request = ServiceRequest::factory()->create();

    expect(Gate::forUser($admin)->allows('viewAny', ServiceRequest::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $request))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $request))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('delete', $request))->toBeTrue();
});

test('a customer can view only their own service requests', function () {
    $owner = User::factory()->create();
    $owner->assignRole(Role::CUSTOMER->value);
    $stranger = User::factory()->create();
    $stranger->assignRole(Role::CUSTOMER->value);

    $ownRequest = ServiceRequest::factory()
        ->for(Customer::factory()->for($owner, 'user'))
        ->create();
    $foreignRequest = ServiceRequest::factory()
        ->for(Customer::factory()->for($stranger, 'user'))
        ->create();

    expect(Gate::forUser($owner)->allows('view', $ownRequest))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('view', $foreignRequest))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('delete', $ownRequest))->toBeFalse();
});

test('a technician can update only service requests assigned to them', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::TECHNICIAN->value);
    $technician = Technician::factory()->for($user, 'user')->create();

    $assigned = ServiceRequest::factory()->create();
    ServiceVisit::factory()->for($assigned, 'request')->for($technician)->create();
    $unassigned = ServiceRequest::factory()->create();

    expect(Gate::forUser($user)->allows('view', $assigned))->toBeTrue()
        ->and(Gate::forUser($user)->allows('update', $assigned))->toBeTrue()
        ->and(Gate::forUser($user)->allows('view', $unassigned))->toBeFalse()
        ->and(Gate::forUser($user)->allows('update', $unassigned))->toBeFalse();
});

test('a user without roles cannot list service requests', function () {
    $user = User::factory()->create();

    expect(Gate::forUser($user)->allows('viewAny', ServiceRequest::class))->toBeFalse()
        ->and(Gate::forUser($user)->allows('create', ServiceRequest::class))->toBeFalse();
});
