<?php

use App\DiscountScope;
use App\DiscountType;
use App\Models\AuditLog;
use App\Models\Combo;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Customer;
use App\Models\Modality;
use App\Models\Promotion;
use App\Models\Quotation;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function promotionsAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    return $admin;
}

function promotionsCustomer(): User
{
    $customer = User::factory()->create();
    $customer->assignRole(Role::CUSTOMER->value);

    return $customer;
}

function promotionsService(float $price): Service
{
    $service = Service::factory()->create();
    $modality = Modality::firstOrCreate(['code' => 'branch'], ['name' => 'Sucursal']);
    $service->modalities()->attach($modality);
    ServicePrice::factory()->for($service)->create(['price' => $price]);

    return $service;
}

function promotionsRequest(User $user): ServiceRequest
{
    $customer = Customer::factory()->for($user, 'user')->create();
    $modality = Modality::firstOrCreate(['code' => 'branch'], ['name' => 'Sucursal']);

    return ServiceRequest::factory()->for($customer)->for($modality)->create();
}

test('an administrator can create a promotion with services and modalities', function () {
    $service = promotionsService(100);
    $modality = Modality::query()->firstOrFail();

    $this->actingAs(promotionsAdmin())->postJson(route('api.promotions.store'), [
        'name' => '10% en laptops',
        'code' => 'promo-10',
        'discount_type' => DiscountType::PERCENT->value,
        'discount_value' => 10,
        'applies_to' => DiscountScope::SERVICE->value,
        'is_cumulative' => true,
        'service_ids' => [$service->id],
        'modality_ids' => [$modality->id],
    ])->assertCreated()
        ->assertJsonPath('code', 'PROMO-10')
        ->assertJsonPath('services.0.id', $service->id)
        ->assertJsonPath('modalities.0.id', $modality->id);
});

test('a customer cannot create promotions but can list the active ones', function () {
    $customer = promotionsCustomer();
    $active = Promotion::factory()->create(['name' => 'Activa']);
    Promotion::factory()->create(['name' => 'Inactiva', 'is_active' => false]);

    $this->actingAs($customer)->postJson(route('api.promotions.store'), [
        'name' => 'No permitida',
        'discount_type' => DiscountType::PERCENT->value,
        'discount_value' => 10,
        'applies_to' => DiscountScope::ALL->value,
    ])->assertForbidden();

    $this->actingAs($customer)->getJson(route('api.promotions.index'))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', $active->id);
});

test('an administrator can create a combo and its discount is calculated', function () {
    $first = promotionsService(100);
    $second = promotionsService(100);
    $modality = Modality::query()->firstOrFail();

    $this->actingAs(promotionsAdmin())->postJson(route('api.combos.store'), [
        'name' => 'Combo oficina',
        'individual_price' => 200,
        'promotional_price' => 170,
        'items' => [
            ['service_id' => $first->id, 'quantity' => 1],
            ['service_id' => $second->id, 'quantity' => 1],
        ],
        'modality_ids' => [$modality->id],
    ])->assertCreated()
        ->assertJsonPath('name', 'Combo oficina')
        ->assertJsonCount(2, 'items');

    $combo = Combo::query()->firstOrFail();

    expect((float) $combo->discount_amount)->toBe(30.0)
        ->and($combo->items()->count())->toBe(2);
});

test('an administrator can create a coupon and its code is normalized', function () {
    $this->actingAs(promotionsAdmin())->postJson(route('api.coupons.store'), [
        'code' => 'bienvenido10',
        'discount_type' => DiscountType::PERCENT->value,
        'discount_value' => 10,
        'max_uses' => 10,
        'uses_per_customer' => 1,
        'is_cumulative' => false,
    ])->assertCreated()
        ->assertJsonPath('code', 'BIENVENIDO10');

    expect(Coupon::query()->where('code', 'BIENVENIDO10')->exists())->toBeTrue();
});

