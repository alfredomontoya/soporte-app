<?php

use App\Models\ServiceRequest;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianAvailability;
use App\Models\User;
use App\RequestStatus;
use App\Role;
use App\VisitStatus;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function schedulingAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    return $admin;
}

function schedulingRequest(): ServiceRequest
{
    return ServiceRequest::factory()->create([
        'status' => RequestStatus::CONFIRMED->value,
    ]);
}

test('an administrator can schedule a visit for a confirmed request', function () {
    $admin = schedulingAdmin();
    $technician = Technician::factory()->create();
    $request = schedulingRequest();
    $scheduledAt = now()->addDay()->setTime(10, 0);

    $this->actingAs($admin)
        ->postJson(route('api.requests.visits.store', $request), [
            'technician_id' => $technician->id,
            'scheduled_at' => $scheduledAt->toDateTimeString(),
        ])
        ->assertCreated()
        ->assertJsonPath('status', VisitStatus::SCHEDULED->value)
        ->assertJsonPath('technician_id', $technician->id);

    expect($request->refresh()->status)->toBe(RequestStatus::SCHEDULED->value)
        ->and($request->visits()->count())->toBe(1);
});

test('an administrator can reschedule an existing visit', function () {
    $admin = schedulingAdmin();
    $technician = Technician::factory()->create();
    $request = schedulingRequest();
    $visit = ServiceVisit::factory()
        ->for($request, 'request')
        ->for($technician)
        ->create(['scheduled_at' => now()->addDay()->setTime(9, 0)]);

    $newTime = now()->addDay()->setTime(15, 0);

    $this->actingAs($admin)
        ->patchJson(route('api.visits.update', $visit), [
            'technician_id' => $technician->id,
            'scheduled_at' => $newTime->toDateTimeString(),
        ])
        ->assertOk()
        ->assertJsonPath('scheduled_at', $newTime->toJSON());

    expect($visit->refresh()->scheduled_at?->equalTo($newTime))->toBeTrue();
});

test('overlapping visits for the same technician are rejected', function () {
    $admin = schedulingAdmin();
    $technician = Technician::factory()->create();
    $firstRequest = schedulingRequest();
    $secondRequest = schedulingRequest();
    $scheduledAt = now()->addDay()->setTime(11, 0);

    $this->actingAs($admin)
        ->postJson(route('api.requests.visits.store', $firstRequest), [
            'technician_id' => $technician->id,
            'scheduled_at' => $scheduledAt->toDateTimeString(),
        ])
        ->assertCreated();

    $this->actingAs($admin)
        ->postJson(route('api.requests.visits.store', $secondRequest), [
            'technician_id' => $technician->id,
            'scheduled_at' => $scheduledAt->copy()->addMinutes(30)->toDateTimeString(),
        ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'El técnico ya tiene una visita en ese horario.');
});

test('a visit outside the technician availability is rejected', function () {
    $admin = schedulingAdmin();
    $technician = Technician::factory()->create();
    $request = schedulingRequest();
    $scheduledAt = now()->addDay()->setTime(15, 0);

    TechnicianAvailability::query()->create([
        'technician_id' => $technician->id,
        'day_of_week' => Carbon::parse($scheduledAt)->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '12:00:00',
        'is_available' => true,
    ]);

    $this->actingAs($admin)
        ->postJson(route('api.requests.visits.store', $request), [
            'technician_id' => $technician->id,
            'scheduled_at' => $scheduledAt->toDateTimeString(),
        ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'El técnico no tiene disponibilidad en ese horario.');
});

test('an assigned technician can start and complete a visit', function () {
    $technician = Technician::factory()->create();
    $technician->user->assignRole(Role::TECHNICIAN->value);
    $request = ServiceRequest::factory()->create([
        'status' => RequestStatus::SCHEDULED->value,
    ]);
    $visit = ServiceVisit::factory()
        ->for($request, 'request')
        ->for($technician)
        ->create();

    $this->actingAs($technician->user)
        ->postJson(route('api.visits.status', $visit), ['action' => 'start'])
        ->assertOk()
        ->assertJsonPath('status', VisitStatus::IN_PROGRESS->value);

    $this->actingAs($technician->user)
        ->postJson(route('api.visits.status', $visit), ['action' => 'complete'])
        ->assertOk()
        ->assertJsonPath('status', VisitStatus::COMPLETED->value);

    expect($visit->refresh()->finished_at)->not->toBeNull()
        ->and($request->refresh()->status)->toBe(RequestStatus::COMPLETED->value);
});

test('a technician cannot advance another technician visit', function () {
    $owner = Technician::factory()->create();
    $owner->user->assignRole(Role::TECHNICIAN->value);
    $stranger = Technician::factory()->create();
    $stranger->user->assignRole(Role::TECHNICIAN->value);

    $request = ServiceRequest::factory()->create([
        'status' => RequestStatus::SCHEDULED->value,
    ]);
    $visit = ServiceVisit::factory()
        ->for($request, 'request')
        ->for($owner)
        ->create();

    $this->actingAs($stranger->user)
        ->postJson(route('api.visits.status', $visit), ['action' => 'start'])
        ->assertForbidden();
});

test('an administrator sees every active technician for assignment', function () {
    $admin = schedulingAdmin();
    $active = Technician::factory()->create(['is_active' => true]);
    Technician::factory()->create(['is_active' => false]);

    $response = $this->actingAs($admin)
        ->getJson(route('api.scheduling.technicians'))
        ->assertOk();

    $ids = collect($response->json())->pluck('id');

    expect($ids)->toHaveCount(1)
        ->and($ids->first())->toBe($active->id);
});

test('a technician only receives their own record from the assignment endpoint', function () {
    $owner = Technician::factory()->create();
    $owner->user->assignRole(Role::TECHNICIAN->value);
    Technician::factory()->create();

    $response = $this->actingAs($owner->user)
        ->getJson(route('api.scheduling.technicians'))
        ->assertOk();

    $ids = collect($response->json())->pluck('id');

    expect($ids)->toHaveCount(1)
        ->and($ids->first())->toBe($owner->id);
});
