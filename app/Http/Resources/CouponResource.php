<?php

namespace App\Http\Resources;

use App\Models\Coupon;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CouponResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var Coupon $coupon */
        $coupon = $this->resource;

        return [
            'id' => $coupon->id,
            'code' => $coupon->code,
            'description' => $coupon->description,
            'discount_type' => $coupon->discount_type->value,
            'discount_value' => $coupon->discount_value,
            'max_discount_amount' => $coupon->max_discount_amount,
            'min_amount' => $coupon->min_amount,
            'max_uses' => $coupon->max_uses,
            'uses_per_customer' => $coupon->uses_per_customer,
            'used_count' => $coupon->redemptions->count(),
            'is_cumulative' => $coupon->is_cumulative,
            'starts_at' => $coupon->starts_at,
            'ends_at' => $coupon->ends_at,
            'is_active' => $coupon->is_active,
            'services' => $coupon->services
                ->map(static fn (Service $service): array => [
                    'id' => $service->id,
                    'name' => $service->name,
                ])
                ->values()
                ->all(),
        ];
    }
}
