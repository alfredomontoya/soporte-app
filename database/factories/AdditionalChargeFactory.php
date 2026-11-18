<?php

namespace Database\Factories;

use App\Models\AdditionalCharge;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdditionalCharge>
 */
class AdditionalChargeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('CHG-###'),
            'name' => fake()->words(2, true),
            'amount' => fake()->randomFloat(2, 5, 100),
            'currency' => 'BOB',
            'is_active' => true,
        ];
    }
}
