<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;

/** Every authenticated user may read active branches; only administrators manage them. */
class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Branch $branch): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->can('manage branches');
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->can('manage branches');
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $user->can('manage branches');
    }
}
