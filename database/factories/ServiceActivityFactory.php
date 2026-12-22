<?php

namespace Database\Factories;

use App\Enums\ActivityType;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceActivity>
 */
class ServiceActivityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'activity_type' => ActivityType::WORK_PROGRESS,
            'note' => fake()->randomElement([
                'Pembersihan motherboard dan pengecekan tegangan jalur utama.',
                'Penggantian komponen selesai, lanjut uji kestabilan sistem.',
                'Dokumentasi kondisi fisik perangkat saat diterima.',
            ]),
            'duration_minutes' => fake()->optional()->numberBetween(15, 180),
            'created_by' => User::factory()->technician(),
        ];
    }

    public function intake(): static
    {
        return $this->state(fn () => [
            'activity_type' => ActivityType::INTAKE,
            'note' => 'Foto kondisi awal perangkat saat diterima.',
            'duration_minutes' => null,
            'created_by' => User::factory()->adminService(),
        ]);
    }

    public function handover(): static
    {
        return $this->state(fn () => [
            'activity_type' => ActivityType::HANDOVER,
            'note' => 'Unit diserahkan kembali kepada pelanggan dalam kondisi baik.',
            'duration_minutes' => null,
            'created_by' => User::factory()->adminService(),
        ]);
    }
}
