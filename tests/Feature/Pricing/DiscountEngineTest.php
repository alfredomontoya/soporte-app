<?php

use App\Data\QuotationCalculation;
use App\Data\QuotationCalculationInput;
use App\DiscountScope;
use App\DiscountType;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Modality;
use App\Models\Promotion;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServicePrice;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Role;
use App\Services\Pricing\PricingSettings;
use App\Services\Pricing\QuotationEngine;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function discountService(float $price, ?ServiceCategory $category = null): Service
{
    $service = Service::factory()->create([
        'service_category_id' => $category?->id ?? ServiceCategory::factory(),
    ]);
    $modality = Modality::firstOrCreate(['code' => 'branch'], ['name' => 'Sucursal']);
    $service->modalities()->attach($modality);
    ServicePrice::factory()->for($service)->create(['price' => $price]);

    return $service;
}

function discountRequest(): ServiceRequest
{
    $modality = Modality::firstOrCreate(['code' => 'branch'], ['name' => 'Sucursal']);

    return ServiceRequest::factory()->for($modality)->create();
}

/**
 * @param  list<array{service_id: int, quantity: int}>  $services
 * @param  array<string, mixed>  $options
 */
function discountCalculate(ServiceRequest $request, array $services, array $options = []): QuotationCalculation
{
    return app(QuotationEngine::class)->calculate(new QuotationCalculationInput(
        request: $request,
        services: $services,
        comboIds: $options['combos'] ?? [],
        couponCode: $options['coupon'] ?? null,
        manualDiscountAmount: $options['manual'] ?? null,
        manualDiscountReason: $options['reason'] ?? null,
        manualDiscountAuthorizedBy: $options['authorizer'] ?? null,
    ));
}

test('a percentage promotion discounts only its scoped service', function () {
    $scoped = discountService(100);
    $other = discountService(100);
    $promotion = Promotion::factory()->create([
        'discount_type' => DiscountType::PERCENT->value,
        'discount_value' => 10,
        'applies_to' => DiscountScope::SERVICE->value,
        'is_cumulative' => true,
    ]);
    $promotion->services()->attach($scoped);

    $calculation = discountCalculate(discountRequest(), [
        ['service_id' => $scoped->id, 'quantity' => 1],
        ['service_id' => $other->id, 'quantity' => 1],
    ]);

    expect($calculation->discountTotal)->toBe(10.0)
        ->and($calculation->items[0]['discount_amount'])->toBe(10.0)
        ->and($calculation->items[1]['discount_amount'])->toBe(0.0)
        ->and($calculation->total)->toBe(190.0);
});

