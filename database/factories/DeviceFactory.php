<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Device;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'device_type' => fake()->randomElement(['Laptop', 'PC Desktop', 'Printer', 'Monitor', 'Smartphone']),
            'brand' => fake()->randomElement(['Asus', 'Lenovo', 'HP', 'Acer', 'Dell', 'Epson']),
            'model' => strtoupper(fake()->bothify('??-####')),
            'serial_number' => strtoupper(fake()->bothify('SN##########')),
            'notes' => fake()->optional()->randomElement([
                'Bodi mulus, segel utuh',
                'Ada goresan halus di bagian tutup atas',
                'Baut casing bawah kurang satu',
            ]),
        ];
    }
}
