<?php

namespace Database\Factories;

use App\Models\Combo;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Combo>
 */
class ComboFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->sentence(3);
        $individual = 300.0;
        $promotional = 250.0;

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'description' => fake()->sentence(),
            'individual_price' => $individual,
            'promotional_price' => $promotional,
            'discount_amount' => $individual - $promotional,
            'is_active' => true,
        ];
    }
}
