<?php

namespace Tests\Unit;

use App\Enums\ApprovalStatus;
use App\Enums\DiagnosisSubmission;
use App\Enums\ItemType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Diagnosis;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use App\Services\FinancialSummary;
use App\Services\InvoiceService;
use App\Support\QrCodeSvg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_data_separates_approved_service_fees_and_components_without_component_prices(): void
    {
        $admin = User::factory()->adminService()->create(['name' => 'Admin Pemilik']);
        $tech = User::factory()->teknisi()->create(['name' => 'Teknisi Satu']);
        $customer = Customer::factory()->create(['name' => 'Rina Kartika']);
        $device = Device::factory()->for($customer)->create([
            'device_type' => 'Laptop',
            'brand' => 'Lenovo',
            'model' => 'ThinkPad T14',
        ]);

        $service = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $tech->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::PROSES,
            'estimated_cost' => 0,
        ]);

        $diagnosis = Diagnosis::factory()->create([
            'service_id' => $service->id,
            'technician_id' => $tech->id,
            'diagnosis' => 'SSD rusak dan kipas kotor',
            'submission_status' => DiagnosisSubmission::REVIEWED,
        ]);

        ServiceItem::factory()->create([
            'service_id' => $service->id,
            'diagnosis_id' => $diagnosis->id,
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Jasa Ganti SSD & Install OS',
            'qty' => 1,
            'unit_price' => 150000,
            'subtotal' => 150000,
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);
        ServiceItem::factory()->create([
            'service_id' => $service->id,
            'diagnosis_id' => $diagnosis->id,
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Pembersihan & Thermal Paste',
            'qty' => 2,
            'unit_price' => 50000,
            'subtotal' => 100000,
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);
        // Item PENDING dan REJECTED tidak boleh ikut masuk nota.
        ServiceItem::factory()->create([
            'service_id' => $service->id,
            'diagnosis_id' => $diagnosis->id,
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Jasa Belum Disetujui',
            'qty' => 1,
            'unit_price' => 999000,
            'subtotal' => 999000,
            'approval_status' => ApprovalStatus::PENDING,
        ]);
        ServiceItem::factory()->create([
            'service_id' => $service->id,
            'diagnosis_id' => $diagnosis->id,
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Jasa Ditolak',
            'qty' => 1,
            'unit_price' => 888000,
            'subtotal' => 888000,
            'approval_status' => ApprovalStatus::REJECTED,
        ]);

        ServiceItem::factory()->component()->create([
            'service_id' => $service->id,
            'diagnosis_id' => $diagnosis->id,
            'item_name' => 'SSD NVMe 512GB',
            'qty' => 1,
            'description' => 'Beli di kasir toko',
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);
        ServiceItem::factory()->component()->create([
            'service_id' => $service->id,
            'diagnosis_id' => $diagnosis->id,
            'item_name' => 'Komponen Masih Pending',
            'qty' => 2,
            'approval_status' => ApprovalStatus::PENDING,
        ]);

        $data = app(InvoiceService::class)->invoiceData($service);

        $this->assertCount(1, $data['diagnoses']);
        $this->assertSame('SSD rusak dan kipas kotor', $data['diagnoses']->first()->diagnosis);

        $this->assertCount(2, $data['serviceFees']);
        $this->assertSame(
            ['Jasa Ganti SSD & Install OS', 'Pembersihan & Thermal Paste'],
            array_column($data['serviceFees'], 'item_name'),
        );
        $this->assertSame(250000, array_sum(array_column($data['serviceFees'], 'subtotal')));

        $this->assertCount(1, $data['components']);
        $component = $data['components'][0];
        $this->assertSame('SSD NVMe 512GB', $component['item_name']);
        $this->assertSame(1, $component['qty']);
        $this->assertSame('Beli di kasir toko', $component['description']);
        $this->assertArrayNotHasKey('unit_price', $component);
        $this->assertArrayNotHasKey('subtotal', $component);

        $expectedSummary = FinancialSummary::forService($service->fresh());
        $this->assertSame($expectedSummary->serviceCost, $data['financialSummary']->serviceCost);
        $this->assertSame(250000, $data['financialSummary']->serviceCost);
        $this->assertSame(0, $data['financialSummary']->paid);
        $this->assertSame(250000, $data['financialSummary']->remaining);
        $this->assertSame(FinancialSummary::STATUS_BELUM_BAYAR, $data['financialSummary']->paymentStatus);
    }

    public function test_invoice_data_applies_refund_as_negative_payment_and_formats_receiver_with_actor_label(): void
    {
        $admin = User::factory()->adminService()->create(['name' => 'Siti Rahma']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Budi Santoso']);
        $service = Service::factory()->create([
            'created_by' => $admin->id,
            'status' => ServiceStatus::PROSES,
            'estimated_cost' => 0,
        ]);

        ServiceItem::factory()->create([
            'service_id' => $service->id,
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 300000,
            'subtotal' => 300000,
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);

        Payment::factory()->create([
            'service_id' => $service->id,
            'payment_type' => PaymentType::DP,
            'payment_method' => PaymentMethod::CASH,
            'amount' => 100000,
            'received_by' => $admin->id,
            'paid_at' => now()->subHours(3),
        ]);
        Payment::factory()->create([
            'service_id' => $service->id,
            'payment_type' => PaymentType::PAYMENT,
            'payment_method' => PaymentMethod::TRANSFER,
            'amount' => 150000,
            'received_by' => $kepala->id,
            'paid_at' => now()->subHours(2),
        ]);
        Payment::factory()->create([
            'service_id' => $service->id,
            'payment_type' => PaymentType::REFUND,
            'payment_method' => PaymentMethod::CASH,
            'amount' => 50000,
            'received_by' => $kepala->id,
            'paid_at' => now()->subHour(),
            'note' => 'Koreksi kelebihan bayar',
        ]);

        $data = app(InvoiceService::class)->invoiceData($service);

        $this->assertCount(3, $data['payments']);
        $this->assertSame('Siti Rahma', $data['payments'][0]['receiver_name']);
        $this->assertSame(100000, $data['payments'][0]['signed_amount']);
        $this->assertFalse($data['payments'][0]['is_refund']);

        $this->assertSame('Siti Rahma (dilanjutkan Kepala Toko: Budi Santoso)', $data['payments'][1]['receiver_name']);
        $this->assertSame(150000, $data['payments'][1]['signed_amount']);

        $this->assertTrue($data['payments'][2]['is_refund']);
        $this->assertSame('Refund/Koreksi', $data['payments'][2]['payment_type_label']);
        $this->assertSame(-50000, $data['payments'][2]['signed_amount']);

        $this->assertSame(300000, $data['financialSummary']->serviceCost);
        $this->assertSame(200000, $data['financialSummary']->paid);
        $this->assertSame(100000, $data['financialSummary']->remaining);
        $this->assertSame(FinancialSummary::STATUS_SEBAGIAN, $data['financialSummary']->paymentStatus);
    }

    public function test_invoice_data_handles_ticket_without_items_or_payments(): void
    {
        $service = Service::factory()->create([
            'status' => ServiceStatus::MASUK,
            'estimated_cost' => 0,
        ]);

        $data = app(InvoiceService::class)->invoiceData($service);

        $this->assertSame([], $data['serviceFees']);
        $this->assertSame([], $data['components']);
        $this->assertSame([], $data['payments']);
        $this->assertTrue($data['diagnoses']->isEmpty());
        $this->assertSame(0, $data['financialSummary']->serviceCost);
        $this->assertSame(0, $data['financialSummary']->paid);
        $this->assertSame(0, $data['financialSummary']->remaining);
        $this->assertSame(FinancialSummary::STATUS_BELUM_BAYAR, $data['financialSummary']->paymentStatus);
    }

    public function test_receipt_data_computes_dp_total_tracking_url_and_qr_svg(): void
    {
        $admin = User::factory()->adminService()->create();
        $service = Service::factory()->create([
            'service_code' => 'SRV-2026-0042',
            'public_token' => 'AbCdEf1234567890Xy',
            'created_by' => $admin->id,
        ]);

        Payment::factory()->create([
            'service_id' => $service->id,
            'payment_type' => PaymentType::DP,
            'payment_method' => PaymentMethod::CASH,
            'amount' => 75000,
            'received_by' => $admin->id,
        ]);
        Payment::factory()->create([
            'service_id' => $service->id,
            'payment_type' => PaymentType::PAYMENT,
            'payment_method' => PaymentMethod::QRIS,
            'amount' => 50000,
            'received_by' => $admin->id,
        ]);

        $data = app(InvoiceService::class)->receiptData($service);

        $this->assertSame(75000, $data['dpTotal']);
        $this->assertStringContainsString('/tracking/SRV-2026-0042', $data['trackingUrl']);
        $this->assertStringContainsString('token=AbCdEf1234567890Xy', $data['trackingUrl']);
        $this->assertSame(QrCodeSvg::render($data['trackingUrl'], 180), $data['trackingQrSvg']);
    }
}
