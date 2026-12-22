<?php

namespace Database\Factories;

use App\Enums\ApprovalSource;
use App\Enums\ApprovalStatus;
use App\Models\CustomerApproval;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerApproval>
 */
class CustomerApprovalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'approval_code' => 'APR-'.strtoupper(fake()->bothify('######')),
            'status' => ApprovalStatus::APPROVED,
            'note' => 'Pelanggan menyetujui estimasi biaya dan pengerjaan dilanjutkan.',
            'proposal_snapshot_json' => [
                'components' => [],
                'services' => [
                    [
                        'item_name' => 'Jasa servis umum',
                        'qty' => 1,
                        'unit_price' => 150000,
                        'subtotal' => 150000,
                    ],
                ],
            ],
            'total_service_cost_snapshot' => 150000,
            'confirmed_by' => User::factory()->adminService(),
            'confirmation_source' => ApprovalSource::ADMIN,
            'confirmed_at' => now(),
        ];
    }

    public function fromTracking(): static
    {
        return $this->state(fn () => [
            'confirmation_source' => ApprovalSource::CUSTOMER_TRACKING,
        ]);
    }
}
