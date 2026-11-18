<?php

namespace App\Actions\Promotions;

use App\Models\Coupon;
use Illuminate\Support\Facades\DB;

/** Creates or updates a coupon and the services it may discount. */
class SaveCouponAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Coupon $coupon = null): Coupon
    {
        $coupon ??= new Coupon;
        $serviceIds = is_array($data['service_ids'] ?? null) ? array_values($data['service_ids']) : [];
        unset($data['service_ids']);

        if (isset($data['code']) && is_string($data['code'])) {
            $data['code'] = strtoupper(trim($data['code']));
        }

        DB::transaction(static function () use ($coupon, $data, $serviceIds): void {
            $coupon->fill($data)->save();
            $coupon->services()->sync($serviceIds);
        });

        return $coupon->load(['services', 'redemptions']);
    }
}
