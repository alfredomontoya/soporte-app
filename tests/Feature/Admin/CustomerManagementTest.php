<?php

use App\Models\Customer;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function adminCustomersAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    return $admin;
}

test('an administrator can create a customer with addresses and a single default', function () {
    $this->actingAs(adminCustomersAdmin())->postJson(route('api.customers.store'), [
        'name' => 'María López',
        'email' => 'maria@example.com',
        'phone' => '70000001',
        'document_type' => 'CI',
        'document_number' => '12345678',
        'addresses' => [
            [
                'label' => 'Casa',
                'address_line1' => 'Av. Siempre Viva 742',
                'city' => 'Santa Cruz',
                'latitude' => -17.78,
                'longitude' => -63.18,
            ],
            [
                'label' => 'Trabajo',
                'address_line1' => 'Calle Falsa 123',
                'city' => 'Santa Cruz',
                'latitude' => -17.79,
                'longitude' => -63.19,
                'is_default' => true,
            ],
        ],
    ])->assertCreated()
        ->assertJsonPath('name', 'María López')
        ->assertJsonCount(2, 'addresses');

    $customer = Customer::query()->where('email', 'maria@example.com')->firstOrFail();
    $addresses = $customer->addresses()->orderBy('id')->get();

    expect($addresses->where('is_default', true))->toHaveCount(1)
        ->and($addresses->firstWhere('is_default', true)->label)->toBe('Trabajo')
        ->and($customer->addresses()->first()->latitude)->toBe('-17.7800000');
});

test('updating a customer replaces the address list', function () {
    $admin = adminCustomersAdmin();
    $customer = Customer::factory()->create();
    $first = $customer->addresses()->create([
        'label' => 'Casa',
        'address_line1' => 'Calle 1',
        'is_default' => true,
    ]);

    $this->actingAs($admin)->patchJson(route('api.customers.update', $customer), [
        'name' => 'Cliente Actualizado',
        'addresses' => [
            [
                'id' => $first->id,
                'label' => 'Casa nueva',
                'address_line1' => 'Calle 2',
                'is_default' => true,
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('name', 'Cliente Actualizado')
        ->assertJsonPath('addresses.0.label', 'Casa nueva');

    expect($customer->addresses()->count())->toBe(1)
        ->and($customer->addresses()->first()->address_line1)->toBe('Calle 2');
});

test('an administrator can soft delete a customer', function () {
    $customer = Customer::factory()->create();

    $this->actingAs(adminCustomersAdmin())
        ->deleteJson(route('api.customers.destroy', $customer))
        ->assertNoContent();

    expect(Customer::query()->whereKey($customer->id)->exists())->toBeFalse()
        ->and(Customer::withTrashed()->whereKey($customer->id)->exists())->toBeTrue();
});

test('a customer cannot manage other customer profiles', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::CUSTOMER->value);

    $this->actingAs($user)
        ->postJson(route('api.customers.store'), ['name' => 'Sin permiso'])
        ->assertForbidden();
});
