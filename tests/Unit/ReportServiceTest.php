<?php

namespace Tests\Unit;

use App\Enums\AdminServiceRating;
use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ReviewResolution;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\ServiceReview;
use App\Models\User;
use App\Services\FinancialSummary;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReportServiceTest extends TestCase
{
    use RefreshDatabase;

    private ReportService $reportService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reportService = app(ReportService::class);
    }

    public function test_empty_database_returns_zeroes_without_error(): void
    {
        $report = $this->reportService->summary();

        $this->assertCount(0, $report['services']);
        $this->assertSame([], $report['financialSummaries']);
        $this->assertSame([
            'total' => 0,
            'finished' => 0,
            'pickedUp' => 0,
            'inProgress' => 0,
            'finishedPercent' => 0,
        ], $report['stats']);
        $this->assertSame(0, $report['reviewSummary']['total']);
        $this->assertSame(0.0, $report['reviewSummary']['average']);
        $this->assertSame(0, $report['reviewSummary']['eligible']);
        $this->assertSame([
            ['rating' => 5, 'total' => 0],
            ['rating' => 4, 'total' => 0],
            ['rating' => 3, 'total' => 0],
            ['rating' => 2, 'total' => 0],
            ['rating' => 1, 'total' => 0],
        ], $report['reviewSummary']['distribution']);
        $this->assertSame(['RESOLVED' => 0, 'PARTIAL' => 0, 'UNRESOLVED' => 0], $report['reviewSummary']['resolution']);
        $this->assertSame(['GOOD' => 0, 'FAIR' => 0, 'POOR' => 0], $report['reviewSummary']['adminService']);
        $this->assertSame([], $report['technicianSummary']);
        $this->assertSame([], $report['statusCounts']);
        $this->assertSame(0, $report['income']);
        $this->assertCount(0, $report['payments']);
        $this->assertCount(0, $report['latestPayments']);
    }

    public function test_date_filters_separate_ticket_received_at_and_payment_paid_at(): void
    {
        $admin = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create(['name' => 'Teknisi Andi']);
        $customer = Customer::factory()->create();
        $device = Device::factory()->for($customer)->create();

        // Tiket masuk November, tetapi dibayar Desember
        $novService = Service::factory()->create([
            'service_code' => 'SRV-2026-0001',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $tech->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::DIAMBIL,
            'estimated_cost' => 300000,
            'received_at' => '2026-11-20 10:00:00',
        ]);

        // Tiket masuk Desember, tanpa pembayaran di Desember (dibayar Januari)
        $decService = Service::factory()->create([
            'service_code' => 'SRV-2026-0002',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $tech->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::PROSES,
            'estimated_cost' => 200000,
            'received_at' => '2026-12-05 14:30:00',
        ]);

        Payment::factory()->create([
            'service_id' => $novService->id,
            'amount' => 300000,
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'payment_method' => PaymentMethod::TRANSFER,
            'received_by' => $admin->id,
            'paid_at' => '2026-12-02 09:00:00',
        ]);

        Payment::factory()->create([
            'service_id' => $decService->id,
            'amount' => 100000,
            'payment_type' => PaymentType::DP,
            'payment_method' => PaymentMethod::CASH,
            'received_by' => $admin->id,
            'paid_at' => '2027-01-03 11:00:00',
        ]);

        $decReport = $this->reportService->summary([
            'dateFrom' => '2026-12-01',
            'dateTo' => '2026-12-31',
        ]);

        // Tiket terfilter: hanya tiket yang masuk di Desember
        $this->assertSame(['SRV-2026-0002'], $decReport['services']->pluck('service_code')->all());
        // Pembayaran & pendapatan terfilter: hanya yang paid_at di Desember (meski tiketnya masuk November)
        $this->assertSame(300000, $decReport['income']);
        $this->assertCount(1, $decReport['payments']);
        $this->assertSame('SRV-2026-0001', $decReport['payments']->first()->service->service_code);

        $novReport = $this->reportService->summary([
            'dateFrom' => '2026-11-01',
            'dateTo' => '2026-11-30',
        ]);

        $this->assertSame(['SRV-2026-0001'], $novReport['services']->pluck('service_code')->all());
        $this->assertSame(0, $novReport['income']);
        $this->assertCount(0, $novReport['payments']);
    }

    public function test_net_income_subtracts_refunds_and_uses_actor_label_for_receiver(): void
    {
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Pak Kepala']);
        $admin = User::factory()->adminService()->create(['name' => 'Siti Admin']);
        $customer = Customer::factory()->create();
        $device = Device::factory()->for($customer)->create();

        $service = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::SELESAI,
            'received_at' => '2026-12-10 09:00:00',
        ]);

        ServiceItem::factory()->create([
            'service_id' => $service->id,
            'item_type' => ItemType::SERVICE,
            'approval_status' => ApprovalStatus::APPROVED,
            'qty' => 1,
            'unit_price' => 250000,
            'subtotal' => 250000,
        ]);

        $p1 = Payment::factory()->create([
            'service_id' => $service->id,
            'amount' => 100000,
            'payment_type' => PaymentType::DP,
            'payment_method' => PaymentMethod::CASH,
            'received_by' => $admin->id,
            'paid_at' => '2026-12-10 09:30:00',
        ]);

        $p2 = Payment::factory()->create([
            'service_id' => $service->id,
            'amount' => 150000,
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'payment_method' => PaymentMethod::QRIS,
            'received_by' => $kepala->id,
            'paid_at' => '2026-12-11 10:00:00',
        ]);

        $refund = Payment::factory()->create([
            'service_id' => $service->id,
            'amount' => 40000,
            'payment_type' => PaymentType::REFUND,
            'payment_method' => PaymentMethod::TRANSFER,
            'received_by' => $kepala->id,
            'paid_at' => '2026-12-12 11:00:00',
        ]);

        $report = $this->reportService->summary();

        $this->assertSame(210000, $report['income']);
        $this->assertSame('Siti Admin', $report['paymentReceiverNames'][$p1->id]);
        $this->assertSame('Siti Admin (dilanjutkan Kepala Toko: Pak Kepala)', $report['paymentReceiverNames'][$p2->id]);
        $this->assertSame('Siti Admin (dilanjutkan Kepala Toko: Pak Kepala)', $report['paymentReceiverNames'][$refund->id]);

        // Status pembayaran tiket di financialSummaries konsisten dengan FinancialSummary
        $this->assertSame(FinancialSummary::STATUS_SEBAGIAN, $report['financialSummaries'][$service->id]->paymentStatus);
    }

    public function test_review_summary_technician_summary_including_zero_and_status_counts(): void
    {
        $admin = User::factory()->adminService()->create();
        $techA = User::factory()->teknisi()->create(['name' => 'Andi']);
        $techB = User::factory()->teknisi()->create(['name' => 'Budi']);
        $techZero = User::factory()->teknisi()->create(['name' => 'Citra']);

        $customer = Customer::factory()->create();
        $device = Device::factory()->for($customer)->create();

        // 2 DIAMBIL (1 dengan review 5, 1 tanpa review), 1 SELESAI (review 4), 1 PROSES, 1 DIBATALKAN
        $s1 = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $techA->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::DIAMBIL,
            'received_at' => '2026-12-01 08:00:00',
        ]);
        $s2 = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $techA->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::DIAMBIL,
            'received_at' => '2026-12-02 08:00:00',
        ]);
        $s3 = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $techA->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::PROSES,
            'received_at' => '2026-12-03 08:00:00',
        ]);
        $s4 = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $techB->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::SELESAI,
            'received_at' => '2026-12-04 08:00:00',
        ]);
        $s5 = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $techB->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::DIBATALKAN,
            'received_at' => '2026-12-05 08:00:00',
        ]);

        ServiceReview::factory()->create([
            'service_id' => $s1->id,
            'technician_id' => $techA->id,
            'rating' => 5,
            'resolution' => ReviewResolution::RESOLVED,
            'admin_service' => AdminServiceRating::GOOD,
            'comment' => 'Mantap',
        ]);
        ServiceReview::factory()->create([
            'service_id' => $s4->id,
            'technician_id' => $techB->id,
            'rating' => 4,
            'resolution' => ReviewResolution::PARTIAL,
            'admin_service' => AdminServiceRating::FAIR,
            'comment' => 'Cukup baik',
        ]);

        $report = $this->reportService->summary();

        // Stats
        $this->assertSame(5, $report['stats']['total']);
        $this->assertSame(3, $report['stats']['finished']); // s1, s2, s4
        $this->assertSame(2, $report['stats']['pickedUp']); // s1, s2
        $this->assertSame(1, $report['stats']['inProgress']); // s3 (s5 DIBATALKAN tidak masuk masih proses)
        $this->assertSame(60, $report['stats']['finishedPercent']);

        // Review summary
        $this->assertSame(2, $report['reviewSummary']['total']);
        $this->assertSame(4.5, $report['reviewSummary']['average']);
        $this->assertSame(2, $report['reviewSummary']['eligible']);
        $this->assertSame([
            ['rating' => 5, 'total' => 1],
            ['rating' => 4, 'total' => 1],
            ['rating' => 3, 'total' => 0],
            ['rating' => 2, 'total' => 0],
            ['rating' => 1, 'total' => 0],
        ], $report['reviewSummary']['distribution']);
        $this->assertSame(['RESOLVED' => 1, 'PARTIAL' => 1, 'UNRESOLVED' => 0], $report['reviewSummary']['resolution']);
        $this->assertSame(['GOOD' => 1, 'FAIR' => 1, 'POOR' => 0], $report['reviewSummary']['adminService']);

        // Technician summary mencakup semua teknisi termasuk Citra yang 0
        $byName = collect($report['technicianSummary'])->keyBy('technician_name');
        $this->assertSame(['Andi', 'Budi', 'Citra'], $byName->keys()->all());
        $this->assertSame(['total_service' => 3, 'selesai' => 2, 'masih_proses' => 1, 'percent' => 67], [
            'total_service' => $byName['Andi']['total_service'],
            'selesai' => $byName['Andi']['selesai'],
            'masih_proses' => $byName['Andi']['masih_proses'],
            'percent' => $byName['Andi']['percent'],
        ]);
        $this->assertSame(['total_service' => 2, 'selesai' => 1, 'masih_proses' => 0, 'percent' => 50], [
            'total_service' => $byName['Budi']['total_service'],
            'selesai' => $byName['Budi']['selesai'],
            'masih_proses' => $byName['Budi']['masih_proses'],
            'percent' => $byName['Budi']['percent'],
        ]);
        $this->assertSame(['total_service' => 0, 'selesai' => 0, 'masih_proses' => 0, 'percent' => 0], [
            'total_service' => $byName['Citra']['total_service'],
            'selesai' => $byName['Citra']['selesai'],
            'masih_proses' => $byName['Citra']['masih_proses'],
            'percent' => $byName['Citra']['percent'],
        ]);

        // Status counts
        $statusMap = collect($report['statusCounts'])->pluck('total', 'status')->all();
        $this->assertSame([
            'DIAMBIL' => 2,
            'DIBATALKAN' => 1,
            'PROSES' => 1,
            'SELESAI' => 1,
        ], $statusMap);

        // Filter status & technicianId
        $filtered = $this->reportService->summary([
            'status' => ServiceStatus::DIAMBIL->value,
            'technicianId' => $techA->id,
        ]);
        $this->assertCount(2, $filtered['services']);
        $this->assertSame(1, $filtered['reviewSummary']['total']);
        $this->assertSame(2, $filtered['reviewSummary']['eligible']);
        $filteredByTech = collect($filtered['technicianSummary'])->keyBy('technician_name');
        $this->assertSame(2, $filteredByTech['Andi']['total_service']);
        $this->assertSame(0, $filteredByTech['Budi']['total_service']);
        $this->assertSame(0, $filteredByTech['Citra']['total_service']);
    }

    public function test_date_range_validation_rejects_date_from_after_date_to(): void
    {
        $this->expectException(ValidationException::class);

        $this->reportService->summary([
            'dateFrom' => '2026-12-20',
            'dateTo' => '2026-12-10',
        ]);
    }

    public function test_csv_value_escapes_quotes_commas_and_newlines(): void
    {
        $this->assertSame('"Halo, ""Dunia""'."\n".'Baris 2"', ReportService::csvValue("Halo, \"Dunia\"\nBaris 2"));
        $this->assertSame('""', ReportService::csvValue(null));
        $this->assertSame('"150000"', ReportService::csvValue(150000));
    }
}
