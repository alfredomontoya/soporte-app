<?php

namespace Database\Factories;

use App\Models\DiagnosticPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiagnosticPrice>
 */
class DiagnosticPriceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'price' => fake()->randomFloat(2, 20, 200),
            'currency' => 'BOB',
            'valid_from' => now()->subDay(),
            'is_active' => true,
        ];
    }
}
