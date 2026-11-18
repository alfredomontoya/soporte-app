<?php

namespace App\Http\Controllers\Api;

use App\Actions\Catalog\SaveServiceAction;
use App\Actions\Catalog\SaveServiceCategoryAction;
use App\Actions\Catalog\SetDiagnosticPriceAction;
use App\Actions\Catalog\SetServicePriceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreDiagnosticPriceRequest;
use App\Http\Requests\Catalog\StoreServiceCategoryRequest;
use App\Http\Requests\Catalog\StoreServicePriceRequest;
use App\Http\Requests\Catalog\StoreServiceRequest;
use App\Http\Requests\Catalog\UpdateServiceCategoryRequest;
use App\Http\Requests\Catalog\UpdateServiceRequest;
use App\Http\Resources\ModalityResource;
use App\Http\Resources\ServiceCategoryResource;
use App\Http\Resources\ServiceResource;
use App\Models\Channel;
use App\Models\DiagnosticPrice;
use App\Models\Modality;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Http\JsonResponse;

class CatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        $categories = ServiceCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return ServiceCategoryResource::collection($categories)->response();
    }

    public function modalities(): JsonResponse
    {
        $modalities = Modality::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        return ModalityResource::collection($modalities)->response();
    }

    public function channels(): JsonResponse
    {
        $channels = Channel::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return response()->json($channels->map(static fn (Channel $channel): array => [
            'id' => $channel->id,
            'code' => $channel->code,
            'name' => $channel->name,
        ])->values());
    }

    public function services(): JsonResponse
    {
        $services = Service::query()
            ->with(['category', 'modalities', 'prices'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return ServiceResource::collection($services)->response();
    }

    public function storeCategory(
        StoreServiceCategoryRequest $request,
        SaveServiceCategoryAction $action,
    ): JsonResponse {
        $category = $action->handle($request->validated());

        return (new ServiceCategoryResource($category))->response()->setStatusCode(201);
    }

    public function updateCategory(
        UpdateServiceCategoryRequest $request,
        ServiceCategory $category,
        SaveServiceCategoryAction $action,
    ): JsonResponse {
        $category = $action->handle($request->validated(), $category);

        return (new ServiceCategoryResource($category))->response();
    }

    public function destroyCategory(ServiceCategory $category): JsonResponse
    {
        $category->update(['is_active' => false]);

        return (new ServiceCategoryResource($category))->response();
    }

    public function storeService(
        StoreServiceRequest $request,
        SaveServiceAction $action,
    ): JsonResponse {
        $service = $action->handle($request->validated());

        return (new ServiceResource($service))->response()->setStatusCode(201);
    }

    public function updateService(
        UpdateServiceRequest $request,
        Service $service,
        SaveServiceAction $action,
    ): JsonResponse {
        $service = $action->handle($request->validated(), $service);

        return (new ServiceResource($service))->response();
    }

    public function destroyService(Service $service): JsonResponse
    {
        $service->delete();

        return response()->json(null, 204);
    }

    public function storeServicePrice(
        StoreServicePriceRequest $request,
        Service $service,
        SetServicePriceAction $action,
    ): JsonResponse {
        $price = $action->handle($service, $request->validated());

        return response()->json([
            'id' => $price->id,
            'service_id' => $price->service_id,
            'price' => $price->price,
            'currency' => $price->currency,
            'valid_from' => $price->valid_from,
            'valid_to' => $price->valid_to,
        ], 201);
    }

    public function storeDiagnosticPrice(
        StoreDiagnosticPriceRequest $request,
        SetDiagnosticPriceAction $action,
    ): JsonResponse {
        $price = $action->handle($request->validated());

        return response()->json([
            'id' => $price->id,
            'price' => $price->price,
            'currency' => $price->currency,
            'valid_from' => $price->valid_from,
            'valid_to' => $price->valid_to,
        ], 201);
    }

    public function diagnosticPrices(): JsonResponse
    {
        $prices = DiagnosticPrice::query()
            ->orderByDesc('valid_from')
            ->limit(20)
            ->get()
            ->map(static fn (DiagnosticPrice $price): array => [
                'id' => $price->id,
                'price' => $price->price,
                'currency' => $price->currency,
                'valid_from' => $price->valid_from,
                'valid_to' => $price->valid_to,
                'is_active' => $price->is_active,
            ]);

        return response()->json($prices);
    }
}
