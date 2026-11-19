<?php

namespace App\Http\Controllers;

use App\DiscountScope;
use App\Http\Resources\ComboResource;
use App\Http\Resources\ServiceResource;
use App\Models\Combo;
use App\Models\Promotion;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

/** Public catalogue shown to guests before they open the chatbot. */
class ServiceCatalogController extends Controller
{
    private const TOP_SERVICE_LIMIT = 3;

    public function welcome(): Response
    {
        return Inertia::render('welcome', [
            'top_services' => $this->topServices(),
            'currency' => config('support.currency'),
        ]);
    }

    public function index(): Response
    {
        $now = Date::now();

        $categories = ServiceCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(static fn (ServiceCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
            ])
            ->all();

        $services = Service::query()
            ->with(['category:id,name', 'modalities:id,code,name', 'prices'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $combos = Combo::query()
            ->with(['items.service:id,name', 'modalities:id,code,name'])
            ->availableAt($now)
            ->orderBy('name')
            ->get();

        $promotions = Promotion::query()
            ->with(['category:id,name', 'services:id,name'])
            ->availableAt($now)
            ->whereNull('customer_id')
            ->where(static function (Builder $query): void {
                $query->whereNull('applies_to')
                    ->orWhere('applies_to', '<>', DiscountScope::CUSTOMER->value);
            })
            ->orderByDesc('id')
            ->get()
            ->map(static fn (Promotion $promotion): array => [
                'id' => $promotion->id,
                'name' => $promotion->name,
                'description' => $promotion->description,
                'discount_type' => $promotion->discount_type->value,
                'discount_value' => $promotion->discount_value,
                'applies_to' => $promotion->applies_to?->value,
                'category' => $promotion->category?->name,
                'services' => $promotion->services
                    ->map(static fn (Service $service): array => [
                        'id' => $service->id,
                        'name' => $service->name,
                    ])
                    ->values()
                    ->all(),
            ])
            ->all();

        return Inertia::render('services/index', [
            'categories' => $categories,
            'services' => ServiceResource::collection($services)->resolve(),
            'combos' => ComboResource::collection($combos)->resolve(),
            'promotions' => $promotions,
            'top_services' => $this->topServices(),
            'currency' => config('support.currency'),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function topServices(): array
    {
        $services = Service::query()
            ->with(['category:id,name', 'modalities:id,code,name', 'prices'])
            ->where('is_active', true)
            ->orderBy('id')
            ->limit(self::TOP_SERVICE_LIMIT)
            ->get();

        return array_map(
            static function (array $service): array {
                $service['hero_image'] = $service['image_path']
                    ?: config('support.hero_services.'.$service['slug']);

                return $service;
            },
            ServiceResource::collection($services)->resolve(),
        );
    }
}
