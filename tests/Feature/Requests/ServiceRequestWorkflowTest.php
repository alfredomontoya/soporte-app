<?php

use App\Models\Channel;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Modality;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\ServiceVisit;
use App\Models\User;
use App\RequestStatus;
use App\Role;
use App\VisitStatus;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function requestWorkflowAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    return $admin;
}

function requestWorkflowCustomer(): Customer
{
    return Customer::factory()->create();
}

test('an administrator can register a service request manually', function () {
    $admin = requestWorkflowAdmin();
    $customer = requestWorkflowCustomer();
    $service = Service::factory()->create();

    $payload = [
        'customer_id' => $customer->id,
        'channel_id' => Channel::factory()->create()->id,
        'modality_id' => Modality::factory()->create()->id,
        'notes' => 'Equipo con falla intermitente.',
        'items' => [
            ['service_id' => $service->id, 'quantity' => 2],
        ],
    ];

    $this->actingAs($admin)
        ->postJson(route('api.requests.store'), $payload)
        ->assertCreated()
        ->assertJsonPath('status', RequestStatus::PENDING_REVIEW->value)
        ->assertJsonPath('customer.id', $customer->id)
        ->assertJsonPath('items.0.quantity', 2);

    $request = ServiceRequest::query()->firstOrFail();

    expect($request->items()->count())->toBe(1)
        ->and($request->statusHistory()->where('to_status', RequestStatus::PENDING_REVIEW->value)->exists())->toBeTrue();
});

test('an administrator can approve a service request', function () {
    $admin = requestWorkflowAdmin();
    $request = ServiceRequest::factory()->create();

    $this->actingAs($admin)
        ->postJson(route('api.requests.status', $request), ['action' => 'approve'])
        ->assertOk()
        ->assertJsonPath('status', RequestStatus::CONFIRMED->value);

    expect($request->refresh()->status)->toBe(RequestStatus::CONFIRMED->value)
        ->and($request->statusHistory()->where('from_status', RequestStatus::PENDING_REVIEW->value)
            ->where('to_status', RequestStatus::CONFIRMED->value)->exists())->toBeTrue();
});

test('an administrator can reject a service request', function () {
    $admin = requestWorkflowAdmin();
    $request = ServiceRequest::factory()->create();

    $this->actingAs($admin)
        ->postJson(route('api.requests.status', $request), [
            'action' => 'reject',
            'note' => 'Fuera de cobertura.',
        ])
        ->assertOk()
        ->assertJsonPath('status', RequestStatus::CANCELLED->value);

    expect($request->refresh()->status)->toBe(RequestStatus::CANCELLED->value);
});

test('an administrator can cancel a service request and its open visits', function () {
    $admin = requestWorkflowAdmin();
    $request = ServiceRequest::factory()->create([
        'status' => RequestStatus::CONFIRMED->value,
    ]);
    $visit = ServiceVisit::factory()->for($request, 'request')->create();

    $this->actingAs($admin)
        ->postJson(route('api.requests.status', $request), ['action' => 'cancel'])
        ->assertOk()
        ->assertJsonPath('status', RequestStatus::CANCELLED->value);

    expect($visit->refresh()->status)->toBe(VisitStatus::CANCELLED->value);
});

test('a customer can cancel their own open request but not a foreign one', function () {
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

    $this->actingAs($owner)
        ->postJson(route('api.requests.status', $ownRequest), ['action' => 'cancel'])
        ->assertOk();

    $this->actingAs($owner)
        ->postJson(route('api.requests.status', $foreignRequest), ['action' => 'cancel'])
        ->assertForbidden();
});

test('an invalid transition is rejected with a validation error', function () {
    $admin = requestWorkflowAdmin();
    $request = ServiceRequest::factory()->create([
        'status' => RequestStatus::PENDING_REVIEW->value,
    ]);

    $this->actingAs($admin)
        ->postJson(route('api.requests.status', $request), ['action' => 'complete'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'La solicitud no está en un estado compatible con esta acción.');
});

test('a customer cannot register a request for another customer or with a foreign address', function () {
    $owner = User::factory()->create();
    $owner->assignRole(Role::CUSTOMER->value);
    $stranger = User::factory()->create();
    $stranger->assignRole(Role::CUSTOMER->value);
    $ownCustomer = Customer::factory()->for($owner, 'user')->create();
    $foreignCustomer = Customer::factory()->for($stranger, 'user')->create();
    $foreignAddress = CustomerAddress::query()->create([
        'customer_id' => $foreignCustomer->id,
        'address_line1' => 'Calle Ajena 12',
        'latitude' => -17.8,
        'longitude' => -63.2,
    ]);
    $service = Service::factory()->create();
    $basePayload = [
        'customer_id' => $ownCustomer->id,
        'channel_id' => Channel::factory()->create()->id,
        'modality_id' => Modality::factory()->create()->id,
        'items' => [
            ['service_id' => $service->id, 'quantity' => 1],
        ],
    ];

    $this->actingAs($owner)
        ->postJson(route('api.requests.store'), [
            ...$basePayload,
            'customer_id' => $foreignCustomer->id,
        ])
        ->assertForbidden();

    $this->actingAs($owner)
        ->postJson(route('api.requests.store'), [
            ...$basePayload,
            'customer_address_id' => $foreignAddress->id,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'La dirección seleccionada no pertenece al cliente.');

    $this->actingAs($owner)
        ->postJson(route('api.requests.store'), [
            ...$basePayload,
            'distance_km' => 99,
        ])
        ->assertCreated();

    expect(ServiceRequest::query()->count())->toBe(1)
        ->and(ServiceRequest::query()->firstOrFail()->distance_km)->toBeNull();
});
