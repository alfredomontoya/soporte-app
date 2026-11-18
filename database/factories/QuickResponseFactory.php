<?php

namespace Database\Factories;

use App\Models\QuickResponse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuickResponse>
 */
class QuickResponseFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'title' => $this->faker->unique()->words(3, true),
            'body' => $this->faker->sentence(12),
            'sort_order' => $this->faker->numberBetween(0, 20),
            'is_active' => true,
        ];
    }
}
