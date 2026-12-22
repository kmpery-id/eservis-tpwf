<?php

namespace Database\Factories;

use App\Models\ServiceCounter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceCounter>
 */
class ServiceCounterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'year' => fake()->unique()->numberBetween(2020, 2099),
            'last_number' => fake()->numberBetween(1, 500),
        ];
    }
}
