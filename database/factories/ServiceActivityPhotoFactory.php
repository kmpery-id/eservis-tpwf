<?php

namespace Database\Factories;

use App\Models\ServiceActivity;
use App\Models\ServiceActivityPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ServiceActivityPhoto>
 */
class ServiceActivityPhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $uuid = Str::uuid()->toString();

        return [
            'activity_id' => ServiceActivity::factory(),
            'stored_name' => "{$uuid}.jpg",
            'original_name' => 'kondisi-perangkat.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => fake()->numberBetween(50_000, 1_500_000),
            'public_token' => Str::random(24),
        ];
    }
}
