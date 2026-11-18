<?php

namespace App\Http\Controllers\Api;

use App\Actions\Promotions\SavePromotionAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Promotions\StorePromotionRequest;
use App\Http\Requests\Promotions\UpdatePromotionRequest;
use App\Http\Resources\PromotionResource;
use App\Models\Promotion;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Date;

class PromotionController extends Controller
{
    public function index(): JsonResponse
    {
        $user = auth()->user();
        $query = Promotion::query()->with(['services', 'modalities', 'category', 'customer']);

        if (! $user?->can('manage promotions')) {
            $query->availableAt(Date::now());
        }

        $promotions = $query->orderByDesc('id')->get();

        return PromotionResource::collection($promotions)->response();
    }

    public function store(StorePromotionRequest $request, SavePromotionAction $action): JsonResponse
    {
        $promotion = $action->handle($request->validated());

        return (new PromotionResource($promotion))->response()->setStatusCode(201);
    }

    public function update(
        UpdatePromotionRequest $request,
        Promotion $promotion,
        SavePromotionAction $action,
    ): JsonResponse {
        $promotion = $action->handle($request->validated(), $promotion);

        return (new PromotionResource($promotion))->response();
    }

    public function destroy(Promotion $promotion): JsonResponse
    {
        $promotion->update(['is_active' => false]);

        return (new PromotionResource($promotion->load(['services', 'modalities', 'category', 'customer'])))->response();
    }
}
