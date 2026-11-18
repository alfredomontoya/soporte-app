<?php

namespace App\Http\Controllers\Api;

use App\Actions\Admin\SaveTechnicianAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreTechnicianRequest;
use App\Http\Requests\Admin\UpdateTechnicianRequest;
use App\Http\Resources\TechnicianResource;
use App\Models\Technician;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TechnicianController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Technician::class);

        $search = trim((string) $request->input('search'));
        $status = trim((string) $request->input('status'));

        $technicians = Technician::query()
            ->with(['user', 'specialties.serviceCategory', 'availability'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->whereHas('user', function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('id')
            ->paginate(min(100, max(5, $request->integer('per_page', 15))))
            ->withQueryString();

        return TechnicianResource::collection($technicians)->response();
    }

    public function store(StoreTechnicianRequest $request, SaveTechnicianAction $action): JsonResponse
    {
        $technician = $action->handle($request->validated());

        return (new TechnicianResource($technician))->response()->setStatusCode(201);
    }

    public function update(
        UpdateTechnicianRequest $request,
        Technician $technician,
        SaveTechnicianAction $action,
    ): JsonResponse {
        $this->authorize('update', $technician);

        $technician = $action->handle($request->validated(), $technician);

        return (new TechnicianResource($technician))->response();
    }

    public function destroy(Technician $technician): JsonResponse
    {
        $this->authorize('delete', $technician);

        $technician->update(['is_active' => false]);
        $technician->user?->update(['is_active' => false]);

        return (new TechnicianResource(
            $technician->load(['user', 'specialties.serviceCategory', 'availability']),
        ))->response();
    }
}
