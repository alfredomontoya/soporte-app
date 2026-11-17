<?php

namespace App\Policies;

use App\Models\ServiceRequest;
use App\Models\User;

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

    public function delete(User $user, ServiceRequest $serviceRequest): bool
    {
        return $user->can('manage requests');
    }
}
