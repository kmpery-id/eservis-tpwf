<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use App\Services\FinancialSummary;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ServiceListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTicket(array $attributes = [], ?Customer $customer = null, ?Device $device = null): Service
    {
        $customer ??= Customer::factory()->create();
        $device ??= Device::factory()->for($customer)->create();

        return Service::factory()->create(array_merge([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'estimated_cost' => 0,
            'service_type' => 'Perbaikan',
            'status' => ServiceStatus::MASUK,
        ], $attributes));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/services')->assertRedirect('/login');
    }

    public function test_roles_see_expected_columns_controls_and_technician_sees_all_tickets(): void
    {
        $admin = User::factory()->adminService()->create(['name' => 'Admin Satu']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Kepala Toko']);
        $tech1 = User::factory()->teknisi()->create(['name' => 'Teknisi Satu']);
        $tech2 = User::factory()->teknisi()->create(['name' => 'Teknisi Dua']);

        $unassigned = $this->createTicket([
            'service_code' => 'SRV-2026-0001',
            'technician_id' => null,
            'created_by' => $admin->id,
            'received_at' => now()->subHours(2),
        ]);
        $assignedToOther = $this->createTicket([
            'service_code' => 'SRV-2026-0002',
            'technician_id' => $tech2->id,
            'created_by' => $kepala->id,
            'received_at' => now()->subHour(),
        ]);

        // Admin Service: 7 kolom, tombol Tiket Baru, filter pembayaran, tombol Tiket saya, label Menunggu Komponen.
        $this->actingAsActiveUser($admin);
        $this->get('/services')
            ->assertOk()
            ->assertSee('Operasional Service')
            ->assertSee('Tiket Baru')
            ->assertSee('Pembayaran')
            ->assertSee('Tanggal')
            ->assertSee('Tiket saya')
            ->assertSee('Menunggu Komponen')
            ->assertDontSee('Menunggu Sparepart')
            ->assertSee($unassigned->service_code)
            ->assertSee($assignedToOther->service_code);

        // Kepala Toko: peran kantor tanpa tombol Tiket saya.
        $this->actingAsActiveUser($kepala);
        $this->get('/services')
            ->assertOk()
            ->assertSee('Operasional Service')
            ->assertSee('Tiket Baru')
            ->assertSee('Semua Pembayaran')
            ->assertDontSee('Tiket saya');

        // Teknisi: melihat SEMUA tiket (termasuk milik teknisi lain & belum ditugaskan), 6 kolom, tanpa pembayaran/Tiket Baru.
        $this->actingAsActiveUser($tech1);
        $this->get('/services')
            ->assertOk()
            ->assertSee('Workspace Teknisi')
            ->assertSee('Kode Tiket')
            ->assertSee('Terakhir Diperbarui')
            ->assertSee('Belum ditugaskan')
            ->assertSee($unassigned->service_code)
            ->assertSee($assignedToOther->service_code)
            ->assertDontSee('Tiket Baru')
            ->assertDontSee('Semua Pembayaran')
            ->assertDontSee('Tiket saya');
    }

    public function test_ordering_and_pagination_ten_per_page_with_accurate_total(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $baseTime = Carbon::create(2026, 6, 1, 8, 0, 0, 'Asia/Makassar');
        for ($i = 1; $i <= 13; $i++) {
            $code = sprintf('SRV-2026-%04d', $i);
            $this->createTicket([
                'service_code' => $code,
                'created_by' => $admin->id,
                'received_at' => $baseTime->copy()->addMinutes($i),
            ]);
        }

        // Halaman 1: 13..4 (10 data)
        $page1 = $this->get('/services');
        $page1->assertOk()
            ->assertSee('Menampilkan 1-10 dari 13 data')
            ->assertSeeInOrder(['SRV-2026-0013', 'SRV-2026-0012', 'SRV-2026-0004'])
            ->assertDontSee('SRV-2026-0003');

        // Halaman 2: 3..1 (3 data)
        $page2 = $this->get('/services?page=2');
        $page2->assertOk()
            ->assertSee('Menampilkan 11-13 dari 13 data')
            ->assertSeeInOrder(['SRV-2026-0003', 'SRV-2026-0002', 'SRV-2026-0001'])
            ->assertDontSee('SRV-2026-0004');
    }

    public function test_search_filter_matches_service_code_customer_brand_and_model(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $custA = Customer::factory()->create(['name' => 'Rina Kartika']);
        $devA = Device::factory()->for($custA)->create(['brand' => 'Lenovo', 'model' => 'ThinkPad X1']);
        $this->createTicket(['service_code' => 'SRV-2026-0101', 'created_by' => $admin->id], $custA, $devA);

        $custB = Customer::factory()->create(['name' => 'Darmawan']);
        $devB = Device::factory()->for($custB)->create(['brand' => 'Epson', 'model' => 'L3210']);
        $this->createTicket(['service_code' => 'SRV-2026-0202', 'created_by' => $admin->id], $custB, $devB);

        $this->get('/services?q=0101')->assertOk()->assertSee('SRV-2026-0101')->assertDontSee('SRV-2026-0202');
        $this->get('/services?q=Rina')->assertOk()->assertSee('SRV-2026-0101')->assertDontSee('SRV-2026-0202');
        $this->get('/services?q=Epson')->assertOk()->assertSee('SRV-2026-0202')->assertDontSee('SRV-2026-0101');
        $this->get('/services?q=ThinkPad')->assertOk()->assertSee('SRV-2026-0101')->assertDontSee('SRV-2026-0202');
    }

    public function test_status_filter_single_comma_separated_preset_and_ignores_unknown_values(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $tMasuk = $this->createTicket(['service_code' => 'SRV-2026-0001', 'status' => ServiceStatus::MASUK, 'created_by' => $admin->id]);
        $tReview = $this->createTicket(['service_code' => 'SRV-2026-0002', 'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN, 'created_by' => $admin->id]);
        $tSelesai = $this->createTicket(['service_code' => 'SRV-2026-0003', 'status' => ServiceStatus::SELESAI, 'created_by' => $admin->id]);
        $tSiap = $this->createTicket(['service_code' => 'SRV-2026-0004', 'status' => ServiceStatus::MENUNGGU_DIAMBIL, 'created_by' => $admin->id]);
        $tProses = $this->createTicket(['service_code' => 'SRV-2026-0005', 'status' => ServiceStatus::PROSES, 'created_by' => $admin->id]);

        // Status tunggal
        $this->get('/services?status=PROSES')
            ->assertOk()
            ->assertSee($tProses->service_code)
            ->assertDontSee($tMasuk->service_code);

        // Preset Perlu Tindakan Admin
        $this->get('/services?status=MENUNGGU_REVIEW_ADMIN,SELESAI,MENUNGGU_DIAMBIL')
            ->assertOk()
            ->assertSee($tReview->service_code)
            ->assertSee($tSelesai->service_code)
            ->assertSee($tSiap->service_code)
            ->assertDontSee($tMasuk->service_code)
            ->assertDontSee($tProses->service_code);

        // Campuran valid + tak dikenal -> abaikan nilai tak dikenal
        $this->get('/services?status=MASUK,STATUS_PALSU,PROSES')
            ->assertOk()
            ->assertSee($tMasuk->service_code)
            ->assertSee($tProses->service_code)
            ->assertDontSee($tSelesai->service_code);

        // Hanya nilai tak dikenal -> tidak error dan tidak memfilter habis
        $this->get('/services?status=STATUS_TAK_ADA')
            ->assertOk()
            ->assertSee($tMasuk->service_code)
            ->assertSee($tProses->service_code);
    }

    public function test_technician_date_range_and_owner_me_filters(): void
    {
        $admin1 = User::factory()->adminService()->create();
        $admin2 = User::factory()->adminService()->create();
        $kepala = User::factory()->kepalaToko()->create();
        $tech1 = User::factory()->teknisi()->create(['name' => 'Teknisi Alfa']);
        $tech2 = User::factory()->teknisi()->create(['name' => 'Teknisi Beta']);

        $t1 = $this->createTicket([
            'service_code' => 'SRV-2026-0001',
            'created_by' => $admin1->id,
            'technician_id' => $tech1->id,
            'received_at' => Carbon::create(2026, 5, 10, 10, 0, 0, 'Asia/Makassar'),
        ]);
        $t2 = $this->createTicket([
            'service_code' => 'SRV-2026-0002',
            'created_by' => $admin2->id,
            'technician_id' => $tech2->id,
            'received_at' => Carbon::create(2026, 5, 20, 15, 0, 0, 'Asia/Makassar'),
        ]);

        $this->actingAsActiveUser($admin1);

        // Filter teknisi
        $this->get("/services?technicianId={$tech1->id}")
            ->assertOk()
            ->assertSee($t1->service_code)
            ->assertDontSee($t2->service_code);

        // Filter rentang tanggal
        $this->get('/services?dateFrom=2026-05-15&dateTo=2026-05-25')
            ->assertOk()
            ->assertSee($t2->service_code)
            ->assertDontSee($t1->service_code);

        // owner=me bekerja untuk Admin Service
        $this->get('/services?owner=me')
            ->assertOk()
            ->assertSee($t1->service_code)
            ->assertDontSee($t2->service_code);

        // owner=me diabaikan untuk Kepala Toko
        $this->actingAsActiveUser($kepala);
        $this->get('/services?owner=me')
            ->assertOk()
            ->assertSee($t1->service_code)
            ->assertSee($t2->service_code);

        // owner=me diabaikan untuk Teknisi
        $this->actingAsActiveUser($tech1);
        $this->get('/services?owner=me')
            ->assertOk()
            ->assertSee($t1->service_code)
            ->assertSee($t2->service_code);
    }

    public function test_payment_status_filter_all_four_statuses_including_pagination_and_office_only(): void
    {
        $admin = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();

        // 1) TANPA_BIAYA (Claim Garansi)
        $warranty = $this->createTicket([
            'service_code' => 'SRV-2026-1001',
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'status' => ServiceStatus::CLAIM_GARANSI,
            'estimated_cost' => 0,
            'created_by' => $admin->id,
        ]);

        // 2) BELUM_BAYAR (biaya 0 non-warranty + biaya 200k tanpa bayar)
        $belum1 = $this->createTicket([
            'service_code' => 'SRV-2026-1002',
            'estimated_cost' => 0,
            'created_by' => $admin->id,
        ]);
        $belum2 = $this->createTicket([
            'service_code' => 'SRV-2026-1003',
            'estimated_cost' => 0,
            'created_by' => $admin->id,
        ]);
        ServiceItem::factory()->for($belum2)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 200000,
            'subtotal' => 200000,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::APPROVED,
        ]);

        // 3) SEBAGIAN (approved 300k, bayar 100k)
        $sebagian = $this->createTicket([
            'service_code' => 'SRV-2026-1004',
            'created_by' => $admin->id,
        ]);
        ServiceItem::factory()->for($sebagian)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 300000,
            'subtotal' => 300000,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::APPROVED,
        ]);
        Payment::factory()->for($sebagian)->create([
            'amount' => 100000,
            'payment_type' => PaymentType::DP,
            'received_by' => $admin->id,
        ]);

        // 4) 12 tiket LUNAS (untuk menguji paginasi + total akurat pada filter pembayaran)
        $lunasBase = Carbon::create(2026, 7, 1, 9, 0, 0, 'Asia/Makassar');
        for ($i = 1; $i <= 12; $i++) {
            $ticket = $this->createTicket([
                'service_code' => sprintf('SRV-2026-2%03d', $i),
                'created_by' => $admin->id,
                'received_at' => $lunasBase->copy()->addMinutes($i),
            ]);
            ServiceItem::factory()->for($ticket)->create([
                'item_type' => ItemType::SERVICE,
                'qty' => 1,
                'unit_price' => 150000,
                'subtotal' => 150000,
                'created_by_role' => Role::ADMIN_SERVICE,
                'approval_status' => ApprovalStatus::APPROVED,
            ]);
            Payment::factory()->for($ticket)->create([
                'amount' => 150000,
                'payment_type' => PaymentType::FINAL_PAYMENT,
                'received_by' => $admin->id,
            ]);
        }

        $this->actingAsActiveUser($admin);

        $this->get('/services?paymentStatus='.FinancialSummary::STATUS_TANPA_BIAYA)
            ->assertOk()
            ->assertSee('Menampilkan 1-1 dari 1 data')
            ->assertSee($warranty->service_code)
            ->assertDontSee($belum1->service_code);

        $this->get('/services?paymentStatus='.FinancialSummary::STATUS_BELUM_BAYAR)
            ->assertOk()
            ->assertSee('Menampilkan 1-2 dari 2 data')
            ->assertSee($belum1->service_code)
            ->assertSee($belum2->service_code)
            ->assertDontSee($warranty->service_code)
            ->assertDontSee($sebagian->service_code);

        $this->get('/services?paymentStatus='.FinancialSummary::STATUS_SEBAGIAN)
            ->assertOk()
            ->assertSee('Menampilkan 1-1 dari 1 data')
            ->assertSee($sebagian->service_code)
            ->assertDontSee($belum1->service_code);

        // LUNAS terpaginasi 10/halaman dari total 12
        $lunasPage1 = $this->get('/services?paymentStatus='.FinancialSummary::STATUS_LUNAS);
        $lunasPage1->assertOk()
            ->assertSee('Menampilkan 1-10 dari 12 data')
            ->assertSee('SRV-2026-2012')
            ->assertDontSee('SRV-2026-2002')
            ->assertSee('paymentStatus=LUNAS&amp;page=2', false);

        $this->get('/services?paymentStatus='.FinancialSummary::STATUS_LUNAS.'&page=2')
            ->assertOk()
            ->assertSee('Menampilkan 11-12 dari 12 data')
            ->assertSee('SRV-2026-2002')
            ->assertSee('SRV-2026-2001');

        // Teknisi: paymentStatus diabaikan (semua 16 tiket tetap terlihat)
        $this->actingAsActiveUser($tech);
        $this->get('/services?paymentStatus=TANPA_BIAYA')
            ->assertOk()
            ->assertSee('Menampilkan 1-10 dari 16 data');
    }

    public function test_combined_filters_preserve_query_string_in_pagination_and_row_back_links(): void
    {
        $admin = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($admin);

        $baseTime = Carbon::create(2026, 8, 1, 9, 0, 0, 'Asia/Makassar');
        for ($i = 1; $i <= 11; $i++) {
            $cust = Customer::factory()->create(['name' => 'Pelanggan Kombinasi '.$i]);
            $dev = Device::factory()->for($cust)->create(['brand' => 'Asus', 'model' => 'ZenBook']);
            $this->createTicket([
                'service_code' => sprintf('SRV-2026-3%03d', $i),
                'status' => ServiceStatus::PROSES,
                'technician_id' => $tech->id,
                'created_by' => $admin->id,
                'received_at' => $baseTime->copy()->addMinutes($i),
            ], $cust, $dev);
        }

        $query = "owner=me&q=Asus&status=PROSES&technicianId={$tech->id}";
        $response = $this->get('/services?'.$query);

        $response->assertOk()
            ->assertSee('Menampilkan 1-10 dari 11 data')
            ->assertSee('q=Asus', false)
            ->assertSee('status=PROSES', false)
            ->assertSee('page=2', false)
            ->assertSee('back='.urlencode('/services?'.$query), false);
    }

    public function test_failed_intake_post_from_services_modal_redirects_to_services_new_with_old_input(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $this->from('/services')
            ->post('/services', [
                'customer' => [
                    'phone' => '081234567890',
                    'name' => 'Pelanggan Modal',
                ],
            ])
            ->assertRedirect('/services/new')
            ->assertSessionHasInput('customer.name', 'Pelanggan Modal')
            ->assertSessionHasErrors(['photos', 'device.device_type']);
    }

    public function test_services_list_executes_constant_number_of_queries_regardless_of_row_count(): void
    {
        $admin = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($admin);

        // Buat 2 tiket dulu dan ukur jumlah query.
        for ($i = 1; $i <= 2; $i++) {
            $ticket = $this->createTicket([
                'service_code' => sprintf('SRV-2026-4%03d', $i),
                'technician_id' => $tech->id,
                'created_by' => $admin->id,
            ]);
            ServiceItem::factory()->for($ticket)->create([
                'item_type' => ItemType::SERVICE,
                'qty' => 1,
                'unit_price' => 100000,
                'subtotal' => 100000,
                'created_by_role' => Role::ADMIN_SERVICE,
                'approval_status' => ApprovalStatus::APPROVED,
            ]);
            Payment::factory()->for($ticket)->create([
                'amount' => 50000,
                'payment_type' => PaymentType::DP,
                'received_by' => $admin->id,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/services')->assertOk();
        $queriesWithTwoRows = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Tambah 8 tiket lagi (total 10 = 1 halaman penuh) dan ukur ulang.
        for ($i = 3; $i <= 10; $i++) {
            $ticket = $this->createTicket([
                'service_code' => sprintf('SRV-2026-4%03d', $i),
                'technician_id' => $tech->id,
                'created_by' => $admin->id,
            ]);
            ServiceItem::factory()->for($ticket)->create([
                'item_type' => ItemType::SERVICE,
                'qty' => 1,
                'unit_price' => 100000,
                'subtotal' => 100000,
                'created_by_role' => Role::ADMIN_SERVICE,
                'approval_status' => ApprovalStatus::APPROVED,
            ]);
            Payment::factory()->for($ticket)->create([
                'amount' => 50000,
                'payment_type' => PaymentType::DP,
                'received_by' => $admin->id,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/services')->assertOk();
        $queriesWithTenRows = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($queriesWithTwoRows, $queriesWithTenRows);
        $this->assertLessThanOrEqual(10, $queriesWithTenRows);
    }
}
