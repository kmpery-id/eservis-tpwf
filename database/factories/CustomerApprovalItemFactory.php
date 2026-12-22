<?php

namespace Database\Factories;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Models\CustomerApproval;
use App\Models\CustomerApprovalItem;
use App\Models\ServiceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerApprovalItem>
 */
class CustomerApprovalItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $qty = 1;
        $unitPrice = 150000;

        return [
            'approval_id' => CustomerApproval::factory(),
            'service_item_id' => ServiceItem::factory(),
            'item_type_snapshot' => ItemType::SERVICE,
            'item_name_snapshot' => 'Jasa perbaikan perangkat',
            'qty_snapshot' => $qty,
            'description_snapshot' => 'Snapshot item jasa saat persetujuan.',
            'unit_price_snapshot' => $unitPrice,
            'subtotal_snapshot' => $qty * $unitPrice,
            'decision' => ApprovalStatus::APPROVED,
        ];
    }

    public function component(): static
    {
        return $this->state(fn () => [
            'service_item_id' => ServiceItem::factory()->component(),
            'item_type_snapshot' => ItemType::COMPONENT,
            'item_name_snapshot' => 'Komponen pengganti',
            'unit_price_snapshot' => null,
            'subtotal_snapshot' => null,
        ]);
    }
}
