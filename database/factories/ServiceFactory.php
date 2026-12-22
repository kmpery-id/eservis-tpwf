<?php

namespace Database\Factories;

use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $year = now()->year;
        $seq = str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT);

        return [
            'service_code' => "SRV-{$year}-{$seq}",
            'public_token' => Str::random(18),
            'customer_id' => Customer::factory(),
            'device_id' => fn (array $attributes) => Device::factory()->create([
                'customer_id' => $attributes['customer_id'],
            ])->id,
            'service_type' => Service::TYPE_GENERAL,
            'technician_id' => User::factory()->technician(),
            'complaint' => fake()->randomElement([
                'Laptop mati total setelah terkena lonjakan listrik',
                'Layar berkedip dan bergaris saat dinyalakan',
                'Baterai cepat habis dan tidak mengisi penuh',
                'Keyboard beberapa tombol tidak berfungsi',
                'Perangkat panas berlebih dan mati sendiri',
            ]),
            'condition_received' => fake()->randomElement([
                'Casing utuh, ada lecet pemakaian wajar',
                'Unit diterima dalam keadaan mati, segel pabrik sudah terbuka',
                'Layar mulus, engsel sedikit longgar',
            ]),
            'accessories' => fake()->randomElement([
                'Adaptor charger asli, tas laptop',
                'Unit saja tanpa kelengkapan',
                'Kabel daya dan adaptor',
            ]),
            'status' => ServiceStatus::MASUK,
            'estimated_cost' => fake()->randomElement([0, 150000, 250000, 350000]),
            'estimated_completion' => now()->addDays(3)->toDateString(),
            'wa_notify' => true,
            'received_at' => now(),
            'completed_at' => null,
            'picked_up_at' => null,
            'created_by' => User::factory()->adminService(),
        ];
    }

    public function warrantyClaim(): static
    {
        return $this->state(fn () => [
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'status' => ServiceStatus::CLAIM_GARANSI,
            'technician_id' => null,
        ]);
    }
}
