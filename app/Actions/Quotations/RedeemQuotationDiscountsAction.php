<?php

namespace App\Actions\Quotations;

use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Promotion;
use App\Models\Quotation;
use Illuminate\Support\Facades\Date;

/**
 * Consumes coupon uses and promotion counters when a quotation is accepted.
 *
 * The discounts are read from the immutable snapshot, never from the request,
 * so a quotation can only redeem what the engine actually applied.
 */
class RedeemQuotationDiscountsAction
{
    public function handle(Quotation $quotation): void
    {
        $snapshot = $quotation->calculation_snapshot;
        $decoded = is_string($snapshot) ? json_decode($snapshot, true) : $snapshot;
        $discounts = is_array($decoded) ? ($decoded['discounts'] ?? null) : null;
        $applied = is_array($discounts) && is_array($discounts['applied'] ?? null)
            ? $discounts['applied']
            : [];

        $redeemed = [];

        if ($quotation->coupon_id !== null) {
            $coupon = Coupon::query()->lockForUpdate()->find($quotation->coupon_id);

            if ($coupon instanceof Coupon) {
                $alreadyRedeemed = CouponRedemption::query()
                    ->where('coupon_id', $coupon->id)
                    ->where('quotation_id', $quotation->id)
                    ->exists();

                if (! $alreadyRedeemed) {
                    CouponRedemption::query()->create([
                        'coupon_id' => $coupon->id,
                        'customer_id' => $quotation->customer_id,
                        'quotation_id' => $quotation->id,
                        'used_at' => Date::now(),
                    ]);

                    $redeemed[] = ['source' => 'coupon', 'id' => $coupon->id];
                }
            }
        }

        foreach ($applied as $entry) {
            if (! is_array($entry) || ($entry['source'] ?? null) !== 'promotion' || ! isset($entry['id'])) {
                continue;
            }

            $promotion = Promotion::query()->lockForUpdate()->find((int) $entry['id']);

            if (! $promotion instanceof Promotion) {
                continue;
            }

            $promotion->increment('used_count');
            $redeemed[] = ['source' => 'promotion', 'id' => $promotion->id];
        }

        if ($redeemed !== []) {
            AuditLog::query()->create([
                'auditable_type' => $quotation->getMorphClass(),
                'auditable_id' => $quotation->id,
                'action' => 'discounts_redeemed',
                'changes' => ['redeemed' => $redeemed],
                'actor_id' => $quotation->approved_by,
            ]);
        }
    }
}
