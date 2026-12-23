<?php

namespace Tests\Unit;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentType;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\ServiceReview;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use App\Services\DashboardService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardServiceTest extends TestCase
{
    use RefreshDatabase;

    private DashboardService $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'Asia/Makassar']);
        Carbon::setTestNow(Carbon::create(2026, 12, 23, 10, 30, 0, 'Asia/Makassar'));
        $this->service = app(DashboardService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_office_scope_and_counts_separate_admin_from_kepala_toko(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $admin1 = User::factory()->adminService()->create();
        $admin2 = User::factory()->adminService()->create();
        $teknisi = User::factory()->teknisi()->create();

        $dec10 = Carbon::create(2026, 12, 10, 9, 0, 0, 'Asia/Makassar');
        $nov15 = Carbon::create(2026, 11, 15, 9, 0, 0, 'Asia/Makassar');
        $oct05 = Carbon::create(2026, 10, 5, 9, 0, 0, 'Asia/Makassar');

        // Tiket milik admin1 di bulan ini (Desember 2026) — 9 tiket berbagai status
        $this->makeService($admin1, $teknisi, ServiceStatus::MASUK, $dec10);
        $this->makeService($admin1, $teknisi, ServiceStatus::DICEK, $dec10);
        $this->makeService($admin1, $teknisi, ServiceStatus::PROSES, $dec10);
        $this->makeService($admin1, $teknisi, ServiceStatus::MENUNGGU_SPAREPART, $dec10);
        $this->makeService($admin1, $teknisi, ServiceStatus::MENUNGGU_REVIEW_ADMIN, $dec10);
        $this->makeService($admin1, $teknisi, ServiceStatus::MENUNGGU_PERSETUJUAN, $dec10);
        $this->makeService($admin1, $teknisi, ServiceStatus::SELESAI, $dec10, $dec10->copy()->addHours(4));
        $this->makeService($admin1, $teknisi, ServiceStatus::MENUNGGU_DIAMBIL, $dec10, $dec10->copy()->addHours(5));
        $this->makeService($admin1, $teknisi, ServiceStatus::DIAMBIL, $nov15, $dec10->copy()->addHours(6));

        // Tiket milik admin1 bulan lalu (November 2026) dan 2 bulan lalu (Oktober 2026)
        $this->makeService($admin1, $teknisi, ServiceStatus::DIBATALKAN, $nov15);
        $this->makeService($admin1, $teknisi, ServiceStatus::DITOLAK_PELANGGAN, $oct05);

        // Tiket milik admin2 — tidak boleh terhitung untuk admin1, tapi terhitung untuk kepala
        $this->makeService($admin2, $teknisi, ServiceStatus::MASUK, $dec10);
        $this->makeService($admin2, $teknisi, ServiceStatus::MENUNGGU_REVIEW_ADMIN, $dec10);
        $this->makeService($admin2, $teknisi, ServiceStatus::SELESAI, $nov15, $dec10);
        $this->makeService($admin2, $teknisi, ServiceStatus::PROSES, $nov15);

        $adminData = $this->service->forOffice($admin1);

        $this->assertSame('2026-12', $adminData['period']);
        $this->assertSame('MINE', $adminData['queueScope']);
        $this->assertSame(1, $adminData['masuk']);
        $this->assertSame(1, $adminData['menungguReview']);
        $this->assertSame(1, $adminData['menungguPersetujuan']);
        $this->assertSame(3, $adminData['proses']); // DICEK + PROSES + MENUNGGU_SPAREPART
        $this->assertSame(1, $adminData['selesai']);
        $this->assertSame(1, $adminData['menungguDiambil']);
        $this->assertSame(1, $adminData['diambil']);
        $this->assertSame(3, $adminData['adminActionCount']); // REVIEW + SELESAI + MENUNGGU_DIAMBIL
        $this->assertSame(8, $adminData['monthReceived']);
        $this->assertSame(3, $adminData['monthCompleted']);
        $this->assertSame(2, $adminData['previousMonthReceived']);
        $this->assertSame(8, $adminData['myMonthIntake']);
        $this->assertArrayHasKey('myPaymentsToday', $adminData);
        $this->assertArrayNotHasKey('monthlyServiceIncome', $adminData);
        $this->assertArrayNotHasKey('previousMonthlyIncome', $adminData);
        $this->assertNoTargetKeys($adminData);

        $kepalaData = $this->service->forOffice($kepala);

        $this->assertSame('ALL', $kepalaData['queueScope']);
        $this->assertSame(2, $kepalaData['masuk']);
        $this->assertSame(2, $kepalaData['menungguReview']);
        $this->assertSame(1, $kepalaData['menungguPersetujuan']);
        $this->assertSame(4, $kepalaData['proses']);
        $this->assertSame(2, $kepalaData['selesai']);
        $this->assertSame(1, $kepalaData['menungguDiambil']);
        $this->assertSame(1, $kepalaData['diambil']);
        $this->assertSame(5, $kepalaData['adminActionCount']);
        $this->assertSame(10, $kepalaData['monthReceived']);
        $this->assertSame(4, $kepalaData['monthCompleted']);
        $this->assertSame(4, $kepalaData['previousMonthReceived']);
        $this->assertArrayHasKey('monthlyServiceIncome', $kepalaData);
        $this->assertArrayHasKey('previousMonthlyIncome', $kepalaData);
        $this->assertArrayNotHasKey('myMonthIntake', $kepalaData);
        $this->assertArrayNotHasKey('myPaymentsToday', $kepalaData);
        $this->assertNoTargetKeys($kepalaData);
    }

    public function test_kepala_toko_net_income_subtracts_refunds_for_current_and_previous_month(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $admin = User::factory()->adminService()->create();
        $service = $this->makeService($admin, null, ServiceStatus::PROSES, Carbon::now());

        // Bulan ini (Desember 2026): 150.000 + 250.000 - 40.000 = 360.000
        Payment::factory()->create([
            'service_id' => $service->id,
            'amount' => 150000,
            'payment_type' => PaymentType::DP,
            'received_by' => $admin->id,
            'paid_at' => Carbon::create(2026, 12, 1, 0, 0, 0, 'Asia/Makassar'),
        ]);
        Payment::factory()->create([
            'service_id' => $service->id,
            'amount' => 250000,
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'received_by' => $kepala->id,
            'paid_at' => Carbon::create(2026, 12, 31, 23, 59, 59, 'Asia/Makassar'),
        ]);
        Payment::factory()->refund()->create([
            'service_id' => $service->id,
            'amount' => 40000,
            'received_by' => $kepala->id,
            'paid_at' => Carbon::create(2026, 12, 15, 12, 0, 0, 'Asia/Makassar'),
        ]);

        // Bulan lalu (November 2026): 300.000 - 50.000 = 250.000
        Payment::factory()->create([
            'service_id' => $service->id,
            'amount' => 300000,
            'payment_type' => PaymentType::PAYMENT,
            'received_by' => $admin->id,
            'paid_at' => Carbon::create(2026, 11, 30, 23, 59, 0, 'Asia/Makassar'),
        ]);
        Payment::factory()->refund()->create([
            'service_id' => $service->id,
            'amount' => 50000,
            'received_by' => $admin->id,
            'paid_at' => Carbon::create(2026, 11, 1, 0, 5, 0, 'Asia/Makassar'),
        ]);

        // Dua bulan lalu (Oktober 2026) — tidak ikut
        Payment::factory()->create([
            'service_id' => $service->id,
            'amount' => 999000,
            'payment_type' => PaymentType::PAYMENT,
            'received_by' => $admin->id,
            'paid_at' => Carbon::create(2026, 10, 31, 23, 59, 59, 'Asia/Makassar'),
        ]);

        $data = $this->service->forOffice($kepala);

        $this->assertSame(360000, $data['monthlyServiceIncome']);
        $this->assertSame(250000, $data['previousMonthlyIncome']);
    }

    public function test_admin_payments_today_sums_net_amount_and_count_for_own_tickets_only(): void
    {
        $admin1 = User::factory()->adminService()->create();
        $admin2 = User::factory()->adminService()->create();

        $service1 = $this->makeService($admin1, null, ServiceStatus::PROSES, Carbon::now());
        $service2 = $this->makeService($admin2, null, ServiceStatus::PROSES, Carbon::now());

        // Hari ini milik admin1: 100.000 + 200.000 - 25.000 = 275.000 (3 transaksi)
        Payment::factory()->create([
            'service_id' => $service1->id,
            'amount' => 100000,
            'payment_type' => PaymentType::DP,
            'received_by' => $admin1->id,
            'paid_at' => Carbon::create(2026, 12, 23, 0, 5, 0, 'Asia/Makassar'),
        ]);
        Payment::factory()->create([
            'service_id' => $service1->id,
            'amount' => 200000,
            'payment_type' => PaymentType::PAYMENT,
            'received_by' => $admin1->id,
            'paid_at' => Carbon::create(2026, 12, 23, 10, 0, 0, 'Asia/Makassar'),
        ]);
        Payment::factory()->refund()->create([
            'service_id' => $service1->id,
            'amount' => 25000,
            'received_by' => $admin1->id,
            'paid_at' => Carbon::create(2026, 12, 23, 23, 55, 0, 'Asia/Makassar'),
        ]);

        // Kemarin milik admin1 — tidak ikut
        Payment::factory()->create([
            'service_id' => $service1->id,
            'amount' => 500000,
            'payment_type' => PaymentType::PAYMENT,
            'received_by' => $admin1->id,
            'paid_at' => Carbon::create(2026, 12, 22, 23, 59, 59, 'Asia/Makassar'),
        ]);

        // Hari ini milik admin2 — tidak ikut untuk admin1
        Payment::factory()->create([
            'service_id' => $service2->id,
            'amount' => 400000,
            'payment_type' => PaymentType::PAYMENT,
            'received_by' => $admin2->id,
            'paid_at' => Carbon::create(2026, 12, 23, 9, 0, 0, 'Asia/Makassar'),
        ]);

        $data = $this->service->forOffice($admin1);

        $this->assertSame(['total' => 275000, 'count' => 3], $data['myPaymentsToday']);
    }

    public function test_admin_queue_orders_oldest_first_uses_latest_history_and_caps_queue_at_8_and_latest_at_5(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $now = Carbon::now('Asia/Makassar');

        // 10 tiket MENUNGGU_REVIEW_ADMIN dengan riwayat status berbeda-beda
        $reviewServices = [];
        for ($i = 1; $i <= 10; $i++) {
            $svc = $this->makeService(
                $kepala,
                null,
                ServiceStatus::MENUNGGU_REVIEW_ADMIN,
                $now->copy()->subHours(20 - $i),
            );
            $reviewServices[$i] = $svc;

            if ($i === 1) {
                // Dua entri status sama: harus pakai MAX(created_at), bukan entri pertama
                ServiceStatusHistory::factory()->create([
                    'service_id' => $svc->id,
                    'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
                    'changed_by' => $kepala->id,
                    'created_at' => $now->copy()->subDays(10),
                ]);
                ServiceStatusHistory::factory()->create([
                    'service_id' => $svc->id,
                    'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
                    'changed_by' => $kepala->id,
                    'created_at' => $now->copy()->subMinutes(90),
                ]);
            } elseif ($i === 2) {
                // Tanpa riwayat untuk status sekarang → fallback ke updated_at
                $svc->timestamps = false;
                $svc->updated_at = $now->copy()->subDays(4);
                $svc->save();
            } else {
                // $i = 3..10 → menunggu (12 - $i) jam (terlama: i=3 yaitu 9 jam, terbaru: i=10 yaitu 2 jam)
                ServiceStatusHistory::factory()->create([
                    'service_id' => $svc->id,
                    'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
                    'changed_by' => $kepala->id,
                    'created_at' => $now->copy()->subHours(12 - $i),
                ]);
            }
        }

        // 1 tiket SELESAI menunggu 5 hari (paling lama di semua tab!)
        $oldestContact = $this->makeService($kepala, null, ServiceStatus::SELESAI, $now->copy()->subMinutes(10));
        ServiceStatusHistory::factory()->create([
            'service_id' => $oldestContact->id,
            'status' => ServiceStatus::SELESAI,
            'changed_by' => $kepala->id,
            'created_at' => $now->copy()->subDays(5),
        ]);

        // 1 tiket MENUNGGU_DIAMBIL menunggu 3 hari
        $handover = $this->makeService($kepala, null, ServiceStatus::MENUNGGU_DIAMBIL, $now->copy()->subMinutes(5));
        ServiceStatusHistory::factory()->create([
            'service_id' => $handover->id,
            'status' => ServiceStatus::MENUNGGU_DIAMBIL,
            'changed_by' => $kepala->id,
            'created_at' => $now->copy()->subDays(3),
        ]);

        $data = $this->service->forOffice($kepala);

        $this->assertCount(8, $data['adminQueue']['review']);
        $this->assertCount(1, $data['adminQueue']['contact']);
        $this->assertCount(1, $data['adminQueue']['handover']);
        $this->assertCount(8, $data['adminQueue']['all']);

        // Review terlama harus i=2 (fallback updated_at 4 hari lalu = 5760 menit), bukan i=1 (MAX 90 menit lalu)
        $firstReview = $data['adminQueue']['review']->first();
        $this->assertSame($reviewServices[2]->id, $firstReview->id);
        $this->assertSame(5760, $firstReview->waiting_minutes);
        // i=1 menunggu 90 menit, sehingga berada di luar 8 terlama (posisinya ke-10 setelah i=2,3,4,5,6,7,8,9,10)
        $this->assertFalse($data['adminQueue']['review']->contains('id', $reviewServices[1]->id));

        // Tab 'all' urutan teratas: oldestContact (5 hari) -> review[2] (4 hari) -> handover (3 hari)
        $allIds = $data['adminQueue']['all']->pluck('id')->all();
        $this->assertSame($oldestContact->id, $allIds[0]);
        $this->assertSame($reviewServices[2]->id, $allIds[1]);
        $this->assertSame($handover->id, $allIds[2]);
        $this->assertSame(7200, $data['adminQueue']['all'][0]->waiting_minutes);

        // Latest dibatasi 5 dan urut received_at DESC (handover paling baru -5m, lalu oldestContact -10m)
        $this->assertCount(5, $data['latest']);
        $this->assertSame($handover->id, $data['latest'][0]->id);
        $this->assertSame($oldestContact->id, $data['latest'][1]->id);
    }

    public function test_technician_dashboard_counts_service_value_reviews_and_assigned_tickets(): void
    {
        $admin = User::factory()->adminService()->create();
        $tech1 = User::factory()->teknisi()->create();
        $tech2 = User::factory()->teknisi()->create();
        $now = Carbon::now('Asia/Makassar');
        $lastMonth = $now->copy()->subMonth();

        // Tiket aktif tech1
        $sMasuk = $this->makeService($admin, $tech1, ServiceStatus::MASUK, $now->copy()->subHours(5));
        $sDicek = $this->makeService($admin, $tech1, ServiceStatus::DICEK, $now->copy()->subHours(4));
        $this->makeService($admin, $tech1, ServiceStatus::MENUNGGU_REVIEW_ADMIN, $now->copy()->subHours(3));
        $this->makeService($admin, $tech1, ServiceStatus::MENUNGGU_PERSETUJUAN, $now->copy()->subHours(2));
        $sProses = $this->makeService($admin, $tech1, ServiceStatus::PROSES, $now->copy()->subHours(1));
        $sSparepart = $this->makeService($admin, $tech1, ServiceStatus::MENUNGGU_SPAREPART, $now->copy()->subMinutes(30));

        // Tiket non-aktif tech1
        $sDoneThisMonth = $this->makeService(
            $admin,
            $tech1,
            ServiceStatus::SELESAI,
            $now->copy()->subDays(2),
            $now->copy()->subHours(6),
            999000,
        );
        $sDoneNoApproved = $this->makeService(
            $admin,
            $tech1,
            ServiceStatus::DIAMBIL,
            $now->copy()->subDays(3),
            $now->copy()->subHours(8),
            0,
        );
        $sDoneLastMonth = $this->makeService(
            $admin,
            $tech1,
            ServiceStatus::DIAMBIL,
            $lastMonth,
            $lastMonth->copy()->addHours(2),
            0,
        );
        $this->makeService($admin, $tech1, ServiceStatus::MENUNGGU_DIAMBIL, $lastMonth, $lastMonth->copy()->addHours(3));
        $this->makeService($admin, $tech1, ServiceStatus::DIBATALKAN, $now->copy()->subDay());
        $this->makeService($admin, $tech1, ServiceStatus::DITOLAK_PELANGGAN, $now->copy()->subDay());

        // Item untuk sDoneThisMonth: hanya SERVICE APPROVED (200.000) yang dihitung
        ServiceItem::factory()->approved()->create([
            'service_id' => $sDoneThisMonth->id,
            'qty' => 2,
            'unit_price' => 100000,
            'subtotal' => 200000,
        ]);
        ServiceItem::factory()->create([
            'service_id' => $sDoneThisMonth->id,
            'approval_status' => ApprovalStatus::PENDING,
            'qty' => 1,
            'unit_price' => 50000,
            'subtotal' => 50000,
        ]);
        ServiceItem::factory()->create([
            'service_id' => $sDoneThisMonth->id,
            'approval_status' => ApprovalStatus::REJECTED,
            'qty' => 1,
            'unit_price' => 75000,
            'subtotal' => 75000,
        ]);
        ServiceItem::factory()->component()->approved()->create([
            'service_id' => $sDoneThisMonth->id,
            'item_type' => ItemType::COMPONENT,
        ]);

        // Item PENDING pada tiket selesai tanpa estimasi → 0
        ServiceItem::factory()->create([
            'service_id' => $sDoneNoApproved->id,
            'approval_status' => ApprovalStatus::PENDING,
            'qty' => 1,
            'unit_price' => 80000,
            'subtotal' => 80000,
        ]);

        // Item APPROVED pada tiket selesai bulan lalu → tidak masuk bulan ini
        ServiceItem::factory()->approved()->create([
            'service_id' => $sDoneLastMonth->id,
            'qty' => 1,
            'unit_price' => 500000,
            'subtotal' => 500000,
        ]);

        // Item APPROVED pada tiket yang belum selesai → tidak masuk bulan ini
        ServiceItem::factory()->approved()->create([
            'service_id' => $sProses->id,
            'qty' => 1,
            'unit_price' => 300000,
            'subtotal' => 300000,
        ]);

        // Tiket & item milik teknisi lain (tech2) — harus diabaikan
        $otherDone = $this->makeService($admin, $tech2, ServiceStatus::SELESAI, $now, $now, 0);
        ServiceItem::factory()->approved()->create([
            'service_id' => $otherDone->id,
            'qty' => 1,
            'unit_price' => 450000,
            'subtotal' => 450000,
        ]);
        $this->makeService($admin, $tech2, ServiceStatus::MASUK, $now);

        // Ulasan bulan ini (5 dan 4 → avg 4.5), bulan lalu (1 → diabaikan), teknisi lain (2 → diabaikan)
        ServiceReview::factory()->create([
            'service_id' => $sDoneThisMonth->id,
            'technician_id' => $tech1->id,
            'rating' => 5,
            'created_at' => $now->copy()->subHours(2),
        ]);
        ServiceReview::factory()->create([
            'service_id' => $sDoneNoApproved->id,
            'technician_id' => $tech1->id,
            'rating' => 4,
            'created_at' => $now->copy()->subHour(),
        ]);
        ServiceReview::factory()->create([
            'service_id' => $sDoneLastMonth->id,
            'technician_id' => $tech1->id,
            'rating' => 1,
            'created_at' => $lastMonth,
        ]);
        ServiceReview::factory()->create([
            'service_id' => $otherDone->id,
            'technician_id' => $tech2->id,
            'rating' => 2,
            'created_at' => $now,
        ]);

        $data = $this->service->forTechnician($tech1);

        $this->assertSame('2026-12', $data['period']);
        $this->assertSame(6, $data['activeTickets']);
        $this->assertSame(2, $data['needsCheck']);
        $this->assertSame(1, $data['waitingApproval']);
        $this->assertSame(2, $data['inProgress']);
        $this->assertSame(2, $data['monthCompleted']);
        $this->assertSame(200000, $data['monthServiceValue']);
        $this->assertSame(2, $data['monthReviewCount']);
        $this->assertSame(4.5, $data['monthAvgRating']);

        // Tabel ditugaskan: hanya MASUK, DICEK, PROSES, MENUNGGU_SPAREPART milik tech1
        $assignedIds = $data['assignedTickets']->pluck('id')->all();
        $this->assertCount(4, $assignedIds);
        $this->assertEqualsCanonicalizing(
            [$sMasuk->id, $sDicek->id, $sProses->id, $sSparepart->id],
            $assignedIds,
        );
        $this->assertNoTargetKeys($data);
    }

    public function test_technician_assigned_tickets_caps_at_8_and_fallback_service_value_uses_estimated_cost(): void
    {
        $admin = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();
        $now = Carbon::now('Asia/Makassar');

        for ($i = 1; $i <= 10; $i++) {
            $this->makeService($admin, $tech, ServiceStatus::PROSES, $now->copy()->subHours(20 - $i));
        }

        // Tiket selesai bulan ini tanpa item APPROVED → fallback ke estimated_cost (sama seperti serviceFeeSql)
        $this->makeService($admin, $tech, ServiceStatus::SELESAI, $now->copy()->subDay(), $now->copy()->subHour(), 125000);

        $data = $this->service->forTechnician($tech);

        $this->assertCount(8, $data['assignedTickets']);
        $this->assertSame(125000, $data['monthServiceValue']);
    }

    public function test_role_guards_reject_wrong_role(): void
    {
        $teknisi = User::factory()->teknisi()->create();
        $admin = User::factory()->adminService()->create();
        $kepala = User::factory()->kepalaToko()->create();

        $caught = 0;

        foreach ([
            fn () => $this->service->forOffice($teknisi),
            fn () => $this->service->forTechnician($admin),
            fn () => $this->service->forTechnician($kepala),
        ] as $attempt) {
            try {
                $attempt();
            } catch (AuthorizationException) {
                $caught++;
            }
        }

        $this->assertSame(3, $caught);
    }

    private function makeService(
        User $creator,
        ?User $technician,
        ServiceStatus $status,
        Carbon $receivedAt,
        ?Carbon $completedAt = null,
        int $estimatedCost = 0,
    ): Service {
        $customer = Customer::factory()->create();
        $device = Device::factory()->create(['customer_id' => $customer->id]);

        return Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'created_by' => $creator->id,
            'technician_id' => $technician?->id,
            'status' => $status,
            'estimated_cost' => $estimatedCost,
            'received_at' => $receivedAt,
            'completed_at' => $completedAt,
            'updated_at' => $receivedAt,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertNoTargetKeys(array $payload): void
    {
        foreach (array_keys($payload) as $key) {
            $this->assertStringNotContainsStringIgnoringCase('target', (string) $key);
        }
    }
}