test('a fixed promotion is capped by its maximum amount', function () {
    $service = discountService(100);
    Promotion::factory()->create([
        'discount_type' => DiscountType::FIXED->value,
        'discount_value' => 50,
        'max_discount_amount' => 20,
        'applies_to' => DiscountScope::ALL->value,
    ]);

    $calculation = discountCalculate(discountRequest(), [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    expect($calculation->discountTotal)->toBe(20.0)
        ->and($calculation->total)->toBe(80.0);
});

test('a category promotion only touches services in that category', function () {
    $category = ServiceCategory::factory()->create();
    $inside = discountService(100, $category);
    $outside = discountService(100);
    Promotion::factory()->create([
        'discount_type' => DiscountType::PERCENT->value,
        'discount_value' => 10,
        'applies_to' => DiscountScope::CATEGORY->value,
        'service_category_id' => $category->id,
        'is_cumulative' => true,
    ]);

    $calculation = discountCalculate(discountRequest(), [
        ['service_id' => $inside->id, 'quantity' => 1],
        ['service_id' => $outside->id, 'quantity' => 1],
    ]);

    expect($calculation->discountTotal)->toBe(10.0)
        ->and($calculation->items[0]['discount_amount'])->toBe(10.0)
        ->and($calculation->items[1]['discount_amount'])->toBe(0.0);
});

test('a customer promotion only applies to the quotation customer', function () {
    $service = discountService(100);
    $request = discountRequest();
    Promotion::factory()->create([
        'discount_type' => DiscountType::FIXED->value,
        'discount_value' => 30,
        'applies_to' => DiscountScope::CUSTOMER->value,
        'customer_id' => $request->customer_id,
    ]);

    $calculation = discountCalculate($request, [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    expect($calculation->discountTotal)->toBe(30.0);

    $otherRequest = discountRequest();
    $foreign = discountCalculate($otherRequest, [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    expect($foreign->discountTotal)->toBe(0.0);
});

test('a quantity promotion waits for the minimum quantity', function () {
    $service = discountService(100);
    Promotion::factory()->create([
        'discount_type' => DiscountType::PERCENT->value,
        'discount_value' => 10,
        'applies_to' => DiscountScope::ALL->value,
        'min_quantity' => 2,
        'is_cumulative' => true,
    ]);

    $single = discountCalculate(discountRequest(), [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);
    $double = discountCalculate(discountRequest(), [
        ['service_id' => $service->id, 'quantity' => 2],
    ]);

    expect($single->discountTotal)->toBe(0.0)
        ->and($double->discountTotal)->toBe(20.0);
});

test('a non cumulative promotion does not stack on another discount', function () {
    $service = discountService(100);
    Promotion::factory()->create([
        'discount_type' => DiscountType::PERCENT->value,
        'discount_value' => 10,
        'applies_to' => DiscountScope::ALL->value,
        'is_cumulative' => true,
    ]);
    Promotion::factory()->create([
        'discount_type' => DiscountType::PERCENT->value,
        'discount_value' => 20,
        'applies_to' => DiscountScope::ALL->value,
        'is_cumulative' => false,
    ]);

    $calculation = discountCalculate(discountRequest(), [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    expect($calculation->discountTotal)->toBe(10.0)
        ->and($calculation->snapshot['discounts']['rejected'])->toHaveCount(1);
});

test('expired promotions and exhausted promotions are ignored', function () {
    $service = discountService(100);
    Promotion::factory()->create([
        'discount_value' => 10,
        'starts_at' => now()->subMonth(),
        'ends_at' => now()->subDay(),
    ]);
    Promotion::factory()->create([
        'discount_value' => 10,
        'max_uses' => 5,
        'used_count' => 5,
    ]);

    $calculation = discountCalculate(discountRequest(), [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    expect($calculation->discountTotal)->toBe(0.0);
});

test('the global discount ceiling limits every accumulated rule', function () {
    $service = discountService(100);
    app(PricingSettings::class)->setMany(['discount.max_percent' => 10]);
    Promotion::factory()->create([
        'discount_type' => DiscountType::FIXED->value,
        'discount_value' => 50,
        'applies_to' => DiscountScope::ALL->value,
        'is_cumulative' => true,
    ]);

    $calculation = discountCalculate(discountRequest(), [
        ['service_id' => $service->id, 'quantity' => 1],
    ]);

    expect($calculation->discountTotal)->toBe(10.0);
});

test('a cumulative coupon discounts its allowed services', function () {
    $allowed = discountService(100);
    $other = discountService(100);
    $coupon = Coupon::factory()->create([
        'code' => 'CUPON50',
        'discount_type' => DiscountType::PERCENT->value,
        'discount_value' => 50,
        'is_cumulative' => true,
    ]);
    $coupon->services()->attach($allowed);

    $calculation = discountCalculate(discountRequest(), [
        ['service_id' => $allowed->id, 'quantity' => 1],
        ['service_id' => $other->id, 'quantity' => 1],
    ], ['coupon' => 'cupon50']);

    expect($calculation->discountTotal)->toBe(50.0)
        ->and($calculation->couponId)->toBe($coupon->id)
        ->and($calculation->items[0]['discount_amount'])->toBe(50.0)
        ->and($calculation->items[1]['discount_amount'])->toBe(0.0);
});

test('a coupon respects its minimum amount and per customer limit', function () {
    $service = discountService(100);
    $request = discountRequest();
    $coupon = Coupon::factory()->create([
        'code' => 'MINIMO',
        'min_amount' => 500,
        'uses_per_customer' => 1,
        'is_cumulative' => true,
    ]);

    $tooSmall = discountCalculate($request, [
        ['service_id' => $service->id, 'quantity' => 1],
    ], ['coupon' => 'MINIMO']);

    expect($tooSmall->discountTotal)->toBe(0.0);

    CouponRedemption::query()->create([
        'coupon_id' => $coupon->id,
        'customer_id' => $request->customer_id,
        'used_at' => now(),
    ]);

    $exhausted = discountCalculate($request, [
        ['service_id' => $service->id, 'quantity' => 5],
    ], ['coupon' => 'MINIMO']);

    expect($exhausted->discountTotal)->toBe(0.0);
});

test('a manual discount is applied only when an authorized user backs it', function () {
    $service = discountService(100);
    $request = discountRequest();

    $unauthorized = discountCalculate($request, [
        ['service_id' => $service->id, 'quantity' => 1],
    ], ['manual' => 20, 'reason' => 'Cortesía']);

    expect($unauthorized->discountTotal)->toBe(0.0)
        ->and($unauthorized->manualDiscountAmount)->toBe(0.0);

    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    $authorized = discountCalculate($request, [
        ['service_id' => $service->id, 'quantity' => 1],
    ], [
        'manual' => 20,
        'reason' => 'Cortesía',
        'authorizer' => $admin->id,
    ]);

    expect($authorized->discountTotal)->toBe(20.0)
        ->and($authorized->manualDiscountAmount)->toBe(20.0)
        ->and($authorized->manualDiscountAuthorizedBy)->toBe($admin->id)
        ->and($authorized->manualDiscountReason)->toBe('Cortesía');
});
