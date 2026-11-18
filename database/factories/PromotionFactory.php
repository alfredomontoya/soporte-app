<?php

namespace Database\Factories;

use App\DiscountScope;
use App\DiscountType;
use App\Models\Promotion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Promotion>
 */
class PromotionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'code' => strtoupper(fake()->unique()->bothify('PROMO-####')),
            'description' => fake()->sentence(),
            'discount_type' => DiscountType::PERCENT->value,
            'discount_value' => 10,
            'applies_to' => DiscountScope::ALL->value,
            'min_quantity' => 1,
            'is_cumulative' => false,
            'is_active' => true,
        ];
    }
}
