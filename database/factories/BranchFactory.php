<?php

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('SUC-###')),
            'name' => 'Sucursal '.fake()->city(),
            'address' => fake()->streetAddress(),
            'city' => fake()->city(),
            'phone' => fake()->phoneNumber(),
            'latitude' => fake()->latitude(-18.0, -17.5),
            'longitude' => fake()->longitude(-63.4, -63.0),
            'opening_hours' => 'Lun-Vie 08:00-18:00, Sab 08:00-12:00',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
