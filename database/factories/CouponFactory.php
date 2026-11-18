<?php

namespace Database\Factories;

use App\DiscountType;
use App\Models\Coupon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('CUPON-####')),
            'description' => fake()->sentence(),
            'discount_type' => DiscountType::PERCENT->value,
            'discount_value' => 10,
            'is_cumulative' => false,
            'is_active' => true,
        ];
    }
}
