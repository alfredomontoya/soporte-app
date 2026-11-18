<?php

namespace App\Policies;

use App\Models\ServiceVisit;
use App\Models\User;

/** Protects the agenda: administrators see everything, technicians their own work. */
class ServiceVisitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage requests')
            || $user->can('view schedule')
            || $user->can('view assigned requests');
    }

    public function view(User $user, ServiceVisit $visit): bool
    {
        if ($user->can('manage requests')) {
            return true;
        }

        return ($user->can('view schedule') || $user->can('view assigned requests'))
            && $user->technician !== null
            && $visit->technician_id === $user->technician->id;
    }

    public function create(User $user): bool
    {
        return $user->can('manage requests') || $user->can('schedule visits');
    }

    public function update(User $user, ServiceVisit $visit): bool
    {
        if ($user->can('manage requests') || $user->can('schedule visits')) {
            return true;
        }

        return $user->can('update job status')
            && $user->technician !== null
            && $visit->technician_id === $user->technician->id;
    }

    public function delete(User $user, ServiceVisit $visit): bool
    {
        return $user->can('manage requests') || $user->can('schedule visits');
    }
}
