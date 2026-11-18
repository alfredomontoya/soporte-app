<?php

namespace App\Policies;

use App\Models\Technician;
use App\Models\User;

/** Administrators manage technicians; each technician can read their own profile. */
class TechnicianPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage technicians');
    }

    public function view(User $user, Technician $technician): bool
    {
        return $user->can('manage technicians') || $user->id === $technician->user_id;
    }

    public function create(User $user): bool
    {
        return $user->can('manage technicians');
    }

    public function update(User $user, Technician $technician): bool
    {
        return $user->can('manage technicians');
    }

    public function delete(User $user, Technician $technician): bool
    {
        return $user->can('manage technicians');
    }
}
