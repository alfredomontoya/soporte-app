<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inbox\StoreQuickResponseRequest;
use App\Http\Requests\Inbox\UpdateQuickResponseRequest;
use App\Http\Resources\QuickResponseResource;
use App\Models\QuickResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Reusable agent replies managed from the inbox. */
class QuickResponseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', QuickResponse::class);

        $quickResponses = QuickResponse::query()
            ->when($request->boolean('active_only'), fn ($query) => $query->active())
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();

        return QuickResponseResource::collection($quickResponses)->response();
    }

    public function store(StoreQuickResponseRequest $request): JsonResponse
    {
        $this->authorize('create', QuickResponse::class);

        $quickResponse = QuickResponse::query()->create([
            'title' => (string) $request->validated('title'),
            'body' => (string) $request->validated('body'),
            'sort_order' => (int) ($request->validated('sort_order') ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return (new QuickResponseResource($quickResponse))
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        UpdateQuickResponseRequest $request,
        QuickResponse $quickResponse,
    ): JsonResponse {
        $this->authorize('update', $quickResponse);

        $data = $request->validated();

        if (array_key_exists('title', $data)) {
            $data['title'] = (string) $data['title'];
        }

        if (array_key_exists('body', $data)) {
            $data['body'] = (string) $data['body'];
        }

        if (array_key_exists('sort_order', $data)) {
            $data['sort_order'] = (int) $data['sort_order'];
        }

        if (array_key_exists('is_active', $data)) {
            $data['is_active'] = (bool) $data['is_active'];
        }

        $quickResponse->update($data);

        return (new QuickResponseResource($quickResponse->refresh()))->response();
    }

    public function destroy(QuickResponse $quickResponse): JsonResponse
    {
        $this->authorize('delete', $quickResponse);

        $quickResponse->update(['is_active' => false]);

        return (new QuickResponseResource($quickResponse->refresh()))->response();
    }
}