test('a quotation prices a combo with its promotional price', function () {
    $service = promotionsService(100);
    $combo = Combo::factory()->create([
        'individual_price' => 200,
        'promotional_price' => 170,
        'discount_amount' => 30,
    ]);
    $combo->services()->attach($service, ['quantity' => 1]);
    $request = promotionsRequest(promotionsCustomer());

    $this->actingAs(promotionsAdmin())->postJson(route('api.quotations.calculate'), [
        'service_request_id' => $request->id,
        'combo_ids' => [$combo->id],
    ])->assertOk()
        ->assertJsonPath('subtotal', 170)
        ->assertJsonPath('total', 170)
        ->assertJsonPath('items.0.concept_type', 'combo');
});

test('promotions, coupons and manual discounts combine and redeem on acceptance', function () {
    $admin = promotionsAdmin();
    $customer = promotionsCustomer();
    $service = promotionsService(100);
    $request = promotionsRequest($customer);

    $promotion = Promotion::factory()->create([
        'discount_type' => DiscountType::PERCENT->value,
        'discount_value' => 10,
        'applies_to' => DiscountScope::ALL->value,
        'is_cumulative' => true,
    ]);
    $coupon = Coupon::factory()->create([
        'code' => 'CUPON10',
        'discount_type' => DiscountType::PERCENT->value,
        'discount_value' => 10,
        'max_uses' => 5,
        'uses_per_customer' => 1,
        'is_cumulative' => true,
    ]);

    $payload = [
        'service_request_id' => $request->id,
        'services' => [['service_id' => $service->id, 'quantity' => 1]],
        'coupon_code' => 'CUPON10',
        'manual_discount_amount' => 5,
        'manual_discount_reason' => 'Cortesía comercial',
    ];

    $this->actingAs($admin)->postJson(route('api.quotations.calculate'), $payload)
        ->assertOk()
        ->assertJsonPath('discount_total', 25)
        ->assertJsonPath('total', 75)
        ->assertJsonPath('coupon_id', $coupon->id)
        ->assertJsonPath('manual_discount_amount', 5);

    $quotation = $this->actingAs($admin)->postJson(route('api.quotations.store'), $payload)
        ->assertCreated()
        ->assertJsonPath('discount_total', '25.00')
        ->assertJsonPath('manual_discount_amount', '5.00')
        ->assertJsonPath('coupon_id', $coupon->id);

    $quotationId = (int) $quotation->json('id');
    $quotation = Quotation::query()->findOrFail($quotationId);

    expect($quotation->manual_discount_reason)->toBe('Cortesía comercial')
        ->and($quotation->manual_discount_authorized_by)->toBe($admin->id)
        ->and(AuditLog::query()->where('action', 'manual_discount_applied')->exists())->toBeTrue();

    $this->actingAs($admin)->postJson(route('api.quotations.send', $quotation))->assertOk();
    $this->actingAs($admin)->postJson(route('api.quotations.accept', $quotation))->assertOk();

    expect(CouponRedemption::query()->where('quotation_id', $quotation->id)->count())->toBe(1)
        ->and($promotion->refresh()->used_count)->toBe(1)
        ->and(AuditLog::query()->where('action', 'discounts_redeemed')->exists())->toBeTrue();

    $this->actingAs($admin)->postJson(route('api.quotations.calculate'), $payload)
        ->assertOk()
        ->assertJsonPath('discount_total', 15);
});

test('a customer cannot send a manual discount', function () {
    $customer = promotionsCustomer();
    $service = promotionsService(100);
    $request = promotionsRequest($customer);

    $this->actingAs($customer)->postJson(route('api.quotations.calculate'), [
        'service_request_id' => $request->id,
        'services' => [['service_id' => $service->id, 'quantity' => 1]],
        'manual_discount_amount' => 10,
        'manual_discount_reason' => 'Intento',
    ])->assertUnprocessable()
        ->assertJsonValidationErrorFor('manual_discount_amount');
});
