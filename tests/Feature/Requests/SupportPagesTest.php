<?php

use App\Models\Customer;
use App\Models\ServiceRequest;
use App\Models\Technician;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function supportPagesUser(Role $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('an administrator can open the requests and agenda pages', function () {
    $admin = supportPagesUser(Role::ADMIN);
    $request = ServiceRequest::factory()->create();

    $this->actingAs($admin)
        ->get(route('requests.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('requests/index'));

    $this->actingAs($admin)
        ->get(route('requests.show', $request))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('requests/show'));

    $this->actingAs($admin)
        ->get(route('agenda.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('agenda/index'));
});

test('a customer can open their requests but not the agenda', function () {
    $user = supportPagesUser(Role::CUSTOMER);
    $request = ServiceRequest::factory()
        ->for(Customer::factory()->for($user, 'user'))
        ->create();

    $this->actingAs($user)
        ->get(route('requests.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('requests/index'));

    $this->actingAs($user)
        ->get(route('requests.show', $request))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('requests/show'));

    $this->actingAs($user)
        ->get(route('agenda.index'))
        ->assertForbidden();
});

test('a technician can open the requests list and the agenda', function () {
    $technicianUser = supportPagesUser(Role::TECHNICIAN);
    Technician::factory()->create(['user_id' => $technicianUser->id]);

    $this->actingAs($technicianUser)
        ->get(route('requests.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('requests/index'));

    $this->actingAs($technicianUser)
        ->get(route('agenda.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('agenda/index'));
});
