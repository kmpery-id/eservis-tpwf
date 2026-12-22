<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = fake()->numerify('8##########');

        return [
            'name' => fake('id_ID')->name(),
            'phone' => '0'.$suffix,
            'normalized_phone' => '62'.$suffix,
            'address' => fake('id_ID')->address(),
        ];
    }
}
