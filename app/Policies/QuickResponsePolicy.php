<?php

namespace App\Policies;

use App\Models\QuickResponse;
use App\Models\User;

/** Reading templates is open to agents; only administrators manage them. */
class QuickResponsePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('respond conversations')
            || $user->can('respond assigned conversations');
    }

    public function create(User $user): bool
    {
        return $user->can('respond conversations');
    }

    public function update(User $user, QuickResponse $quickResponse): bool
    {
        return $user->can('respond conversations');
    }

    public function delete(User $user, QuickResponse $quickResponse): bool
    {
        return $user->can('respond conversations');
    }
}
