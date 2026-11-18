<?php

namespace App\Policies;

use App\Models\Quotation;
use App\Models\User;
use App\QuotationStatus;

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
            && $quotation->status !== QuotationStatus::ACCEPTED->value;
    }

    public function revise(User $user, Quotation $quotation): bool
    {
        return $user->can('approve quotations')
            && ! in_array($quotation->status, [
                QuotationStatus::ACCEPTED->value,
                QuotationStatus::SUPERSEDED->value,
            ], true);
    }

    public function send(User $user, Quotation $quotation): bool
    {
        return $user->can('approve quotations')
            && $quotation->status === QuotationStatus::DRAFT->value;
    }

    public function accept(User $user, Quotation $quotation): bool
    {
        return $this->canRespond($user, $quotation);
    }

    public function reject(User $user, Quotation $quotation): bool
    {
        return $this->canRespond($user, $quotation);
    }

    private function canRespond(User $user, Quotation $quotation): bool
    {
        if ($quotation->status !== QuotationStatus::SENT->value || ! $this->view($user, $quotation)) {
            return false;
        }

        return $user->can('respond quotations') || $user->can('approve quotations');
    }

    public function delete(User $user, Quotation $quotation): bool
    {
        return $user->can('approve quotations');
    }
}
