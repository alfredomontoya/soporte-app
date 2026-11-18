<?php

use App\Actions\Catalog\SetServicePriceAction;
use App\Actions\Quotations\ChangeQuotationStatusAction;
use App\Actions\Quotations\CreateQuotationAction;
use App\Actions\Quotations\ReviseQuotationAction;
use App\Contracts\DistanceProvider;
use App\Data\QuotationCalculationInput;
use App\Exceptions\PricingException;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\DiagnosticPrice;
use App\Models\Modality;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Pricing\PricingSettings;
use App\Services\Pricing\QuotationEngine;

function pricedService(float $price, array $codes = ['branch', 'pickup', 'home']): Service
{
    $service = Service::factory()->create();

    foreach ($codes as $code) {
        $modality = Modality::firstOrCreate(['code' => $code], ['name' => ucfirst($code)]);
        $service->modalities()->attach($modality);
    }

    ServicePrice::factory()->for($service)->create(['price' => $price]);

    return $service;
}

function requestFor(string $code, ?float $distance = null): ServiceRequest
{
    $modality = Modality::firstOrCreate(['code' => $code], ['name' => ucfirst($code)]);

    return ServiceRequest::factory()->for($modality)->create(['distance_km' => $distance]);
}

function calculateFor(ServiceRequest $request, array $services, bool $diagnostic = false, ?float $manualDistance = null): mixed
{
    return app(QuotationEngine::class)->calculate(
        new QuotationCalculationInput($request, $services, $diagnostic, $manualDistance),
    );
}

test('a branch quotation prices services and diagnostic without transport', function () {
    $service = pricedService(100);
    DiagnosticPrice::factory()->create(['price' => 50]);

    $calculation = calculateFor(requestFor('branch'), [
        ['service_id' => $service->id, 'quantity' => 2],
    ], true);

    expect($calculation->subtotal)->toBe(250.0)
        ->and($calculation->transportTotal)->toBe(0.0)
        ->and($calculation->total)->toBe(250.0)
        ->and($calculation->items)->toHaveCount(2)
        ->and($calculation->items[0]['unit_price_snapshot'])->toBe(100.0)
        ->and($calculation->items[1]['concept_type'])->toBe('diagnostic');
});

