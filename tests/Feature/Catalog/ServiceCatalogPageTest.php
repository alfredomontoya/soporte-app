<?php

use App\DiscountScope;
use App\Models\Combo;
use App\Models\Customer;
use App\Models\Modality;
use App\Models\Promotion;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServicePrice;
use Inertia\Testing\AssertableInertia as Assert;

function catalogPageService(array $attributes = []): Service
{
    $service = Service::factory()->create($attributes);

    ServicePrice::factory()->for($service)->create([
        'price' => 120,
        'currency' => config('support.currency'),
    ]);

    return $service;
}

test('guests can open the service catalogue page', function () {
    $this->withoutVite();

    $this->get(route('services.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('services/index')
            ->has('categories')
            ->has('services')
            ->has('combos')
            ->has('promotions')
            ->has('top_services')
            ->where('currency', config('support.currency')));
});

test('the catalogue only exposes active services with their current price and modalities', function () {
    $this->withoutVite();

    $category = ServiceCategory::factory()->create(['name' => 'Laptops']);
    ServiceCategory::factory()->create(['name' => 'Oculto', 'is_active' => false]);
    $modality = Modality::factory()->create(['code' => 'branch']);

    $service = catalogPageService([
        'service_category_id' => $category->id,
        'name' => 'Mantenimiento preventivo',
        'description' => 'Revisión completa del equipo.',
    ]);
    $service->modalities()->attach($modality);

    catalogPageService(['name' => 'Servicio inactivo', 'is_active' => false]);

    $this->get(route('services.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('services/index')
            ->has('services', 1)
            ->where('services.0.id', $service->id)
            ->where('services.0.name', 'Mantenimiento preventivo')
            ->where('services.0.description', 'Revisión completa del equipo.')
            ->where('services.0.current_price', '120.00')
            ->where('services.0.category', 'Laptops')
            ->where('services.0.modalities.0.code', 'branch'));
});

test('the catalogue only lists combos available now', function () {
    $this->withoutVite();

    $available = Combo::factory()->create([
        'name' => 'Combo vigente',
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDay(),
    ]);
    Combo::factory()->create(['name' => 'Combo vencido', 'ends_at' => now()->subDay()]);
    Combo::factory()->create(['name' => 'Combo inactivo', 'is_active' => false]);

    $this->get(route('services.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('services/index')
            ->has('combos', 1)
            ->where('combos.0.id', $available->id)
            ->where('combos.0.name', 'Combo vigente')
            ->where('combos.0.promotional_price', '250.00'));
});

test('the catalogue hides customer scoped and unavailable promotions', function () {
    $this->withoutVite();

    $customer = Customer::factory()->create();

    Promotion::factory()->create([
        'name' => 'Promoción pública',
        'applies_to' => DiscountScope::ALL->value,
    ]);
    Promotion::factory()->create([
        'name' => 'Promoción de cliente',
        'applies_to' => DiscountScope::CUSTOMER->value,
        'customer_id' => $customer->id,
    ]);
    Promotion::factory()->create(['name' => 'Promoción vencida', 'ends_at' => now()->subDay()]);
    Promotion::factory()->create(['name' => 'Promoción agotada', 'max_uses' => 1, 'used_count' => 1]);
    Promotion::factory()->create(['name' => 'Promoción inactiva', 'is_active' => false]);

    $this->get(route('services.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('services/index')
            ->has('promotions', 1)
            ->where('promotions.0.name', 'Promoción pública')
            ->missing('promotions.0.customer_id')
            ->missing('promotions.0.customer'));
});

test('the catalogue exposes only active categories in order', function () {
    $this->withoutVite();

    ServiceCategory::factory()->create(['name' => 'Segunda', 'sort_order' => 2]);
    ServiceCategory::factory()->create(['name' => 'Primera', 'sort_order' => 1]);
    ServiceCategory::factory()->create(['name' => 'Inactiva', 'sort_order' => 0, 'is_active' => false]);

    $this->get(route('services.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('services/index')
            ->has('categories', 2)
            ->where('categories.0.name', 'Primera')
            ->where('categories.1.name', 'Segunda'));
});

test('the welcome page exposes top services with their hero artwork', function () {
    $this->withoutVite();

    $service = catalogPageService([
        'name' => 'Mantenimiento de laptop',
        'slug' => 'Mantenimiento de laptop',
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->has('top_services', 1)
            ->where('top_services.0.id', $service->id)
            ->where(
                'top_services.0.hero_image',
                config('support.hero_services.Mantenimiento de laptop'),
            )
            ->where('currency', config('support.currency')));
});

test('top services include only active services and stop at three', function () {
    $this->withoutVite();

    $first = catalogPageService(['name' => 'Primero']);
    $second = catalogPageService(['name' => 'Segundo']);
    $third = catalogPageService(['name' => 'Tercero']);
    catalogPageService(['name' => 'Cuarto']);
    catalogPageService(['name' => 'Inactivo', 'is_active' => false]);

    $this->get(route('services.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('services/index')
            ->has('top_services', 3)
            ->where('top_services.0.id', $first->id)
            ->where('top_services.1.id', $second->id)
            ->where('top_services.2.id', $third->id));
});
