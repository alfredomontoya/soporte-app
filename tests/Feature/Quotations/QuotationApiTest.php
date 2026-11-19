<?php

use App\Actions\Catalog\SetServicePriceAction;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Customer;
use App\Models\Modality;
use App\Models\Quotation;
use App\Models\QuotationApproval;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function apiAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    return $admin;
}

function apiCustomer(): User
{
    $customer = User::factory()->create();
    $customer->assignRole(Role::CUSTOMER->value);

    return $customer;
}

function apiPricedService(float $price, string $code = 'branch'): Service
{
    $service = Service::factory()->create();
    $modality = Modality::firstOrCreate(['code' => $code], ['name' => ucfirst($code)]);
    $service->modalities()->attach($modality);
    ServicePrice::factory()->for($service)->create(['price' => $price]);

    return $service;
}

function apiQuotationRequest(User $customer, string $code = 'branch'): ServiceRequest
{
    $customerRecord = Customer::factory()->for($customer, 'user')->create();
    $modality = Modality::firstOrCreate(['code' => $code], ['name' => ucfirst($code)]);

    return ServiceRequest::factory()
        ->for($customerRecord)
        ->for($modality)
        ->create();
}

function apiPayload(ServiceRequest $request, Service $service, array $extra = []): array
{
    return array_merge([
        'service_request_id' => $request->id,
        'services' => [['service_id' => $service->id, 'quantity' => 2]],
    ], $extra);
}

test('an administrator can calculate totals without persisting a quotation', function () {
    $service = apiPricedService(100);
    $request = apiQuotationRequest(apiCustomer());

    $this->actingAs(apiAdmin())->postJson(route('api.quotations.calculate'), apiPayload($request, $service))
        ->assertOk()
        ->assertJsonPath('total', 200)
        ->assertJsonPath('items.0.unit_price_snapshot', 100);

    expect(Quotation::query()->count())->toBe(0);
});

test('amounts injected by the caller are ignored by the engine', function () {
    $service = apiPricedService(100);
    $request = apiQuotationRequest(apiCustomer());

    $this->actingAs(apiAdmin())->postJson(route('api.quotations.calculate'), apiPayload($request, $service, [
        'subtotal' => 1,
        'transport_total' => 1,
        'total' => 1,
        'items' => [['unit_price_snapshot' => 1]],
    ]))->assertOk()->assertJsonPath('total', 200);
});

