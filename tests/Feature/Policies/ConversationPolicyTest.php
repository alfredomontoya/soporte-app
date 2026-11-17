<?php

use App\Models\Conversation;
use App\Models\Customer;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

test('an administrator can respond to an open conversation', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);
    $conversation = Conversation::factory()->create();

    expect(Gate::forUser($admin)->allows('respond', $conversation))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('assign', $conversation))->toBeTrue();
});

test('a closed conversation accepts no further responses', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);
    $conversation = Conversation::factory()->create(['status' => 'closed']);

    expect(Gate::forUser($admin)->allows('respond', $conversation))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('assign', $conversation))->toBeFalse();
});

test('a technician can respond only to their assigned conversation', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::TECHNICIAN->value);

    $assigned = Conversation::factory()->create(['assigned_to' => $user->id]);
    $unassigned = Conversation::factory()->create();

    expect(Gate::forUser($user)->allows('respond', $assigned))->toBeTrue()
        ->and(Gate::forUser($user)->allows('respond', $unassigned))->toBeFalse()
        ->and(Gate::forUser($user)->allows('assign', $assigned))->toBeFalse();
});

test('a customer can chat only in their own conversation', function () {
    $owner = User::factory()->create();
    $owner->assignRole(Role::CUSTOMER->value);
    $stranger = User::factory()->create();
    $stranger->assignRole(Role::CUSTOMER->value);

    $own = Conversation::factory()->for(Customer::factory()->for($owner, 'user'))->create();
    $foreign = Conversation::factory()->for(Customer::factory()->for($stranger, 'user'))->create();

    expect(Gate::forUser($owner)->allows('view', $own))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('respond', $own))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('view', $foreign))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('respond', $foreign))->toBeFalse();
});
