<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

/** Administrators manage every customer; technicians only see assigned profiles. */
class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage customers') || $user->can('view assigned customers');
    }

    public function view(User $user, Customer $customer): bool
    {
        if ($user->can('manage customers')) {
            return true;
        }

        if ($user->id === $customer->user_id) {
            return true;
        }

        return $user->can('view assigned customers');
    }

    public function create(User $user): bool
    {
        return $user->can('manage customers');
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->can('manage customers');
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->can('manage customers');
    }
}
