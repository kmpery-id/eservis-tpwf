<?php

namespace Database\Factories;

use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceStatusHistory>
 */
class ServiceStatusHistoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'status' => ServiceStatus::MASUK,
            'note' => 'Tiket servis dibuat dan masuk antrean.',
            'duration_minutes' => null,
            'changed_by' => User::factory()->adminService(),
        ];
    }
}
