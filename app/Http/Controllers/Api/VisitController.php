<?php

namespace App\Http\Controllers\Api;

use App\Actions\Scheduling\ChangeVisitStatusAction;
use App\Actions\Scheduling\ScheduleVisitAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Scheduling\ChangeVisitStatusRequest;
use App\Http\Requests\Scheduling\ScheduleVisitRequest;
use App\Http\Resources\ServiceVisitResource;
use App\Http\Resources\TechnicianResource;
use App\Models\ServiceRequest;
use App\Models\ServiceVisit;
use App\Models\Technician;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Agenda endpoints: list, book, reschedule and advance visits. */
class VisitController extends Controller
{
    private const RELATIONS = ['request.customer', 'request.address', 'technician.user'];

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ServiceVisit::class);

        $user = $request->user();
        $ownTechnicianId = $user?->technician?->id;
        $search = trim((string) $request->input('search'));
        $status = trim((string) $request->input('status'));
        $technicianId = $request->input('technician_id');
        $from = $request->input('from');
        $to = $request->input('to');

        $visits = ServiceVisit::query()
            ->with(self::RELATIONS)
            ->when(! $user?->can('manage requests'), function ($query) use ($ownTechnicianId): void {
                $query->where('technician_id', $ownTechnicianId ?? 0);
            })
            ->when(is_numeric($technicianId), fn ($query) => $query->where('technician_id', (int) $technicianId))
            ->when(is_string($from) && $from !== '', fn ($query) => $query->whereDate('scheduled_at', '>=', $from))
            ->when(is_string($to) && $to !== '', fn ($query) => $query->whereDate('scheduled_at', '<=', $to))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $query->whereHas('request', function ($query) use ($search): void {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('scheduled_at')
            ->paginate(50)
            ->withQueryString();

        return ServiceVisitResource::collection($visits)->response();
    }

    /** Active technicians that can be assigned manually from the agenda. */
    public function technicians(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ServiceVisit::class);

        $user = $request->user();
        $ownTechnicianId = $user?->technician?->id;
        $canAssign = $user?->can('manage requests')
            || $user?->can('schedule visits')
            || $user?->can('assign technicians');

        $technicians = Technician::query()
            ->with(['user', 'specialties.serviceCategory', 'availability'])
            ->where('is_active', true)
            ->when(! $canAssign, fn ($query) => $query->whereKey($ownTechnicianId ?? 0))
            ->orderBy('id')
            ->get();

        return TechnicianResource::collection($technicians)->response();
    }

    public function store(
        ScheduleVisitRequest $request,
        ServiceRequest $serviceRequest,
        ScheduleVisitAction $action,
    ): JsonResponse {
        $this->authorize('schedule', $serviceRequest);

        $validated = $request->validated();
        $visit = $action->handle(
            $serviceRequest,
            (int) $validated['technician_id'],
            Carbon::parse((string) $validated['scheduled_at']),
            is_string($validated['address'] ?? null) ? $validated['address'] : null,
            is_string($validated['notes'] ?? null) ? $validated['notes'] : null,
        );

        return (new ServiceVisitResource($visit->load(self::RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        ScheduleVisitRequest $request,
        ServiceVisit $visit,
        ScheduleVisitAction $action,
    ): JsonResponse {
        $this->authorize('update', $visit);

        $serviceRequest = $visit->request;

        if ($serviceRequest === null) {
            abort(404);
        }

        $validated = $request->validated();
        $visit = $action->handle(
            $serviceRequest,
            (int) $validated['technician_id'],
            Carbon::parse((string) $validated['scheduled_at']),
            is_string($validated['address'] ?? null) ? $validated['address'] : null,
            is_string($validated['notes'] ?? null) ? $validated['notes'] : null,
            $visit,
        );

        return (new ServiceVisitResource($visit->load(self::RELATIONS)))->response();
    }

    public function changeStatus(
        ChangeVisitStatusRequest $request,
        ServiceVisit $visit,
        ChangeVisitStatusAction $action,
    ): JsonResponse {
        $this->authorize('update', $visit);

        $validated = $request->validated();
        $userId = $request->user()?->id;
        $note = $validated['note'] ?? null;

        $visit = $action->handle(
            $visit,
            (string) $validated['action'],
            is_numeric($userId) ? (int) $userId : null,
            is_string($note) ? $note : null,
        );

        return (new ServiceVisitResource($visit->load(self::RELATIONS)))->response();
    }
}
