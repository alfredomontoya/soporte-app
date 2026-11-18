<?php

namespace App\Actions\Scheduling;

use App\Actions\ServiceRequests\ChangeServiceRequestStatusAction;
use App\Exceptions\WorkflowException;
use App\Models\ServiceRequest;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianAvailability;
use App\RequestStatus;
use App\VisitStatus;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Books or moves a field visit, enforcing technician availability,
 * overlapping slots and the daily workload limit.
 */
class ScheduleVisitAction
{
    public function __construct(private ChangeServiceRequestStatusAction $changeRequestStatus) {}

    public function handle(
        ServiceRequest $serviceRequest,
        int $technicianId,
        CarbonInterface $scheduledAt,
        ?string $address = null,
        ?string $notes = null,
        ?ServiceVisit $visit = null,
    ): ServiceVisit {
        if (in_array($serviceRequest->status, [
            RequestStatus::CANCELLED->value,
            RequestStatus::COMPLETED->value,
            RequestStatus::DELIVERED->value,
        ], true)) {
            throw new WorkflowException('La solicitud ya no admite programación de visitas.');
        }

        $technician = Technician::query()
            ->with(['user', 'availability'])
            ->find($technicianId);

        if ($technician === null || ! $technician->is_active) {
            throw new WorkflowException('El técnico seleccionado no está disponible.');
        }

        $slotMinutes = max(15, (int) config('support.scheduling.slot_minutes', 60));
        $start = Carbon::instance($scheduledAt)->seconds(0);
        $end = $start->copy()->addMinutes($slotMinutes);

        $this->assertWithinAvailability($technician, $start);
        $this->assertNoOverlap($technician, $start, $end, $slotMinutes, $visit);
        $this->assertDailyLimit($technician, $start, $visit);

        return DB::transaction(function () use ($serviceRequest, $technician, $start, $address, $notes, $visit): ServiceVisit {
            $attributes = [
                'service_request_id' => $serviceRequest->id,
                'technician_id' => $technician->id,
                'scheduled_at' => $start,
                'status' => VisitStatus::SCHEDULED->value,
                'address' => $address ?? $serviceRequest->address?->address_line1,
                'notes' => $notes,
            ];

            if ($visit instanceof ServiceVisit) {
                $visit->update($attributes);
                $saved = $visit->refresh();
            } else {
                $saved = ServiceVisit::query()->create($attributes);
            }

            if ($serviceRequest->status === RequestStatus::CONFIRMED->value) {
                $serviceRequest = $this->changeRequestStatus->handle(
                    $serviceRequest,
                    'schedule',
                    null,
                    'Visita programada para '.$start->format('d/m/Y H:i').'.',
                );
            }

            return $saved->load(['request.customer', 'technician.user']);
        });
    }

    private function assertWithinAvailability(Technician $technician, Carbon $start): void
    {
        $slots = $technician->availability
            ->where('day_of_week', $start->dayOfWeek);

        if ($slots->isEmpty()) {
            return;
        }

        $time = $start->format('H:i:s');

        $available = $slots->contains(function (TechnicianAvailability $slot) use ($time): bool {
            if (! $slot->is_available) {
                return false;
            }

            return $time >= (string) $slot->start_time && $time < (string) $slot->end_time;
        });

        if (! $available) {
            throw new WorkflowException('El técnico no tiene disponibilidad en ese horario.');
        }
    }

    private function assertNoOverlap(
        Technician $technician,
        Carbon $start,
        Carbon $end,
        int $slotMinutes,
        ?ServiceVisit $ignore,
    ): void {
        $visits = ServiceVisit::query()
            ->where('technician_id', $technician->id)
            ->whereDate('scheduled_at', $start->toDateString())
            ->where('status', '!=', VisitStatus::CANCELLED->value)
            ->when($ignore instanceof ServiceVisit, fn ($query) => $query->whereKeyNot($ignore->id))
            ->get(['id', 'scheduled_at']);

        foreach ($visits as $existing) {
            $existingStart = Carbon::parse((string) $existing->scheduled_at);
            $existingEnd = $existingStart->copy()->addMinutes($slotMinutes);

            if ($existingStart->lt($end) && $start->lt($existingEnd)) {
                throw new WorkflowException('El técnico ya tiene una visita en ese horario.');
            }
        }
    }

    private function assertDailyLimit(Technician $technician, Carbon $start, ?ServiceVisit $ignore): void
    {
        $limit = $technician->max_daily_visits
            ?? (int) config('support.scheduling.max_daily_visits', 0);

        if ($limit <= 0) {
            return;
        }

        $count = ServiceVisit::query()
            ->where('technician_id', $technician->id)
            ->whereDate('scheduled_at', $start->toDateString())
            ->where('status', '!=', VisitStatus::CANCELLED->value)
            ->when($ignore instanceof ServiceVisit, fn ($query) => $query->whereKeyNot($ignore->id))
            ->count();

        if ($count >= $limit) {
            throw new WorkflowException('El técnico alcanzó el máximo de visitas para ese día.');
        }
    }
}
