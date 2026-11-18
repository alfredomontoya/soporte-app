<?php

use App\Actions\Catalog\SetServicePriceAction;
use App\Models\DiagnosticPrice;
use App\Models\Modality;
use App\Models\PricingSetting;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Role;
use App\Services\Pricing\CatalogPriceResolver;
use App\Services\Pricing\PricingSettings;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function catalogAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    return $admin;
}

function catalogCustomer(): User
{
    $customer = User::factory()->create();
    $customer->assignRole(Role::CUSTOMER->value);

    return $customer;
}

test('an administrator can create a category and a service with its modalities', function () {
    $response = $this->actingAs(catalogAdmin())->postJson(route('api.catalog.categories.store'), [
        'name' => 'Redes y conectividad avanzada',
        'sort_order' => 7,
    ])->assertCreated()->assertJsonPath('name', 'Redes y conectividad avanzada');

    $categoryId = $response->json('id');
    expect($categoryId)->not->toBeNull();

    $branch = Modality::factory()->create(['code' => 'branch']);
    $home = Modality::factory()->create(['code' => 'home']);

    $this->actingAs(catalogAdmin())->postJson(route('api.catalog.services.store'), [
        'service_category_id' => $categoryId,
        'name' => 'Instalación de Access Point',
        'description' => 'Configuración e instalación en sitio',
        'modality_ids' => [$branch->id, $home->id],
    ])->assertCreated()->assertJsonPath('name', 'Instalación de Access Point');

    $service = Service::query()->where('slug', 'instalacion-de-access-point')->firstOrFail();

    expect($service->modalities()->pluck('modalities.id')->all())->toEqualCanonicalizing([$branch->id, $home->id]);
});

test('a customer cannot change the catalog', function () {
    $this->actingAs(catalogCustomer())
        ->postJson(route('api.catalog.categories.store'), ['name' => 'Sin permisos'])
        ->assertForbidden();

    $this->actingAs(catalogCustomer())
        ->patchJson(route('api.catalog.pricing-settings.update'), ['settings' => []])
        ->assertForbidden();
});

test('a guest cannot read the catalog', function () {
    $this->getJson(route('api.catalog.services'))->assertUnauthorized();
});

test('a new service price closes the previous version without rewriting its dates', function () {
    $service = Service::factory()->create();
    $original = ServicePrice::factory()->for($service)->create([
        'price' => 100,
        'valid_from' => now()->subMonth(),
        'valid_to' => null,
    ]);

    $this->actingAs(catalogAdmin())->postJson(route('api.catalog.services.prices.store', $service), [
        'price' => 150,
    ])->assertCreated()->assertJsonPath('price', '150.00');

    expect($original->refresh()->valid_to)->not->toBeNull()
        ->and($service->prices()->whereNull('valid_to')->firstOrFail()->price)->toBe('150.00');
});

test('the price endpoint rejects a negative amount', function () {
    $service = Service::factory()->create();

    $this->actingAs(catalogAdmin())->postJson(route('api.catalog.services.prices.store', $service), [
        'price' => -5,
    ])->assertUnprocessable()->assertJsonValidationErrorFor('price');
});

test('a diagnostic price change creates a new version', function () {
    $this->actingAs(catalogAdmin())->postJson(route('api.catalog.diagnostic-prices.store'), [
        'price' => 75,
    ])->assertCreated()->assertJsonPath('price', '75.00');

    $this->actingAs(catalogAdmin())->postJson(route('api.catalog.diagnostic-prices.store'), [
        'price' => 90,
    ])->assertCreated()->assertJsonPath('price', '90.00');

    expect(DiagnosticPrice::query()->count())->toBe(2)
        ->and(DiagnosticPrice::query()->whereNull('valid_to')->count())->toBe(1);
});

test('an administrator can update transport parameters used by the engine', function () {
    $this->actingAs(catalogAdmin())->patchJson(route('api.catalog.pricing-settings.update'), [
        'settings' => [
            ['key' => 'transport.rate_per_km', 'value' => 8],
            ['key' => 'tax.rate', 'value' => 13],
        ],
    ])->assertOk()->assertJsonPath('0.key', 'tax.rate');

    $stored = PricingSetting::query()->where('key', 'transport.rate_per_km')->firstOrFail();

    expect((float) json_decode((string) $stored->getRawOriginal('value'), true)['value'])->toBe(8.0)
        ->and(app(PricingSettings::class)->float('transport.rate_per_km', 0))->toBe(8.0);
});

test('the price action snapshots remain valid after the catalog changes', function () {
    $service = Service::factory()->create();
    app(SetServicePriceAction::class)->handle($service, ['price' => 100]);

    $price = app(CatalogPriceResolver::class)->servicePrice($service);

    app(SetServicePriceAction::class)->handle($service, ['price' => 200]);

    expect((float) $price->price)->toBe(100.0)
        ->and((float) app(CatalogPriceResolver::class)->servicePrice($service)->price)->toBe(200.0);
});
