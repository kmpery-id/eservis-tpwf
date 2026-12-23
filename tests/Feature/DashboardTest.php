<?php

namespace Tests\Feature;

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
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.timezone' => 'Asia/Makassar']);
        Carbon::setTestNow(Carbon::create(2026, 12, 23, 10, 30, 0, 'Asia/Makassar'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_kepala_toko_sees_store_income_shared_queue_latest_and_no_targets(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $admin = User::factory()->adminService()->create();
        $now = Carbon::now('Asia/Makassar');

        $customer = Customer::factory()->create(['name' => 'Rina Pratama']);
        $device = Device::factory()->create([
            'customer_id' => $customer->id,
            'brand' => 'Lenovo',
            'model' => 'ThinkPad T14',
        ]);

        $lateTicket = Service::factory()->create([
            'service_code' => 'SRV-2026-0101',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
            'received_at' => $now->copy()->subDays(4),
        ]);
        ServiceStatusHistory::factory()->create([
            'service_id' => $lateTicket->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
            'changed_by' => $admin->id,
            'created_at' => $now->copy()->subDays(3),
        ]);

        Payment::factory()->create([
            'service_id' => $lateTicket->id,
            'amount' => 450000,
            'payment_type' => PaymentType::PAYMENT,
            'received_by' => $admin->id,
            'paid_at' => $now->copy()->subDay(),
        ]);
        Payment::factory()->refund()->create([
            'service_id' => $lateTicket->id,
            'amount' => 50000,
            'received_by' => $kepala->id,
            'paid_at' => $now,
        ]);
        Payment::factory()->create([
            'service_id' => $lateTicket->id,
            'amount' => 275000,
            'payment_type' => PaymentType::PAYMENT,
            'received_by' => $admin->id,
            'paid_at' => $now->copy()->subMonth(),
        ]);

        $this->actingAsActiveUser($kepala);

        $response = $this->get('/dashboard');

        $response->assertOk()
            ->assertViewIs('dashboard.office')
            ->assertSee('Desember 2026')
            ->assertSee('Pendapatan Bulan Ini')
            ->assertSee('Rp 400.000')
            ->assertSee('Bulan lalu Rp 275.000')
            ->assertSee('Antrean Bersama')
            ->assertSee('Tindak Lanjut Admin')
            ->assertSee('Service Terbaru')
            ->assertSee('SRV-2026-0101')
            ->assertSee('Rina Pratama')
            ->assertSee('3 hari')
            ->assertSee('queue-waiting is-late', false)
            ->assertSee('/services?status=MASUK', false)
            ->assertSee('/services?status=MENUNGGU_REVIEW_ADMIN', false)
            ->assertSee('/services?status=MENUNGGU_PERSETUJUAN', false)
            ->assertSee('/services?status=MENUNGGU_DIAMBIL', false)
            ->assertSee('Buka semua tiket')
            ->assertDontSee('Tiket Saya Bulan Ini')
            ->assertDontSee('dashboard-highlight-progress')
            ->assertDontSee('revenueTarget')
            ->assertDontSee('Halaman ini dikerjakan pada task berikutnya');

        $this->assertStringNotContainsStringIgnoringCase('target', $response->getContent());
    }

    public function test_admin_service_sees_personal_metrics_only_own_tickets_and_supports_queue_query(): void
    {
        $admin1 = User::factory()->adminService()->create();
        $admin2 = User::factory()->adminService()->create();
        $now = Carbon::now('Asia/Makassar');

        $ownCustomer = Customer::factory()->create(['name' => 'Pelanggan Admin Satu']);
        $ownDevice = Device::factory()->create(['customer_id' => $ownCustomer->id]);
        $ownTicket = Service::factory()->create([
            'service_code' => 'SRV-2026-0201',
            'customer_id' => $ownCustomer->id,
            'device_id' => $ownDevice->id,
            'created_by' => $admin1->id,
            'status' => ServiceStatus::SELESAI,
            'received_at' => $now->copy()->subHours(2),
            'completed_at' => $now->copy()->subHour(),
        ]);

        Payment::factory()->create([
            'service_id' => $ownTicket->id,
            'amount' => 175000,
            'payment_type' => PaymentType::DP,
            'received_by' => $admin1->id,
            'paid_at' => $now,
        ]);

        $otherCustomer = Customer::factory()->create(['name' => 'Pelanggan Admin Dua']);
        $otherDevice = Device::factory()->create(['customer_id' => $otherCustomer->id]);
        $otherTicket = Service::factory()->create([
            'service_code' => 'SRV-2026-0299',
            'customer_id' => $otherCustomer->id,
            'device_id' => $otherDevice->id,
            'created_by' => $admin2->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
            'received_at' => $now,
        ]);
        Payment::factory()->create([
            'service_id' => $otherTicket->id,
            'amount' => 900000,
            'payment_type' => PaymentType::PAYMENT,
            'received_by' => $admin2->id,
            'paid_at' => $now,
        ]);

        $this->actingAsActiveUser($admin1);

        $response = $this->get('/dashboard?queue=contact');

        $response->assertOk()
            ->assertViewIs('dashboard.office')
            ->assertSee('Tiket Saya Bulan Ini')
            ->assertSee('Pembayaran diterima hari ini Rp 175.000')
            ->assertSee('(1 transaksi)')
            ->assertSee('Antrean Saya')
            ->assertSee('Tindak Lanjut Saya')
            ->assertSee('SRV-2026-0201')
            ->assertSee('Pelanggan Admin Satu')
            ->assertDontSee('SRV-2026-0299')
            ->assertDontSee('Pelanggan Admin Dua')
            ->assertDontSee('Pendapatan Bulan Ini')
            ->assertDontSee('Rp 900.000');

        $this->assertStringNotContainsStringIgnoringCase('target', $response->getContent());
    }

    public function test_technician_sees_assigned_table_metrics_and_no_office_data(): void
    {
        $admin = User::factory()->adminService()->create();
        $tech1 = User::factory()->teknisi()->create(['name' => 'Andi Teknisi']);
        $tech2 = User::factory()->teknisi()->create();
        $now = Carbon::now('Asia/Makassar');

        $customer1 = Customer::factory()->create(['name' => 'Budi Pelanggan']);
        $device1 = Device::factory()->create([
            'customer_id' => $customer1->id,
            'device_type' => 'Laptop',
            'brand' => 'Asus',
            'model' => 'ROG Zephyrus',
        ]);
        $assigned = Service::factory()->create([
            'service_code' => 'SRV-2026-0301',
            'customer_id' => $customer1->id,
            'device_id' => $device1->id,
            'created_by' => $admin->id,
            'technician_id' => $tech1->id,
            'status' => ServiceStatus::PROSES,
            'received_at' => $now->copy()->subHours(3),
        ]);

        $completed = Service::factory()->create([
            'service_code' => 'SRV-2026-0302',
            'customer_id' => $customer1->id,
            'device_id' => $device1->id,
            'created_by' => $admin->id,
            'technician_id' => $tech1->id,
            'status' => ServiceStatus::SELESAI,
            'received_at' => $now->copy()->subDay(),
            'completed_at' => $now->copy()->subHours(2),
            'estimated_cost' => 0,
        ]);
        ServiceItem::factory()->approved()->create([
            'service_id' => $completed->id,
            'qty' => 1,
            'unit_price' => 250000,
            'subtotal' => 250000,
        ]);
        ServiceReview::factory()->create([
            'service_id' => $completed->id,
            'technician_id' => $tech1->id,
            'rating' => 5,
            'created_at' => $now,
        ]);

        // Tiket teknisi lain — tidak muncul di tabel tugas tech1
        $otherAssigned = Service::factory()->create([
            'service_code' => 'SRV-2026-0399',
            'customer_id' => $customer1->id,
            'device_id' => $device1->id,
            'created_by' => $admin->id,
            'technician_id' => $tech2->id,
            'status' => ServiceStatus::MASUK,
            'received_at' => $now,
        ]);

        $this->actingAsActiveUser($tech1);

        $response = $this->get('/dashboard');

        $response->assertOk()
            ->assertViewIs('dashboard.technician')
            ->assertSee('Workspace Teknisi')
            ->assertSee('Andi Teknisi')
            ->assertSee('Desember 2026')
            ->assertSee('Selesai Bulan Ini')
            ->assertSee('Nilai Jasa Bulan Ini')
            ->assertSee('Rp 250.000')
            ->assertSee('★ 5.0')
            ->assertSee('Tiket Ditugaskan ke Saya')
            ->assertSee('SRV-2026-0301')
            ->assertSee('Budi Pelanggan')
            ->assertSee('Laptop - Asus ROG Zephyrus')
            ->assertSee('Lihat')
            ->assertSee(route('services.show', ['service' => $assigned, 'back' => '/dashboard']), false)
            ->assertDontSee($otherAssigned->service_code)
            ->assertDontSee('Pendapatan Bulan Ini')
            ->assertDontSee('Tiket Baru');

        $this->assertStringNotContainsStringIgnoringCase('target', $response->getContent());
    }

    public function test_empty_dashboard_renders_friendly_messages_for_all_roles(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $this->actingAsActiveUser($kepala);
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Belum ada data.')
            ->assertSee('Belum ada service.');

        $teknisi = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($teknisi);
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Belum ada tiket yang ditugaskan.')
            ->assertSee('Dari tiket yang selesai bulan ini');
    }

    public function test_dashboard_executes_constant_number_of_queries_regardless_of_ticket_volume(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $admin = User::factory()->adminService()->create();
        $teknisi = User::factory()->teknisi()->create();

        $this->seedDashboardBatch($admin, $teknisi, 2);

        $smallKepala = $this->countDashboardQueries($kepala);
        $smallAdmin = $this->countDashboardQueries($admin);
        $smallTech = $this->countDashboardQueries($teknisi);

        $this->seedDashboardBatch($admin, $teknisi, 20);

        $largeKepala = $this->countDashboardQueries($kepala);
        $largeAdmin = $this->countDashboardQueries($admin);
        $largeTech = $this->countDashboardQueries($teknisi);

        $this->assertSame($smallKepala, $largeKepala, 'Query Kepala Toko tidak boleh bertambah mengikuti jumlah tiket.');
        $this->assertSame($smallAdmin, $largeAdmin, 'Query Admin Service tidak boleh bertambah mengikuti jumlah tiket.');
        $this->assertSame($smallTech, $largeTech, 'Query Teknisi tidak boleh bertambah mengikuti jumlah tiket.');
    }

    private function seedDashboardBatch(User $admin, User $teknisi, int $count): void
    {
        $statuses = [
            ServiceStatus::MASUK,
            ServiceStatus::DICEK,
            ServiceStatus::MENUNGGU_REVIEW_ADMIN,
            ServiceStatus::PROSES,
            ServiceStatus::SELESAI,
            ServiceStatus::MENUNGGU_DIAMBIL,
        ];
        $now = Carbon::now('Asia/Makassar');

        for ($i = 0; $i < $count; $i++) {
            $status = $statuses[$i % count($statuses)];
            $customer = Customer::factory()->create();
            $device = Device::factory()->create(['customer_id' => $customer->id]);

            $service = Service::factory()->create([
                'customer_id' => $customer->id,
                'device_id' => $device->id,
                'created_by' => $admin->id,
                'technician_id' => $teknisi->id,
                'status' => $status,
                'received_at' => $now->copy()->subHours($i + 1),
                'completed_at' => $status === ServiceStatus::SELESAI ? $now->copy()->subMinutes($i + 5) : null,
            ]);

            ServiceStatusHistory::factory()->create([
                'service_id' => $service->id,
                'status' => $status,
                'changed_by' => $admin->id,
                'created_at' => $now->copy()->subHours($i + 2),
            ]);

            ServiceItem::factory()->approved()->create([
                'service_id' => $service->id,
                'qty' => 1,
                'unit_price' => 100000,
                'subtotal' => 100000,
            ]);

            Payment::factory()->create([
                'service_id' => $service->id,
                'amount' => 100000,
                'payment_type' => PaymentType::PAYMENT,
                'received_by' => $admin->id,
                'paid_at' => $now,
            ]);

            ServiceReview::factory()->create([
                'service_id' => $service->id,
                'technician_id' => $teknisi->id,
                'rating' => 5,
                'created_at' => $now,
            ]);
        }
    }

    private function countDashboardQueries(User $user): int
    {
        $this->actingAsActiveUser($user);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->get('/dashboard')->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
