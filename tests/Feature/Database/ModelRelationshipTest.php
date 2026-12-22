<?php

namespace Tests\Feature\Database;

use App\Enums\ActivityType;
use App\Enums\AdminServiceRating;
use App\Enums\ApprovalSource;
use App\Enums\ApprovalStatus;
use App\Enums\DiagnosisSubmission;
use App\Enums\ItemType;
use App\Enums\PaymentType;
use App\Enums\ReviewResolution;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\CustomerApproval;
use App\Models\CustomerApprovalItem;
use App\Models\Device;
use App\Models\Diagnosis;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\ServiceActivityPhoto;
use App\Models\ServiceCounter;
use App\Models\ServiceItem;
use App\Models\ServiceReview;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_service_ticket_graph_and_relationships(): void
    {
        $admin = User::factory()->adminService()->create();
        $technician = User::factory()->technician()->create();
        $customer = Customer::factory()->create();
        $device = Device::factory()->create(['customer_id' => $customer->id]);
        $counter = ServiceCounter::factory()->create(['year' => 2026, 'last_number' => 1]);

        $service = Service::factory()->create([
            'service_code' => 'SRV-2026-0001',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $technician->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::PROSES,
        ]);

        $diagnosis = Diagnosis::factory()->reviewed()->create([
            'service_id' => $service->id,
            'technician_id' => $technician->id,
        ]);

        $componentItem = ServiceItem::factory()->component()->create([
            'service_id' => $service->id,
            'diagnosis_id' => $diagnosis->id,
        ]);

        $serviceItem = ServiceItem::factory()->approved()->create([
            'service_id' => $service->id,
            'diagnosis_id' => $diagnosis->id,
            'qty' => 2,
            'unit_price' => 125000,
            'subtotal' => 250000,
        ]);

        $approval = CustomerApproval::factory()->create([
            'service_id' => $service->id,
            'confirmed_by' => $admin->id,
            'total_service_cost_snapshot' => 250000,
        ]);

        $approvalItem = CustomerApprovalItem::factory()->create([
            'approval_id' => $approval->id,
            'service_item_id' => $serviceItem->id,
            'qty_snapshot' => 2,
            'unit_price_snapshot' => 125000,
            'subtotal_snapshot' => 250000,
        ]);

        $payment = Payment::factory()->dp()->create([
            'service_id' => $service->id,
            'received_by' => $admin->id,
            'amount' => 100000,
        ]);

        $statusHistory = ServiceStatusHistory::factory()->create([
            'service_id' => $service->id,
            'status' => ServiceStatus::PROSES,
            'changed_by' => $admin->id,
            'duration_minutes' => 30,
        ]);

        $activity = ServiceActivity::factory()->create([
            'service_id' => $service->id,
            'created_by' => $technician->id,
            'activity_type' => ActivityType::WORK_PROGRESS,
        ]);

        $photo = ServiceActivityPhoto::factory()->create([
            'activity_id' => $activity->id,
        ]);

        $review = ServiceReview::factory()->create([
            'service_id' => $service->id,
            'technician_id' => $technician->id,
        ]);

        $service->refresh();

        $this->assertSame(2026, $counter->year);
        $this->assertSame(ServiceStatus::PROSES, $service->status);
        $this->assertTrue($service->wa_notify);
        $this->assertSame($customer->id, $service->customer->id);
        $this->assertSame($device->id, $service->device->id);
        $this->assertSame($technician->id, $service->technician->id);
        $this->assertSame($admin->id, $service->creator->id);

        $this->assertTrue($customer->devices->contains($device));
        $this->assertTrue($customer->services->contains($service));
        $this->assertSame($customer->id, $device->customer->id);
        $this->assertTrue($device->services->contains($service));

        $this->assertTrue($admin->createdServices->contains($service));
        $this->assertTrue($technician->assignedServices->contains($service));
        $this->assertTrue($technician->diagnoses->contains($diagnosis));
        $this->assertTrue($admin->confirmedApprovals->contains($approval));
        $this->assertTrue($admin->receivedPayments->contains($payment));
        $this->assertTrue($admin->statusChanges->contains($statusHistory));
        $this->assertTrue($technician->activities->contains($activity));
        $this->assertTrue($technician->reviews->contains($review));

        $this->assertCount(1, $service->diagnoses);
        $this->assertSame(DiagnosisSubmission::REVIEWED, $service->diagnoses->first()->submission_status);
        $this->assertCount(2, $diagnosis->items);

        $this->assertCount(2, $service->items);
        $this->assertSame(ItemType::COMPONENT, $componentItem->item_type);
        $this->assertNull($componentItem->unit_price);
        $this->assertNull($componentItem->subtotal);
        $this->assertSame(Role::TEKNISI, $componentItem->created_by_role);
        $this->assertSame(ItemType::SERVICE, $serviceItem->item_type);
        $this->assertSame(250000, $serviceItem->subtotal);
        $this->assertSame(ApprovalStatus::APPROVED, $serviceItem->approval_status);
        $this->assertTrue($serviceItem->approvalItems->contains($approvalItem));

        $this->assertCount(1, $service->approvals);
        $this->assertSame(ApprovalSource::ADMIN, $approval->confirmation_source);
        $this->assertIsArray($approval->proposal_snapshot_json);
        $this->assertSame($admin->id, $approval->confirmer->id);
        $this->assertTrue($approval->items->contains($approvalItem));
        $this->assertSame($approval->id, $approvalItem->approval->id);
        $this->assertSame($serviceItem->id, $approvalItem->serviceItem->id);

        $this->assertCount(1, $service->payments);
        $this->assertSame(PaymentType::DP, $payment->payment_type);
        $this->assertSame($admin->id, $payment->receiver->id);

        $this->assertCount(1, $service->statusHistory);
        $this->assertSame($admin->id, $statusHistory->changer->id);

        $this->assertCount(1, $service->activities);
        $this->assertSame($technician->id, $activity->creator->id);
        $this->assertTrue($activity->photos->contains($photo));
        $this->assertSame($activity->id, $photo->activity->id);

        $this->assertSame($review->id, $service->review->id);
        $this->assertSame(ReviewResolution::RESOLVED, $review->resolution);
        $this->assertSame(AdminServiceRating::GOOD, $review->admin_service);
        $this->assertSame($technician->id, $review->technician->id);
    }
}
