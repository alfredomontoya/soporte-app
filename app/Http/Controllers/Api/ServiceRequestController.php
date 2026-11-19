<?php

namespace App\Http\Controllers\Api;

use App\Actions\ServiceRequests\ChangeServiceRequestStatusAction;
use App\Actions\ServiceRequests\CreateServiceRequestAction;
use App\Exceptions\WorkflowException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ServiceRequests\ChangeServiceRequestStatusRequest;
use App\Http\Requests\ServiceRequests\StoreServiceRequestRequest;
use App\Http\Resources\ServiceRequestResource;
use App\Models\Branch;
use App\Models\Channel;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Modality;
use App\Models\ServiceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lists, registers and moves service requests through their lifecycle. */
class ServiceRequestController extends Controller
{
    private const RELATIONS = [
        'customer.user',
        'branch',
        'channel',
        'modality',
        'address',
        'items.service',
        'items.combo',
        'latestQuotation',
        'visits.technician.user',
        'statusHistory.changer',
    ];

    /** The index resource still serializes items and status history, so those stay eager loaded. */
    private const INDEX_RELATIONS = [
        'customer',
        'branch',
        'channel',
        'modality',
        'address',
        'items.service',
        'items.combo',
        'latestQuotation',
        'visits.technician.user',
        'statusHistory.changer',
    ];

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ServiceRequest::class);

        $user = $request->user();
        $search = trim((string) $request->input('search'));
        $status = trim((string) $request->input('status'));

        $requests = ServiceRequest::query()
            ->with(self::INDEX_RELATIONS)
            ->when(! $user?->can('manage requests'), function ($query) use ($user): void {
                if ($user?->technician !== null && $user->can('view assigned requests')) {
                    $query->whereHas('visits', function ($query) use ($user): void {
                        $query->where('technician_id', $user->technician->id);
                    });

                    return;
                }

                $query->whereHas('customer', function ($query) use ($user): void {
                    $query->where('user_id', $user?->id);
                });
            })
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return ServiceRequestResource::collection($requests)->response();
    }

    public function show(ServiceRequest $serviceRequest): JsonResponse
    {
        $this->authorize('view', $serviceRequest);

        return (new ServiceRequestResource($serviceRequest->load(self::RELATIONS)))->response();
    }

    public function store(
        StoreServiceRequestRequest $request,
        CreateServiceRequestAction $action,
    ): JsonResponse {
        $validated = $request->validated();
        $user = $request->user();

        $customer = Customer::query()->findOrFail((int) $validated['customer_id']);

        if (! $user?->can('manage requests') && $customer->user_id !== $user?->id) {
            abort(403, 'Solo puede registrar solicitudes para su propio cliente.');
        }

        $address = null;

        if (isset($validated['customer_address_id'])) {
            $address = CustomerAddress::query()->findOrFail((int) $validated['customer_address_id']);

            if ($address->customer_id !== $customer->id) {
                throw new WorkflowException('La dirección seleccionada no pertenece al cliente.');
            }
        }

        $distance = $validated['distance_km'] ?? null;
        $distance = $user?->can('manage requests') && is_numeric($distance)
            ? (float) $distance
            : null;

        $items = [];

        foreach ($validated['items'] as $item) {
            $items[] = [
                'service_id' => (int) $item['service_id'],
                'quantity' => (int) $item['quantity'],
            ];
        }

        $serviceRequest = $action->handle(
            $customer,
            Channel::query()->findOrFail((int) $validated['channel_id']),
            Modality::query()->findOrFail((int) $validated['modality_id']),
            isset($validated['branch_id']) ? Branch::query()->find((int) $validated['branch_id']) : null,
            $address,
            is_float($distance) ? $distance : null,
            $items,
            is_string($validated['notes'] ?? null) ? $validated['notes'] : null,
            'Solicitud registrada manualmente.',
        );

        return (new ServiceRequestResource($serviceRequest->load(self::RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }

    public function changeStatus(
        ChangeServiceRequestStatusRequest $request,
        ServiceRequest $serviceRequest,
        ChangeServiceRequestStatusAction $action,
    ): JsonResponse {
        $validated = $request->validated();
        $actionName = (string) $validated['action'];

        $this->authorize($this->abilityFor($actionName), $serviceRequest);

        $userId = $request->user()?->id;
        $note = $validated['note'] ?? null;

        $serviceRequest = $action->handle(
            $serviceRequest,
            $actionName,
            is_numeric($userId) ? (int) $userId : null,
            is_string($note) ? $note : null,
        );

        return (new ServiceRequestResource($serviceRequest))->response();
    }

    private function abilityFor(string $action): string
    {
        return match ($action) {
            'reject' => 'reject',
            'schedule' => 'schedule',
            'start', 'complete' => 'update',
            'cancel' => 'cancel',
            default => 'approve',
        };
    }
}
