<?php

namespace App\Actions\Scheduling;

use App\Actions\ServiceRequests\ChangeServiceRequestStatusAction;
use App\Exceptions\WorkflowException;
use App\Models\ServiceRequest;
use App\Models\ServiceVisit;
use App\VisitStatus;
use Illuminate\Support\Facades\DB;

/** Advances a scheduled visit through field work and mirrors the request state. */
class ChangeVisitStatusAction
{
    public function __construct(private ChangeServiceRequestStatusAction $changeRequestStatus) {}

    /** @var array<string, array{from: list<string>, to: string}> */
    private const TRANSITIONS = [
        'start' => [
            'from' => [VisitStatus::SCHEDULED->value],
            'to' => VisitStatus::IN_PROGRESS->value,
        ],
        'complete' => [
            'from' => [VisitStatus::IN_PROGRESS->value],
            'to' => VisitStatus::COMPLETED->value,
        ],
        'cancel' => [
            'from' => [VisitStatus::SCHEDULED->value, VisitStatus::IN_PROGRESS->value],
            'to' => VisitStatus::CANCELLED->value,
        ],
    ];

    public function handle(ServiceVisit $visit, string $action, ?int $userId = null, ?string $note = null): ServiceVisit
    {
        $transition = self::TRANSITIONS[$action] ?? null;

        if ($transition === null) {
            throw new WorkflowException('Acción de visita no válida.');
        }

        if (! in_array($visit->status, $transition['from'], true)) {
            throw new WorkflowException('La visita no está en un estado compatible con esta acción.');
        }

        return DB::transaction(function () use ($visit, $transition, $action, $userId, $note): ServiceVisit {
            $visit->update([
                'status' => $transition['to'],
                'finished_at' => $action === 'complete' ? now() : $visit->finished_at,
            ]);

            $visit->refresh();

            $this->syncRequestStatus($visit->service_request_id, $action, $userId, $note);

            return $visit->load(['request.customer', 'technician.user']);
        });
    }

    private function syncRequestStatus(int $requestId, string $action, ?int $userId, ?string $note): void
    {
        $requestAction = match ($action) {
            'start' => 'start',
            'complete' => 'complete',
            default => null,
        };

        if ($requestAction === null) {
            return;
        }

        $request = ServiceRequest::query()->find($requestId);

        if ($request === null) {
            return;
        }

        try {
            $this->changeRequestStatus->handle($request, $requestAction, $userId, $note);
        } catch (WorkflowException) {
            // The request may already be ahead of the visit; the visit state is
            // still valid, so it is not rolled back for this reason.
        }
    }
}
