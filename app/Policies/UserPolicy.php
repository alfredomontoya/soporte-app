<?php

namespace App\Policies;

use App\Models\User;

/** Only administrators can manage accounts; nobody may delete their own account here. */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage users');
    }

    public function view(User $user, User $model): bool
    {
        return $user->can('manage users') || $user->id === $model->id;
    }

    public function create(User $user): bool
    {
        return $user->can('manage users');
    }

    public function update(User $user, User $model): bool
    {
        return $user->can('manage users');
    }

    public function delete(User $user, User $model): bool
    {
        return $user->can('manage users') && $user->id !== $model->id;
    }
}
