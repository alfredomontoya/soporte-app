<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\ServiceRequest;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\User;
use App\RequestStatus;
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

test('dashboard indicators reflect the persisted records for each role', function () {
    $admin = adminPagesUser(Role::ADMIN);
    $technicianUser = adminPagesUser(Role::TECHNICIAN);
    $technician = Technician::factory()->create([
        'user_id' => $technicianUser->id,
        'is_active' => true,
    ]);
    $customerUser = adminPagesUser(Role::CUSTOMER);
    $customer = Customer::factory()->for($customerUser, 'user')->create();

    $openRequest = ServiceRequest::factory()->for($customer)->create([
        'status' => RequestStatus::QUOTED->value,
    ]);
    ServiceRequest::factory()->for($customer)->create([
        'status' => RequestStatus::COMPLETED->value,
    ]);
    Quotation::factory()->for($openRequest, 'request')->create([
        'customer_id' => $customer->id,
        'status' => 'draft',
        'total' => 100,
    ]);
    Quotation::factory()->for($openRequest, 'request')->create([
        'customer_id' => $customer->id,
        'version' => 2,
        'status' => 'accepted',
        'total' => 250,
    ]);
    ServiceVisit::factory()->for($openRequest, 'request')->for($technician, 'technician')->create([
        'status' => 'scheduled',
    ]);
    ServiceVisit::factory()->for($openRequest, 'request')->for($technician, 'technician')->create([
        'status' => 'completed',
    ]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.open_requests', 1)
            ->where('stats.pending_quotations', 1)
            ->where('stats.accepted_total', fn ($total) => (float) $total === 250.0)
            ->where('stats.scheduled_visits', 1));

    $this->actingAs($technicianUser)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scope', 'technician')
            ->where('stats.scheduled_visits', 1)
            ->where('stats.in_progress_visits', 0)
            ->where('stats.completed_visits', 1));

    $this->actingAs($customerUser)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scope', 'customer')
            ->where('stats.requests', 2)
            ->where('stats.open_requests', 1)
            ->where('stats.quotations', 2)
            ->where('stats.pending_quotations', 1));
});

test('the shared auth props expose roles and permissions for navigation', function () {
    $admin = adminPagesUser(Role::ADMIN);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.roles', [Role::ADMIN->value])
            ->where('auth.permissions', fn ($permissions) => collect($permissions)->contains('manage users')));
});
