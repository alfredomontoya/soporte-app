<?php

use App\Models\Branch;
use App\Models\Technician;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function adminPagesUser(Role $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('administrators can open every administration page', function () {
    Branch::factory()->create();
    $admin = adminPagesUser(Role::ADMIN);

    $pages = [
        'admin.users.index' => 'admin/users/index',
        'admin.customers.index' => 'admin/customers/index',
        'admin.technicians.index' => 'admin/technicians/index',
        'admin.branches.index' => 'admin/branches/index',
    ];

    foreach ($pages as $routeName => $component) {
        $this->actingAs($admin)
            ->get(route($routeName))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component));
    }
});

test('customers and technicians cannot open administration pages', function () {
    $users = [
        adminPagesUser(Role::CUSTOMER),
        adminPagesUser(Role::TECHNICIAN),
    ];

    $routes = [
        'admin.users.index',
        'admin.customers.index',
        'admin.technicians.index',
        'admin.branches.index',
    ];

    foreach ($users as $user) {
        foreach ($routes as $routeName) {
            $this->actingAs($user)
                ->get(route($routeName))
                ->assertForbidden();
        }
    }
});

test('the dashboard adapts its indicators to the authenticated role', function () {
    $admin = adminPagesUser(Role::ADMIN);
    $technicianUser = adminPagesUser(Role::TECHNICIAN);
    Technician::factory()->create(['user_id' => $technicianUser->id]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('scope', 'admin'));

    $this->actingAs($technicianUser)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('scope', 'technician'));
});

test('the shared auth props expose roles and permissions for navigation', function () {
    $admin = adminPagesUser(Role::ADMIN);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.roles', [Role::ADMIN->value])
            ->where('auth.permissions', fn ($permissions) => collect($permissions)->contains('manage users')));
});
