<?php

use App\Actions\Admin\SaveUserAction;
use App\Models\Customer;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function adminUsersAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    return $admin;
}

function adminUsersCustomer(): User
{
    $customer = User::factory()->create();
    $customer->assignRole(Role::CUSTOMER->value);

    return $customer;
}

test('an administrator can create a user with a role', function () {
    $this->actingAs(adminUsersAdmin())->postJson(route('api.users.store'), [
        'name' => 'Nuevo Técnico',
        'email' => 'nuevo.tecnico@example.com',
        'phone' => '70000000',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => Role::TECHNICIAN->value,
        'is_active' => true,
    ])->assertCreated()
        ->assertJsonPath('email', 'nuevo.tecnico@example.com')
        ->assertJsonPath('role', Role::TECHNICIAN->value)
        ->assertJsonPath('is_active', true);

    $user = User::query()->where('email', 'nuevo.tecnico@example.com')->firstOrFail();

    expect($user->hasRole(Role::TECHNICIAN->value))->toBeTrue();
});

test('a customer cannot list or create users', function () {
    $customer = adminUsersCustomer();

    $this->actingAs($customer)
        ->getJson(route('api.users.index'))
        ->assertForbidden();

    $this->actingAs($customer)
        ->postJson(route('api.users.store'), [
            'name' => 'Intruso',
            'email' => 'intruso@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => Role::ADMIN->value,
        ])
        ->assertForbidden();
});

test('an administrator can update the role and status of another user', function () {
    $admin = adminUsersAdmin();
    $target = adminUsersCustomer();

    $this->actingAs($admin)->patchJson(route('api.users.update', $target), [
        'name' => 'Cliente Renombrado',
        'role' => Role::TECHNICIAN->value,
        'is_active' => false,
    ])->assertOk()
        ->assertJsonPath('name', 'Cliente Renombrado')
        ->assertJsonPath('role', Role::TECHNICIAN->value)
        ->assertJsonPath('is_active', false);

    expect($target->fresh()->hasRole(Role::TECHNICIAN->value))->toBeTrue();
});

test('an administrator cannot deactivate their own account', function () {
    $admin = adminUsersAdmin();

    $this->actingAs($admin)->patchJson(route('api.users.update', $admin), [
        'is_active' => false,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('is_active');
});

test('the last active administrator cannot be demoted', function () {
    $admin = adminUsersAdmin();

    expect(fn () => app(SaveUserAction::class)->handle(
        ['role' => Role::CUSTOMER->value],
        $admin,
    ))->toThrow(ValidationException::class, 'al menos un administrador activo');
});

test('an inactive user cannot log in', function () {
    $user = User::factory()->create(['is_active' => false]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertGuest();
    $this->assertGuest('web');
});

test('an existing session is closed when the account is deactivated', function () {
    $user = User::factory()->create(['is_active' => false]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));
});

test('public registration creates a customer profile and assigns the customer role', function () {
    $this->post(route('register.store'), [
        'name' => 'Cliente Nuevo',
        'email' => 'cliente.nuevo@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $user = User::query()->where('email', 'cliente.nuevo@example.com')->firstOrFail();

    expect($user->hasRole(Role::CUSTOMER->value))->toBeTrue()
        ->and(Customer::query()->where('user_id', $user->id)->exists())->toBeTrue();
});
