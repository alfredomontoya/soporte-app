<?php

use App\Models\ServiceCategory;
use App\Models\Technician;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function adminTechniciansAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    return $admin;
}

test('an administrator can create a technician account with specialties and availability', function () {
    $category = ServiceCategory::factory()->create();

    $this->actingAs(adminTechniciansAdmin())->postJson(route('api.technicians.store'), [
        'name' => 'Técnico Nuevo',
        'email' => 'tecnico.nuevo@example.com',
        'phone' => '70000002',
        'password' => 'password',
        'password_confirmation' => 'password',
        'max_daily_visits' => 4,
        'specialty_ids' => [$category->id],
        'availability' => [
            [
                'day_of_week' => 1,
                'start_time' => '08:00',
                'end_time' => '12:00',
                'is_available' => true,
            ],
            [
                'day_of_week' => 1,
                'start_time' => '14:00',
                'end_time' => '18:00',
                'is_available' => true,
            ],
        ],
    ])->assertCreated()
        ->assertJsonPath('name', 'Técnico Nuevo')
        ->assertJsonPath('specialties.0.id', $category->id)
        ->assertJsonCount(2, 'availability');

    $user = User::query()->where('email', 'tecnico.nuevo@example.com')->firstOrFail();
    $technician = Technician::query()->where('user_id', $user->id)->firstOrFail();

    expect($user->hasRole(Role::TECHNICIAN->value))->toBeTrue()
        ->and($technician->max_daily_visits)->toBe(4)
        ->and($technician->specialties()->count())->toBe(1)
        ->and($technician->availability()->count())->toBe(2);
});

test('updating a technician replaces specialties and availability', function () {
    $technician = Technician::factory()->create();
    $technician->user->assignRole(Role::TECHNICIAN->value);
    $first = ServiceCategory::factory()->create();
    $second = ServiceCategory::factory()->create();
    $technician->specialties()->create(['service_category_id' => $first->id]);
    $technician->availability()->create([
        'day_of_week' => 2,
        'start_time' => '08:00',
        'end_time' => '12:00',
    ]);

    $this->actingAs(adminTechniciansAdmin())->patchJson(route('api.technicians.update', $technician), [
        'specialty_ids' => [$second->id],
        'availability' => [
            [
                'day_of_week' => 3,
                'start_time' => '09:00',
                'end_time' => '13:00',
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('specialties.0.id', $second->id)
        ->assertJsonPath('availability.0.day_of_week', 3);

    expect($technician->specialties()->count())->toBe(1)
        ->and($technician->specialties()->first()->service_category_id)->toBe($second->id)
        ->and($technician->availability()->count())->toBe(1);
});

test('deactivating a technician also deactivates the linked account', function () {
    $technician = Technician::factory()->create();
    $technician->user->assignRole(Role::TECHNICIAN->value);

    $this->actingAs(adminTechniciansAdmin())
        ->deleteJson(route('api.technicians.destroy', $technician))
        ->assertOk()
        ->assertJsonPath('is_active', false);

    expect($technician->fresh()->is_active)->toBeFalse()
        ->and($technician->user->fresh()->is_active)->toBeFalse();
});

test('a technician cannot create other technicians', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::TECHNICIAN->value);

    $this->actingAs($user)
        ->postJson(route('api.technicians.store'), ['name' => 'Sin permiso'])
        ->assertForbidden();
});
