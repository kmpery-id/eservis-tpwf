<?php

namespace Tests\Feature\Database;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\Role;
use App\Models\CustomerApproval;
use App\Models\CustomerApprovalItem;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\ServiceReview;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseConstraintTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_item_with_price_is_rejected(): void
    {
        $service = Service::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('service_items')->insert([
            'service_id' => $service->id,
            'item_type' => ItemType::COMPONENT->value,
            'item_name' => 'SSD 512GB',
            'qty' => 1,
            'unit_price' => 500000,
            'subtotal' => 500000,
            'created_by_role' => Role::TEKNISI->value,
            'approval_status' => ApprovalStatus::PENDING->value,
            'is_locked' => false,
        ]);
    }

    public function test_service_item_with_mismatched_subtotal_is_rejected(): void
    {
        $service = Service::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('service_items')->insert([
            'service_id' => $service->id,
            'item_type' => ItemType::SERVICE->value,
            'item_name' => 'Jasa Ganti Layar',
            'qty' => 2,
            'unit_price' => 100000,
            'subtotal' => 150000,
            'created_by_role' => Role::ADMIN_SERVICE->value,
            'approval_status' => ApprovalStatus::PENDING->value,
            'is_locked' => false,
        ]);
    }

    public function test_service_item_with_null_price_is_rejected(): void
    {
        $service = Service::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('service_items')->insert([
            'service_id' => $service->id,
            'item_type' => ItemType::SERVICE->value,
            'item_name' => 'Jasa Tanpa Harga',
            'qty' => 1,
            'unit_price' => null,
            'subtotal' => null,
            'created_by_role' => Role::ADMIN_SERVICE->value,
            'approval_status' => ApprovalStatus::PENDING->value,
            'is_locked' => false,
        ]);
    }

    public function test_service_code_must_be_unique(): void
    {
        Service::factory()->create(['service_code' => 'SRV-2026-0001']);

        $this->expectException(QueryException::class);

        Service::factory()->create(['service_code' => 'SRV-2026-0001']);
    }

    public function test_only_one_review_per_service_is_allowed(): void
    {
        $service = Service::factory()->create();
        ServiceReview::factory()->create(['service_id' => $service->id]);

        $this->expectException(QueryException::class);

        ServiceReview::factory()->create(['service_id' => $service->id]);
    }

    public function test_deleting_service_item_referenced_by_approval_item_is_restricted(): void
    {
        $service = Service::factory()->create();
        $item = ServiceItem::factory()->create(['service_id' => $service->id]);
        $approval = CustomerApproval::factory()->create(['service_id' => $service->id]);

        CustomerApprovalItem::factory()->create([
            'approval_id' => $approval->id,
            'service_item_id' => $item->id,
        ]);

        $this->expectException(QueryException::class);

        $item->delete();
    }
}