test('an empty quotation request reports both required fields', function () {
    $this->actingAs(apiAdmin())->postJson(route('api.quotations.calculate'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['service_request_id', 'services']);
});

test('a customer cannot set a manual distance', function () {
    $customer = apiCustomer();
    $service = apiPricedService(100);
    $request = apiQuotationRequest($customer);

    $this->actingAs($customer)->postJson(route('api.quotations.calculate'), apiPayload($request, $service, [
        'manual_distance_km' => 10,
    ]))->assertUnprocessable()->assertJsonValidationErrorFor('manual_distance_km');
});

test('an administrator can set a manual distance when the map provider is unavailable', function () {
    $service = apiPricedService(100, 'pickup');
    $request = apiQuotationRequest(apiCustomer(), 'pickup');

    $this->actingAs(apiAdmin())->postJson(route('api.quotations.calculate'), apiPayload($request, $service, [
        'manual_distance_km' => 8,
    ]))->assertOk()
        ->assertJsonPath('total', 280)
        ->assertJsonPath('snapshot.distance_source', 'manual');
});

test('an administrator can issue a draft quotation and send it', function () {
    $service = apiPricedService(100);
    $request = apiQuotationRequest(apiCustomer());

    $this->actingAs(apiAdmin())->postJson(route('api.quotations.store'), apiPayload($request, $service, [
        'notes' => 'Cotización inicial',
    ]))->assertCreated()
        ->assertJsonPath('version', 1)
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('total', '200.00');

    $quotation = Quotation::query()->firstOrFail();

    expect($quotation->items()->count())->toBe(1)
        ->and(str_starts_with($quotation->code, 'COT-'))->toBeTrue()
        ->and($quotation->valid_until)->not->toBeNull();

    $this->actingAs(apiAdmin())->postJson(route('api.quotations.send', $quotation))
        ->assertOk()
        ->assertJsonPath('status', 'sent');
});

test('a customer can accept only their own sent quotation', function () {
    $customer = apiCustomer();
    $request = apiQuotationRequest($customer);
    $quotation = Quotation::factory()->for($request, 'request')->create([
        'status' => 'sent',
        'customer_id' => $request->customer_id,
        'valid_until' => now()->addDays(5),
    ]);

    $this->actingAs($customer)->postJson(route('api.quotations.accept', $quotation))
        ->assertOk()
        ->assertJsonPath('status', 'accepted');

    expect($quotation->refresh()->accepted_at)->not->toBeNull()
        ->and($quotation->approvals()->where('decision', 'accepted')->exists())->toBeTrue();
});

test('a customer cannot accept a quotation belonging to another customer', function () {
    $stranger = apiCustomer();
    $foreignRequest = apiQuotationRequest($stranger);
    $quotation = Quotation::factory()->for($foreignRequest, 'request')->create([
        'status' => 'sent',
        'customer_id' => $foreignRequest->customer_id,
    ]);

    $this->actingAs(apiCustomer())->postJson(route('api.quotations.accept', $quotation))->assertForbidden();
});

test('a revision creates a new version and supersedes the previous one', function () {
    $admin = apiAdmin();
    $service = apiPricedService(100);
    $request = apiQuotationRequest(apiCustomer());

    $this->actingAs($admin)->postJson(route('api.quotations.store'), apiPayload($request, $service))->assertCreated();
    $quotation = Quotation::query()->firstOrFail();

    app(SetServicePriceAction::class)->handle($service, ['price' => 150]);

    $this->actingAs($admin)->postJson(route('api.quotations.revise', $quotation))
        ->assertCreated()
        ->assertJsonPath('version', 2)
        ->assertJsonPath('total', '300.00');

    expect($quotation->refresh()->status)->toBe('superseded')
        ->and(Quotation::query()->where('service_request_id', $request->id)->count())->toBe(2);
});

test('an accepted quotation cannot be revised through the API', function () {
    $admin = apiAdmin();
    $service = apiPricedService(100);
    $request = apiQuotationRequest(apiCustomer());

    $this->actingAs($admin)->postJson(route('api.quotations.store'), apiPayload($request, $service))->assertCreated();
    $quotation = Quotation::query()->firstOrFail();
    $this->actingAs($admin)->postJson(route('api.quotations.send', $quotation))->assertOk();
    $this->actingAs($admin)->postJson(route('api.quotations.accept', $quotation))->assertOk();

    $this->actingAs($admin)->postJson(route('api.quotations.revise', $quotation))->assertForbidden();
});

test('a customer cannot calculate or store a quotation for a foreign request', function () {
    $owner = apiCustomer();
    $stranger = apiCustomer();
    $foreignRequest = apiQuotationRequest($owner);
    $service = apiPricedService(100);

    $this->actingAs($stranger)
        ->postJson(route('api.quotations.calculate'), apiPayload($foreignRequest, $service))
        ->assertForbidden();

    $this->actingAs($stranger)
        ->postJson(route('api.quotations.store'), apiPayload($foreignRequest, $service))
        ->assertForbidden();

    expect(Quotation::query()->count())->toBe(0);
});

test('an expired sent quotation cannot be accepted', function () {
    $customer = apiCustomer();
    $request = apiQuotationRequest($customer);
    $quotation = Quotation::factory()->for($request, 'request')->create([
        'status' => 'sent',
        'customer_id' => $request->customer_id,
        'valid_until' => now()->subMinute(),
    ]);

    $this->actingAs($customer)
        ->postJson(route('api.quotations.accept', $quotation))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'La cotización ha vencido y no puede aceptarse.');

    expect($quotation->refresh()->status)->toBe('sent')
        ->and($quotation->accepted_at)->toBeNull()
        ->and($quotation->approved_by)->toBeNull()
        ->and(QuotationApproval::query()->count())->toBe(0)
        ->and(CouponRedemption::query()->count())->toBe(0);
});

test('the quotation index exposes only visible quotations with their coupon codes', function () {
    $owner = apiCustomer();
    $ownRequest = apiQuotationRequest($owner);
    $foreignRequest = apiQuotationRequest(apiCustomer());
    $coupon = Coupon::factory()->create();

    $ownQuotation = Quotation::factory()->for($ownRequest, 'request')->create([
        'customer_id' => $ownRequest->customer_id,
        'coupon_id' => $coupon->id,
        'status' => 'sent',
    ]);
    Quotation::factory()->for($foreignRequest, 'request')->create([
        'customer_id' => $foreignRequest->customer_id,
        'status' => 'sent',
    ]);

    $this->actingAs($owner)->getJson(route('api.quotations.index'))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', $ownQuotation->id)
        ->assertJsonPath('0.coupon_code', $coupon->code);

    $this->actingAs(apiAdmin())->getJson(route('api.quotations.index'))
        ->assertOk()
        ->assertJsonCount(2);
});
