<?php

namespace Database\Factories;

use App\Enums\DiagnosisSubmission;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Diagnosis>
 */
class DiagnosisFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'technician_id' => User::factory()->technician(),
            'diagnosis' => fake()->randomElement([
                'IC power motherboard mengalami korsleting ringan',
                'Kabel fleksibel layar putus pada bagian engsel',
                'SSD utama mengalami bad sector dan gagal booting',
                'Kipas pendingin kotor dan pasta termal sudah kering',
            ]),
            'damage_found' => fake()->randomElement([
                'Komponen kapasitor jalur utama rusak',
                'Panel LCD retak halus di sudut kiri',
                'Konektor baterai longgar',
            ]),
            'recommended_action' => fake()->randomElement([
                'Penggantian komponen dan pembersihan jalur daya',
                'Ganti kabel fleksibel dan uji tampilan 24 jam',
                'Pembersihan sistem pendingin dan ganti thermal paste',
            ]),
            'technician_note' => 'Estimasi pengerjaan 1-2 hari kerja setelah disetujui.',
            'submission_status' => DiagnosisSubmission::DRAFT,
            'submitted_at' => null,
            'reviewed_at' => null,
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn () => [
            'submission_status' => DiagnosisSubmission::SUBMITTED,
            'submitted_at' => now(),
        ]);
    }

    public function reviewed(): static
    {
        return $this->state(fn () => [
            'submission_status' => DiagnosisSubmission::REVIEWED,
            'submitted_at' => now()->subHour(),
            'reviewed_at' => now(),
        ]);
    }
}
