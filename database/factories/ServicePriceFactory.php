<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\ServicePrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServicePrice>
 */
class ServicePriceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'price' => fake()->randomFloat(2, 20, 500),
            'currency' => 'BOB',
            'valid_from' => now()->subDay(),
            'is_active' => true,
        ];
    }
}
