<?php

namespace App\Policies;

use App\Models\Quotation;
use App\Models\User;

/** Protects pricing snapshots and the approval workflow. */
class QuotationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('approve quotations')
            || $user->can('request quotations')
            || $user->can('respond quotations');
    }

    public function view(User $user, Quotation $quotation): bool
    {
        if ($user->can('approve quotations')) {
            return true;
        }

        return ($user->can('respond quotations') || $user->can('request quotations'))
            && $quotation->customer()
                ->where('user_id', $user->id)
                ->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('approve quotations') || $user->can('request quotations');
    }

    public function update(User $user, Quotation $quotation): bool
    {
        return $user->can('approve quotations');
    }

    public function approve(User $user, Quotation $quotation): bool
    {
        return $user->can('approve quotations')
            && $quotation->status !== 'accepted';
    }

    public function delete(User $user, Quotation $quotation): bool
    {
        return $user->can('approve quotations');
    }
}
