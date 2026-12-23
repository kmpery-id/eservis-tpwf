<?php

namespace Tests\Feature;

use App\Enums\AdminServiceRating;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ReviewResolution;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_only_kepala_toko_can_access_report_routes(): void
    {
        // Tamu -> login
        $this->get('/reports')->assertRedirect('/login');
        $this->get('/reports/print')->assertRedirect('/login');
        $this->get('/reports/export/services')->assertRedirect('/login');

        // Admin Service -> dashboard
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);
        $this->get('/reports')->assertRedirect('/dashboard');
        $this->get('/reports/print')->assertRedirect('/dashboard');
        $this->get('/reports/export/services')->assertRedirect('/dashboard');

        // Teknisi -> dashboard
        $teknisi = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($teknisi);
        $this->get('/reports')->assertRedirect('/dashboard');
        $this->get('/reports/print')->assertRedirect('/dashboard');
        $this->get('/reports/export/services')->assertRedirect('/dashboard');

        // Kepala Toko -> 200 OK
        $kepala = User::factory()->kepalaToko()->create();
        $this->actingAsActiveUser($kepala);
        $this->get('/reports')->assertOk();
        $this->get('/reports/print')->assertOk();
        $this->get('/reports/export/services')->assertOk();
    }

    public function test_reports_index_renders_all_sections_without_target_or_performa(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $tech = User::factory()->teknisi()->create(['name' => 'Teknisi Hendra']);
        $techIdle = User::factory()->teknisi()->create(['name' => 'Teknisi Kosong']);
        $customer = Customer::factory()->create(['name' => 'Rina Sari']);
        $device = Device::factory()->for($customer)->create([
            'device_type' => 'Laptop',
            'brand' => 'Lenovo',
            'model' => 'ThinkPad T14',
        ]);

        $service = Service::factory()->create([
            'service_code' => 'SRV-2026-0101',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $tech->id,
            'created_by' => $kepala->id,
            'status' => ServiceStatus::DIAMBIL,
            'estimated_cost' => 250000,
            'received_at' => '2026-12-10 10:00:00',
        ]);

        Payment::factory()->create([
            'service_id' => $service->id,
            'amount' => 250000,
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'payment_method' => PaymentMethod::QRIS,
            'received_by' => $kepala->id,
            'paid_at' => '2026-12-11 11:00:00',
        ]);

        ServiceReview::factory()->create([
            'service_id' => $service->id,
            'technician_id' => $tech->id,
            'rating' => 5,
            'resolution' => ReviewResolution::RESOLVED,
            'admin_service' => AdminServiceRating::GOOD,
            'comment' => 'Layanan cepat dan rapi',
        ]);

        $this->actingAsActiveUser($kepala);

        $response = $this->get('/reports');
        $response->assertOk()
            ->assertSee('Manajemen')
            ->assertSee('Laporan')
            ->assertSee('Laporan Service')
            ->assertSee('Service per Teknisi')
            ->assertSee('Pembayaran / Pendapatan Jasa')
            ->assertSee('Rekap Ulasan Pelanggan')
            ->assertSee('SRV-2026-0101')
            ->assertSee('Rina Sari')
            ->assertSee('Laptop Lenovo ThinkPad T14')
            ->assertSee('Teknisi Hendra')
            ->assertSee('Teknisi Kosong')
            ->assertSee('Layanan cepat dan rapi')
            ->assertSee('/reports/export/services', false)
            ->assertSee('/reports/export/technicians', false)
            ->assertSee('/reports/export/payments', false)
            ->assertSee('/reports/export/reviews', false)
            ->assertSee('/reports/print', false);

        $visibleText = strip_tags((string) $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/\b(Target|Performa)\b/i', $visibleText);
    }

    public function test_reports_index_validates_date_range_and_paginates_20_per_page(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $customer = Customer::factory()->create();
        $device = Device::factory()->for($customer)->create();

        for ($i = 1; $i <= 22; $i++) {
            Service::factory()->create([
                'service_code' => sprintf('SRV-2026-%04d', $i),
                'customer_id' => $customer->id,
                'device_id' => $device->id,
                'created_by' => $kepala->id,
                'status' => ServiceStatus::MASUK,
                'received_at' => Carbon::create(2026, 12, 1, 8, 0, 0)->addMinutes($i),
            ]);
        }

        $this->actingAsActiveUser($kepala);

        // Invalid dateFrom > dateTo -> redirect ke /reports dengan pesan galat
        $this->get('/reports?dateFrom=2026-12-20&dateTo=2026-12-10')
            ->assertRedirect(route('reports.index'))
            ->assertSessionHasErrors('dateTo');

        // Halaman 1 menampilkan 20 tiket terbaru (SRV-2026-0022 .. SRV-2026-0003)
        $page1 = $this->get('/reports?status=MASUK');
        $page1->assertOk()
            ->assertSee('SRV-2026-0022')
            ->assertSee('SRV-2026-0003')
            ->assertDontSee('SRV-2026-0001');

        // Halaman 2 menampilkan sisa 2 tiket
        $page2 = $this->get('/reports?status=MASUK&page=2');
        $page2->assertOk()
            ->assertSee('SRV-2026-0002')
            ->assertSee('SRV-2026-0001')
            ->assertDontSee('SRV-2026-0022');
    }

    public function test_csv_exports_have_bom_headers_escaping_integer_money_and_respect_filters(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 23, 10, 0, 0, 'Asia/Makassar'));

        $kepala = User::factory()->kepalaToko()->create(['name' => 'Kepala Toko']);
        $admin = User::factory()->adminService()->create(['name' => 'Admin Satu']);
        $tech = User::factory()->teknisi()->create(['name' => 'Teknisi "Budi", S.T.']);

        $customer = Customer::factory()->create(['name' => 'Andi, "VIP"']);
        $device = Device::factory()->for($customer)->create([
            'device_type' => 'Laptop',
            'brand' => 'Asus',
            'model' => 'ZenBook',
        ]);

        $inRange = Service::factory()->create([
            'service_code' => 'SRV-2026-0201',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $tech->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::DIAMBIL,
            'estimated_cost' => 300000,
            'received_at' => '2026-12-15 09:00:00',
        ]);

        $outRange = Service::factory()->create([
            'service_code' => 'SRV-2026-0202',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $tech->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::MASUK,
            'received_at' => '2026-11-01 09:00:00',
        ]);

        Payment::factory()->create([
            'service_id' => $inRange->id,
            'amount' => 300000,
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'payment_method' => PaymentMethod::TRANSFER,
            'received_by' => $admin->id,
            'paid_at' => '2026-12-16 10:00:00',
        ]);

        Payment::factory()->create([
            'service_id' => $inRange->id,
            'amount' => 50000,
            'payment_type' => PaymentType::REFUND,
            'payment_method' => PaymentMethod::CASH,
            'received_by' => $kepala->id,
            'paid_at' => '2026-12-17 11:00:00',
        ]);

        Payment::factory()->create([
            'service_id' => $outRange->id,
            'amount' => 99000,
            'payment_type' => PaymentType::DP,
            'payment_method' => PaymentMethod::CASH,
            'received_by' => $admin->id,
            'paid_at' => '2026-11-02 10:00:00',
        ]);

        ServiceReview::factory()->create([
            'service_id' => $inRange->id,
            'technician_id' => $tech->id,
            'rating' => 5,
            'resolution' => ReviewResolution::RESOLVED,
            'admin_service' => AdminServiceRating::GOOD,
            'comment' => "Bagus, \"cepat\"\nTerima kasih",
            'created_at' => '2026-12-18 12:00:00',
        ]);

        $this->actingAsActiveUser($kepala);
        $query = '?dateFrom=2026-12-01&dateTo=2026-12-31';

        // 1. Services CSV
        $servicesRes = $this->get('/reports/export/services'.$query);
        $servicesRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $servicesRes->headers->get('Content-Type'));
        $this->assertStringContainsString('laporan-services-20261223.csv', (string) $servicesRes->headers->get('Content-Disposition'));
        $servicesBody = (string) $servicesRes->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $servicesBody);
        $this->assertStringContainsString('"Kode Service","Tanggal","Pelanggan","Perangkat","Teknisi","Status","Status Pembayaran"', $servicesBody);
        $this->assertStringContainsString('"SRV-2026-0201"', $servicesBody);
        $this->assertStringContainsString('"Andi, ""VIP"""', $servicesBody);
        $this->assertStringContainsString('"Teknisi ""Budi"", S.T."', $servicesBody);
        $this->assertStringNotContainsString('SRV-2026-0202', $servicesBody);

        // 2. Technicians CSV
        $techRes = $this->get('/reports/export/technicians'.$query);
        $techRes->assertOk();
        $this->assertStringContainsString('laporan-technicians-20261223.csv', (string) $techRes->headers->get('Content-Disposition'));
        $techBody = (string) $techRes->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $techBody);
        $this->assertStringContainsString('"Teknisi","Jumlah Service","Selesai","Masih Proses","Penyelesaian"', $techBody);
        $this->assertStringContainsString('"Teknisi ""Budi"", S.T.","1","1","0","100%"', $techBody);

        // 3. Payments CSV (uang integer, refund negatif, hormati filter paid_at)
        $payRes = $this->get('/reports/export/payments'.$query);
        $payRes->assertOk();
        $this->assertStringContainsString('laporan-payments-20261223.csv', (string) $payRes->headers->get('Content-Disposition'));
        $payBody = (string) $payRes->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $payBody);
        $this->assertStringContainsString('"Kode Service","Pelanggan","Tanggal Pembayaran","Jenis","Metode","Nominal","Penerima"', $payBody);
        $this->assertStringContainsString('"300000"', $payBody);
        $this->assertStringContainsString('"-50000"', $payBody);
        $this->assertStringContainsString('"Refund/Koreksi"', $payBody);
        $this->assertStringContainsString('"Admin Satu (dilanjutkan Kepala Toko: Kepala Toko)"', $payBody);
        $this->assertStringNotContainsString('99000', $payBody);
        $this->assertStringNotContainsString('Rp ', $payBody);

        // 4. Reviews CSV (escape koma, kutip, dan baris baru)
        $revRes = $this->get('/reports/export/reviews'.$query);
        $revRes->assertOk();
        $this->assertStringContainsString('laporan-reviews-20261223.csv', (string) $revRes->headers->get('Content-Disposition'));
        $revBody = (string) $revRes->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $revBody);
        $this->assertStringContainsString('"Kode Service","Pelanggan","Teknisi","Rating","Masalah Teratasi","Pelayanan Admin","Komentar","Tanggal Ulasan"', $revBody);
        $this->assertStringContainsString('"Bagus, ""cepat""'."\n".'Terima kasih"', $revBody);

        // 5. Tipe ekspor tidak dikenal -> 404
        $this->get('/reports/export/unknown')->assertNotFound();

        Carbon::setTestNow();
    }

    public function test_print_page_renders_business_header_period_sections_and_no_target_or_performa(): void
    {
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Kepala Toko']);
        $tech = User::factory()->teknisi()->create(['name' => 'Teknisi Dedi']);
        $customer = Customer::factory()->create(['name' => 'Pelanggan Cetak']);
        $device = Device::factory()->for($customer)->create();

        Service::factory()->create([
            'service_code' => 'SRV-2026-0301',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $tech->id,
            'created_by' => $kepala->id,
            'status' => ServiceStatus::SELESAI,
            'received_at' => '2026-12-12 09:00:00',
        ]);

        $this->actingAsActiveUser($kepala);

        $response = $this->get('/reports/print?dateFrom=2026-12-01&dateTo=2026-12-23');
        $response->assertOk()
            ->assertSee((string) config('business.name'))
            ->assertSee((string) config('business.address'))
            ->assertSee('brand-mark.svg', false)
            ->assertSee('1 Desember 2026 sampai 23 Desember 2026')
            ->assertSee('1. Laporan Service')
            ->assertSee('2. Service per Teknisi')
            ->assertSee('3. Pembayaran / Pendapatan Jasa')
            ->assertSee('4. Rekap Ulasan Pelanggan')
            ->assertSee('SRV-2026-0301')
            ->assertSee('window.print()', false);

        $visibleText = strip_tags((string) $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/\b(Target|Performa)\b/i', $visibleText);
    }
}
