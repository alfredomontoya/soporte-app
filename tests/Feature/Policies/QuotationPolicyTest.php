<?php

use App\Models\Customer;
use App\Models\Quotation;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

test('an administrator can approve a draft quotation', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);
    $quotation = Quotation::factory()->create();

    expect(Gate::forUser($admin)->allows('approve', $quotation))->toBeTrue();
});

test('an accepted quotation cannot be approved again', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);
    $quotation = Quotation::factory()->create(['status' => 'accepted']);

    expect(Gate::forUser($admin)->allows('approve', $quotation))->toBeFalse();
});

test('a customer can view only their own quotations and cannot approve them', function () {
    $owner = User::factory()->create();
    $owner->assignRole(Role::CUSTOMER->value);
    $stranger = User::factory()->create();
    $stranger->assignRole(Role::CUSTOMER->value);

    $ownQuotation = Quotation::factory()
        ->for(Customer::factory()->for($owner, 'user'))
        ->create();
    $foreignQuotation = Quotation::factory()
        ->for(Customer::factory()->for($stranger, 'user'))
        ->create();

    expect(Gate::forUser($owner)->allows('view', $ownQuotation))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('view', $foreignQuotation))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('approve', $ownQuotation))->toBeFalse();
});
