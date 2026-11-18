<?php

namespace App\Actions\ServiceRequests;

use App\Exceptions\WorkflowException;
use App\Models\RequestStatusHistory;
use App\Models\ServiceRequest;
use App\RequestStatus;
use App\VisitStatus;
use Illuminate\Support\Facades\DB;

/**
 * Applies the service request lifecycle and records every transition.
 * Visits keep their own state; cancelling a request closes open visits.
 */
class ChangeServiceRequestStatusAction
{
    /**
     * Allowed source states per action. An empty list is not used: every
     * action declares at least one valid origin.
     *
     * @var array<string, array{from: list<string>, to: string}>
     */
    private const TRANSITIONS = [
        'approve' => [
            'from' => [
                RequestStatus::PENDING_REVIEW->value,
                RequestStatus::QUOTED->value,
                RequestStatus::AWAITING_CUSTOMER->value,
            ],
            'to' => RequestStatus::CONFIRMED->value,
        ],
        'reject' => [
            'from' => [
                RequestStatus::PENDING_REVIEW->value,
                RequestStatus::NEEDS_INFORMATION->value,
                RequestStatus::QUOTED->value,
                RequestStatus::AWAITING_CUSTOMER->value,
            ],
            'to' => RequestStatus::CANCELLED->value,
        ],
        'needs_information' => [
            'from' => [RequestStatus::PENDING_REVIEW->value],
            'to' => RequestStatus::NEEDS_INFORMATION->value,
        ],
        'schedule' => [
            'from' => [RequestStatus::CONFIRMED->value],
            'to' => RequestStatus::SCHEDULED->value,
        ],
        'start' => [
            'from' => [RequestStatus::SCHEDULED->value],
            'to' => RequestStatus::IN_PROGRESS->value,
        ],
        'complete' => [
            'from' => [RequestStatus::IN_PROGRESS->value],
            'to' => RequestStatus::COMPLETED->value,
        ],
        'deliver' => [
            'from' => [RequestStatus::COMPLETED->value],
            'to' => RequestStatus::DELIVERED->value,
        ],
        'cancel' => [
            'from' => [
                RequestStatus::PENDING_REVIEW->value,
                RequestStatus::NEEDS_INFORMATION->value,
                RequestStatus::QUOTED->value,
                RequestStatus::AWAITING_CUSTOMER->value,
                RequestStatus::CONFIRMED->value,
                RequestStatus::SCHEDULED->value,
                RequestStatus::IN_PROGRESS->value,
                RequestStatus::AWAITING_APPROVAL->value,
            ],
            'to' => RequestStatus::CANCELLED->value,
        ],
    ];

    public function handle(
        ServiceRequest $serviceRequest,
        string $action,
        ?int $userId = null,
        ?string $note = null,
    ): ServiceRequest {
        $transition = self::TRANSITIONS[$action] ?? null;

        if ($transition === null) {
            throw new WorkflowException('Acción de solicitud no válida.');
        }

        if (! in_array($serviceRequest->status, $transition['from'], true)) {
            throw new WorkflowException('La solicitud no está en un estado compatible con esta acción.');
        }

        return DB::transaction(function () use ($serviceRequest, $transition, $action, $userId, $note): ServiceRequest {
            $from = $serviceRequest->status;

            $serviceRequest->update(['status' => $transition['to']]);

            RequestStatusHistory::query()->create([
                'service_request_id' => $serviceRequest->id,
                'from_status' => $from,
                'to_status' => $transition['to'],
                'changed_by' => $userId,
                'note' => $note,
            ]);

            if ($action === 'cancel' || $action === 'reject') {
                $serviceRequest->visits()
                    ->whereIn('status', [VisitStatus::SCHEDULED->value, VisitStatus::IN_PROGRESS->value])
                    ->update(['status' => VisitStatus::CANCELLED->value]);
            }

            return $serviceRequest->refresh()->load([
                'customer.user',
                'branch',
                'channel',
                'modality',
                'address',
                'items.service',
                'latestQuotation',
                'visits.technician.user',
                'statusHistory.changer',
            ]);
        });
    }

    /**
     * The actions available from a given request state, useful for the
     * frontend action menu.
     *
     * @return list<string>
     */
    public function allowedActions(string $status): array
    {
        $actions = [];

        foreach (self::TRANSITIONS as $action => $transition) {
            if (in_array($status, $transition['from'], true)) {
                $actions[] = $action;
            }
        }

        return $actions;
    }
}
