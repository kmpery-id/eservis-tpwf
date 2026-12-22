<?php

namespace Database\Factories;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\Role;
use App\Models\Service;
use App\Models\ServiceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceItem>
 */
class ServiceItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $qty = fake()->numberBetween(1, 3);
        $unitPrice = fake()->randomElement([75000, 100000, 150000, 200000, 250000]);

        return [
            'service_id' => Service::factory(),
            'diagnosis_id' => null,
            'item_type' => ItemType::SERVICE,
            'item_name' => fake()->randomElement([
                'Jasa servis motherboard',
                'Jasa instalasi sistem operasi',
                'Jasa pembersihan dan ganti pasta termal',
                'Jasa penggantian layar LCD',
            ]),
            'description' => 'Termasuk pengujian kestabilan setelah pengerjaan.',
            'qty' => $qty,
            'unit_price' => $unitPrice,
            'subtotal' => $qty * $unitPrice,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ];
    }

    public function component(): static
    {
        return $this->state(fn () => [
            'item_type' => ItemType::COMPONENT,
            'item_name' => fake()->randomElement([
                'SSD NVMe 512GB',
                'Baterai Laptop 4-Cell',
                'Keyboard Replacement',
                'Pasta Termal Grade Tinggi',
            ]),
            'unit_price' => null,
            'subtotal' => null,
            'created_by_role' => Role::TEKNISI,
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'approval_status' => ApprovalStatus::APPROVED,
        ]);
    }

    public function locked(): static
    {
        return $this->state(fn () => [
            'is_locked' => true,
        ]);
    }
}
