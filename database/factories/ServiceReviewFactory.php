<?php

namespace Database\Factories;

use App\Enums\AdminServiceRating;
use App\Enums\ReviewResolution;
use App\Models\Service;
use App\Models\ServiceReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceReview>
 */
class ServiceReviewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'rating' => fake()->numberBetween(4, 5),
            'resolution' => ReviewResolution::RESOLVED,
            'admin_service' => AdminServiceRating::GOOD,
            'comment' => fake()->randomElement([
                'Pelayanan cepat, ramah, dan perangkat kembali normal.',
                'Hasil pengerjaan rapi serta informasi progres sangat jelas.',
                'Teknisi teliti dan biaya sesuai estimasi awal.',
            ]),
            'technician_id' => User::factory()->technician(),
        ];
    }
}
