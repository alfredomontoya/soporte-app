<?php

namespace App\Policies;

use App\Models\ServiceRequest;
use App\Models\User;
use App\RequestStatus;

/** Controls who may see and mutate a service request. */
class ServiceRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage requests')
            || $user->can('view assigned requests')
            || $user->can('view own requests');
    }

    public function view(User $user, ServiceRequest $serviceRequest): bool
    {
        if ($user->can('manage requests')) {
            return true;
        }

        if ($user->can('view assigned requests') && $user->technician !== null) {
            return $serviceRequest->visits()
                ->where('technician_id', $user->technician->id)
                ->exists();
        }

        return $user->can('view own requests')
            && $serviceRequest->customer()
                ->where('user_id', $user->id)
                ->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('request services') || $user->can('manage requests');
    }

    public function update(User $user, ServiceRequest $serviceRequest): bool
    {
        if ($user->can('manage requests')) {
            return true;
        }

        return $user->can('update job status')
            && $user->technician !== null
            && $serviceRequest->visits()
                ->where('technician_id', $user->technician->id)
                ->exists();
    }

    public function approve(User $user, ServiceRequest $serviceRequest): bool
    {
        return $user->can('manage requests');
    }

    public function reject(User $user, ServiceRequest $serviceRequest): bool
    {
        return $user->can('manage requests');
    }

    public function schedule(User $user, ServiceRequest $serviceRequest): bool
    {
        return $user->can('manage requests') || $user->can('schedule visits');
    }

    public function assignTechnician(User $user, ServiceRequest $serviceRequest): bool
    {
        return $user->can('manage requests') || $user->can('assign technicians');
    }

    public function cancel(User $user, ServiceRequest $serviceRequest): bool
    {
        if ($user->can('manage requests')) {
            return true;
        }

        if (! $user->can('view own requests')) {
            return false;
        }

        $isClosed = in_array($serviceRequest->status, [
            RequestStatus::CANCELLED->value,
            RequestStatus::DELIVERED->value,
        ], true);

        return ! $isClosed
            && $serviceRequest->customer()
                ->where('user_id', $user->id)
                ->exists();
    }

    public function delete(User $user, ServiceRequest $serviceRequest): bool
    {
        return $user->can('manage requests');
    }
}
