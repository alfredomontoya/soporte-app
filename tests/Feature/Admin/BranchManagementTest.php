<?php

use App\Models\Branch;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function adminBranchesAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    return $admin;
}

test('an administrator can create and update a branch', function () {
    $admin = adminBranchesAdmin();

    $response = $this->actingAs($admin)->postJson(route('api.branches.store'), [
        'code' => 'suc-norte',
        'name' => 'Sucursal Norte',
        'address' => 'Av. Norte 123',
        'city' => 'Santa Cruz',
        'latitude' => -17.75,
        'longitude' => -63.17,
        'opening_hours' => 'Lun-Vie 08:00-18:00',
        'is_active' => true,
    ])->assertCreated()
        ->assertJsonPath('code', 'SUC-NORTE');

    $branchId = $response->json('id');

    $this->actingAs($admin)->patchJson(route('api.branches.update', $branchId), [
        'name' => 'Sucursal Norte Renovada',
        'is_active' => false,
    ])->assertOk()
        ->assertJsonPath('name', 'Sucursal Norte Renovada')
        ->assertJsonPath('is_active', false);
});

test('any authenticated user can read branches but only administrators manage them', function () {
    $branch = Branch::factory()->create();
    $customer = User::factory()->create();
    $customer->assignRole(Role::CUSTOMER->value);

    $this->actingAs($customer)
        ->getJson(route('api.branches.index'))
        ->assertOk()
        ->assertJsonPath('0.id', $branch->id);

    $this->actingAs($customer)
        ->postJson(route('api.branches.store'), [
            'code' => 'SUC-X',
            'name' => 'Sin permiso',
            'address' => 'Calle 1',
            'latitude' => -17.8,
            'longitude' => -63.2,
        ])
        ->assertForbidden();
});

test('inactive branches are visible only to administrators', function () {
    $active = Branch::factory()->create();
    $inactive = Branch::factory()->inactive()->create();
    $customer = User::factory()->create();
    $customer->assignRole(Role::CUSTOMER->value);

    $this->actingAs($customer)
        ->getJson(route('api.branches.index'))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', $active->id);

    $this->actingAs(adminBranchesAdmin())
        ->getJson(route('api.branches.index'))
        ->assertOk()
        ->assertJsonCount(2);
});

test('deleting a branch keeps it as an inactive record', function () {
    $branch = Branch::factory()->create();

    $this->actingAs(adminBranchesAdmin())
        ->deleteJson(route('api.branches.destroy', $branch))
        ->assertOk()
        ->assertJsonPath('is_active', false);

    expect(Branch::query()->whereKey($branch->id)->exists())->toBeTrue();
});