test('pickup transport applies the rate and both billable trips', function () {
    $service = pricedService(100);

    $calculation = calculateFor(requestFor('pickup', 10), [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    expect($calculation->transportTotal)->toBe(100.0)
        ->and($calculation->homeVisitTotal)->toBe(0.0)
        ->and($calculation->total)->toBe(200.0)
        ->and($calculation->snapshot['distance_source'])->toBe('request');
});

test('home service adds the visit charge and the configured tax', function () {
    $service = pricedService(100);
    app(PricingSettings::class)->setMany(['tax.rate' => 13]);

    $calculation = calculateFor(requestFor('home', 10), [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    expect($calculation->transportTotal)->toBe(100.0)
        ->and($calculation->homeVisitTotal)->toBe(30.0)
        ->and($calculation->taxTotal)->toBe(29.9)
        ->and($calculation->total)->toBe(259.9);
});

test('the minimum transport applies when the distance rate is too small', function () {
    $service = pricedService(100);

    $calculation = calculateFor(requestFor('pickup', 1), [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    expect($calculation->transportTotal)->toBe(40.0);
});

test('pickup bills a single trip when the return trip is disabled', function () {
    $service = pricedService(100);
    app(PricingSettings::class)->setMany(['transport.return_included' => 0]);

    $calculation = calculateFor(requestFor('pickup', 10), [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    expect($calculation->transportTotal)->toBe(50.0)
        ->and($calculation->snapshot['billable_trips'])->toBe(1);
});

test('boolean settings honor string environment values', function () {
    config()->set('support.pricing.pickup_return_included', 'false');
    $service = pricedService(100);

    $calculation = calculateFor(requestFor('pickup', 10), [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    expect($calculation->snapshot['billable_trips'])->toBe(1)
        ->and($calculation->transportTotal)->toBe(50.0);
});

test('distances beyond the coverage limit are rejected', function () {
    $service = pricedService(100);

    expect(fn () => calculateFor(requestFor('pickup', 200), [
        ['service_id' => $service->id, 'quantity' => 1],
    ]))->toThrow(PricingException::class, 'cobertura');
});

test('a service is rejected in a modality it does not allow', function () {
    $service = pricedService(100, ['branch']);

    expect(fn () => calculateFor(requestFor('pickup', 10), [
        ['service_id' => $service->id, 'quantity' => 1],
    ]))->toThrow(PricingException::class, 'modalidad');
});

test('discounts are distributed across the priced items', function () {
    $service = pricedService(100);
    DiagnosticPrice::factory()->create(['price' => 50]);
    app(PricingSettings::class)->setMany(['discount.percent' => 10]);

    $calculation = calculateFor(requestFor('branch'), [
        ['service_id' => $service->id, 'quantity' => 1],
    ], true);

    expect($calculation->subtotal)->toBe(150.0)
        ->and($calculation->discountTotal)->toBe(15.0)
        ->and($calculation->items[0]['discount_amount'])->toBe(10.0)
        ->and($calculation->items[1]['discount_amount'])->toBe(5.0)
        ->and($calculation->total)->toBe(135.0);
});

test('the distance provider is used when the request has no recorded distance', function () {
    config()->set('support.integrations.maps.simulated_distance_km', 12);
    $service = pricedService(100);
    $request = requestFor('pickup');
    $customerId = $request->customer_id;

    $address = CustomerAddress::query()->create([
        'customer_id' => $customerId,
        'address_line1' => 'Calle Falsa 1',
        'latitude' => -17.8,
        'longitude' => -63.2,
    ]);
    $request->update(['customer_address_id' => $address->id]);

    $calculation = calculateFor($request, [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    expect($calculation->snapshot['distance_km'])->toBe(12.0)
        ->and($calculation->snapshot['distance_source'])->toBe('provider')
        ->and($calculation->transportTotal)->toBe(120.0);
});

test('an authorized manual distance overrides the recorded one', function () {
    $service = pricedService(100);

    $calculation = calculateFor(requestFor('pickup', 100), [
        ['service_id' => $service->id, 'quantity' => 1],
    ], false, 4.0);

    expect($calculation->snapshot['distance_source'])->toBe('manual')
        ->and($calculation->transportTotal)->toBe(40.0);
});

test('an accepted quotation keeps its snapshot even after the price changes', function () {
    $service = pricedService(100);
    $request = requestFor('branch');
    $calculation = calculateFor($request, [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    $adminId = User::factory()->create()->id;
    $quotation = app(CreateQuotationAction::class)->handle($request, $calculation);
    app(ChangeQuotationStatusAction::class)->handle($quotation, 'send', $adminId);
    app(ChangeQuotationStatusAction::class)->handle($quotation, 'accept', $adminId);

    app(SetServicePriceAction::class)->handle($service, ['price' => 200]);

    expect((float) $quotation->items()->firstOrFail()->unit_price_snapshot)->toBe(100.0)
        ->and((float) $quotation->total)->toBe(100.0)
        ->and(fn () => app(ReviseQuotationAction::class)->handle($quotation))
        ->toThrow(PricingException::class);
});

test('the request branch is the distance origin and is snapshotted', function () {
    $branch = Branch::factory()->create([
        'latitude' => -17.7,
        'longitude' => -63.1,
    ]);
    $modality = Modality::firstOrCreate(['code' => 'pickup'], ['name' => 'Pickup']);
    $customer = Customer::factory()->create();
    $address = CustomerAddress::create([
        'customer_id' => $customer->id,
        'address_line1' => 'Calle 1',
        'latitude' => -17.8,
        'longitude' => -63.2,
        'is_default' => true,
    ]);
    $request = ServiceRequest::factory()->for($customer)->for($modality)->create([
        'branch_id' => $branch->id,
        'customer_address_id' => $address->id,
        'distance_km' => null,
    ]);
    $service = pricedService(100);

    $provider = new class implements DistanceProvider
    {
        /** @var list<array{float, float, float, float}> */
        public array $calls = [];

        public function distanceInKm(float $originLat, float $originLng, float $destinationLat, float $destinationLng): float
        {
            $this->calls[] = [$originLat, $originLng, $destinationLat, $destinationLng];

            return 10.0;
        }
    };

    app()->instance(DistanceProvider::class, $provider);

    $calculation = app(QuotationEngine::class)->calculate(
        new QuotationCalculationInput($request, [['service_id' => $service->id, 'quantity' => 1]]),
    );

    expect($provider->calls)->toHaveCount(1)
        ->and($provider->calls[0][0])->toBe(-17.7)
        ->and($provider->calls[0][1])->toBe(-63.1)
        ->and($calculation->snapshot['branch']['id'])->toBe($branch->id)
        ->and($calculation->snapshot['branch']['code'])->toBe($branch->code);
});
