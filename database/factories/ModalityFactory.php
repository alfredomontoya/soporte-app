<?php

namespace Database\Factories;

use App\Models\Modality;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Modality>
 */
class ModalityFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->word(),
            'name' => fake()->word(),
            'is_active' => true,
        ];
    }
}
