<?php

namespace App\Http\Controllers\Api;

use App\Actions\Promotions\SaveComboAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Promotions\StoreComboRequest;
use App\Http\Requests\Promotions\UpdateComboRequest;
use App\Http\Resources\ComboResource;
use App\Models\Combo;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Date;

class ComboController extends Controller
{
    public function index(): JsonResponse
    {
        $user = auth()->user();
        $query = Combo::query()->with(['items.service', 'modalities']);

        if (! $user?->can('manage combos')) {
            $query->availableAt(Date::now());
        }

        $combos = $query->orderBy('name')->get();

        return ComboResource::collection($combos)->response();
    }

    public function store(StoreComboRequest $request, SaveComboAction $action): JsonResponse
    {
        $combo = $action->handle($request->validated());

        return (new ComboResource($combo))->response()->setStatusCode(201);
    }

    public function update(UpdateComboRequest $request, Combo $combo, SaveComboAction $action): JsonResponse
    {
        $combo = $action->handle($request->validated(), $combo);

        return (new ComboResource($combo))->response();
    }

    public function destroy(Combo $combo): JsonResponse
    {
        $combo->update(['is_active' => false]);

        return (new ComboResource($combo->load(['items.service', 'modalities'])))->response();
    }
}
