<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\ServiceActivityPhoto;
use App\Models\ServiceItem;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ServiceDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guest_redirected_and_nonexistent_service_returns_404(): void
    {
        $service = Service::factory()->create();

        $this->get(route('services.show', $service))->assertRedirect('/login');

        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $this->get('/services/999999')->assertNotFound();
    }

    public function test_roles_and_ownership_notices_and_payment_visibility(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Penerima']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Rudi Admin']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Budi Kepala']);
        $teknisi = User::factory()->teknisi()->create(['name' => 'Andi Teknisi']);

        $customer = Customer::factory()->create([
            'name' => 'Pelanggan Detail',
            'phone' => '081234567890',
            'address' => 'Jl. Sudirman 5',
        ]);
        $device = Device::factory()->for($customer)->create([
            'device_type' => 'Laptop',
            'brand' => 'Dell',
            'model' => 'Latitude 5420',
            'serial_number' => 'SN-DELL-99',
        ]);

        $service = Service::factory()->create([
            'service_code' => 'SRV-2026-0077',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'created_by' => $owner->id,
            'technician_id' => $teknisi->id,
            'status' => ServiceStatus::PROSES,
            'service_type' => 'Perbaikan',
            'accessories' => 'Adaptor original',
            'complaint' => 'Layar berkedip saat panas',
            'estimated_cost' => 0,
        ]);

        ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 250000,
            'subtotal' => 250000,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::APPROVED,
        ]);

        Payment::factory()->for($service)->create([
            'amount' => 100000,
            'payment_type' => PaymentType::DP,
            'received_by' => $owner->id,
        ]);

        ServiceStatusHistory::factory()->for($service)->create([
            'status' => ServiceStatus::MASUK,
            'note' => 'Perangkat diterima.',
            'changed_by' => $owner->id,
        ]);

        // 1) Admin pemilik: melihat pembayaran + Alihkan Tiket, tanpa notis kepemilikan, tanpa panel aktivitas non-claim.
        $this->actingAsActiveUser($owner);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('SRV-2026-0077')
            ->assertSee('Pelanggan Detail')
            ->assertSee('Latitude 5420')
            ->assertSee('SN-DELL-99')
            ->assertSee('Adaptor original')
            ->assertSee('Layar berkedip saat panas')
            ->assertSee('Total Jasa')
            ->assertSee('Rp 250.000')
            ->assertSee('Rp 100.000')
            ->assertSee('Sebagian')
            ->assertSee('Alihkan Tiket')
            ->assertDontSee('ticket-owner-notice')
            ->assertDontSee('Aktivitas Pengerjaan');

        // 2) Admin lain: melihat notis read-only + pembayaran, TANPA blok Alihkan Tiket.
        $this->actingAsActiveUser($otherAdmin);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('ticket-owner-notice is-readonly', false)
            ->assertSee('Hanya lihat.')
            ->assertSee('Tiket ini ditangani')
            ->assertSee('Siti Penerima')
            ->assertSee('Total Jasa')
            ->assertDontSee('Alihkan Tiket');

        // 3) Kepala Toko pada tiket Admin: melihat notis continuing + pembayaran + Alihkan Tiket.
        $this->actingAsActiveUser($kepala);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('ticket-owner-notice is-continuing', false)
            ->assertSee('Anda melanjutkan tiket milik Siti Penerima.')
            ->assertSee('Siti Penerima (dilanjutkan Kepala Toko: Budi Kepala)')
            ->assertSee('Alihkan Tiket');

        // 4) Teknisi: tanpa pembayaran, tanpa Alihkan Tiket, tanpa notis pemilik, tapi MELIHAT panel Aktivitas Pengerjaan.
        $this->actingAsActiveUser($teknisi);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('SRV-2026-0077')
            ->assertSee('Aktivitas Pengerjaan')
            ->assertSee('Belum ada aktivitas pengerjaan dengan foto.')
            ->assertDontSee('Total Dibayar')
            ->assertDontSee('Status Pembayaran')
            ->assertDontSee('Alihkan Tiket')
            ->assertDontSee('ticket-owner-notice');
    }

    public function test_timeline_ordering_actor_labels_duration_and_photo_attachment_to_last_occurrence(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Admin']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Budi Kepala']);
        $teknisi = User::factory()->teknisi()->create(['name' => 'Andi Teknisi']);

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $teknisi->id,
            'status' => ServiceStatus::PROSES,
        ]);

        $t0 = Carbon::create(2026, 9, 1, 9, 0, 0, 'Asia/Makassar');

        ServiceStatusHistory::factory()->for($service)->create([
            'status' => ServiceStatus::MASUK,
            'note' => 'Langkah satu masuk.',
            'changed_by' => $owner->id,
            'created_at' => $t0,
        ]);
        ServiceStatusHistory::factory()->for($service)->create([
            'status' => ServiceStatus::PROSES,
            'note' => 'Proses pertama.',
            'changed_by' => $kepala->id,
            'created_at' => $t0->copy()->addHour(),
        ]);
        ServiceStatusHistory::factory()->for($service)->create([
            'status' => ServiceStatus::MENUNGGU_SPAREPART,
            'note' => 'Menunggu komponen LCD.',
            'duration_minutes' => 180,
            'changed_by' => $teknisi->id,
            'created_at' => $t0->copy()->addHours(2),
        ]);
        ServiceStatusHistory::factory()->for($service)->create([
            'status' => ServiceStatus::PROSES,
            'note' => 'Proses lanjutan terakhir.',
            'changed_by' => $teknisi->id,
            'created_at' => $t0->copy()->addHours(3),
        ]);

        $intakeActivity = ServiceActivity::factory()->for($service)->create([
            'activity_type' => ActivityType::INTAKE,
            'note' => 'Foto kondisi awal.',
            'created_by' => $owner->id,
            'created_at' => $t0,
        ]);
        $intakePhoto = ServiceActivityPhoto::factory()->for($intakeActivity, 'activity')->create();

        $workActivity1 = ServiceActivity::factory()->for($service)->create([
            'activity_type' => ActivityType::WORK_PROGRESS,
            'note' => 'Bongkar casing',
            'duration_minutes' => 90,
            'created_by' => $teknisi->id,
            'created_at' => $t0->copy()->addHours(1)->addMinutes(30),
        ]);
        $workPhoto1 = ServiceActivityPhoto::factory()->for($workActivity1, 'activity')->create();

        $workActivity2 = ServiceActivity::factory()->for($service)->create([
            'activity_type' => ActivityType::WORK_PROGRESS,
            'note' => 'Pasang LCD baru',
            'duration_minutes' => 45,
            'created_by' => $kepala->id,
            'created_at' => $t0->copy()->addHours(3)->addMinutes(15),
        ]);
        $workPhoto2 = ServiceActivityPhoto::factory()->for($workActivity2, 'activity')->create();

        $this->actingAsActiveUser($teknisi);
        $response = $this->get(route('services.show', $service));
        $response->assertOk();

        $html = $response->getContent();

        // Urutan timeline lama -> baru + label pelaku Kepala Toko melanjutkan Admin + durasi + badge Terbaru.
        $response->assertSeeInOrder([
            'Langkah satu masuk.',
            'Admin · Siti Admin (dilanjutkan Kepala Toko: Budi Kepala)',
            'Proses pertama.',
            'Estimasi menunggu 3 jam',
            'Terbaru',
            'Proses lanjutan terakhir.',
        ]);

        // Foto INTAKE menempel di MASUK, dan foto WORK_PROGRESS menempel HANYA di kejadian PROSES terakhir (bukan PROSES pertama).
        $posProsesPertama = strpos($html, 'Proses pertama.');
        $posProsesTerakhir = strpos($html, 'Proses lanjutan terakhir.');
        $posIntakePhoto = strpos($html, route('photos.show', $intakePhoto->public_token));
        $posWorkPhotoInTimeline = strpos($html, route('photos.show', $workPhoto1->public_token));

        $this->assertNotFalse($posProsesPertama);
        $this->assertNotFalse($posProsesTerakhir);
        $this->assertNotFalse($posIntakePhoto);
        $this->assertNotFalse($posWorkPhotoInTimeline);
        $this->assertLessThan($posProsesPertama, $posIntakePhoto);
        $this->assertGreaterThan($posProsesTerakhir, $posWorkPhotoInTimeline);

        // Panel Aktivitas menampilkan WORK_PROGRESS terbaru dulu + durasi + label pelaku.
        $response->assertSeeInOrder([
            'Aktivitas Pengerjaan',
            'Pasang LCD baru',
            'Durasi 45 menit',
            'Siti Admin (dilanjutkan Kepala Toko: Budi Kepala)',
            'Bongkar casing',
            'Durasi 1 jam 30 menit',
        ]);
        $response->assertSee(route('photos.show', $workPhoto2->public_token), false);
    }

    public function test_claim_garansi_detail_shows_activity_panel_and_tanpa_biaya_for_office(): void
    {
        $admin = User::factory()->adminService()->create();
        $service = Service::factory()->create([
            'created_by' => $admin->id,
            'technician_id' => null,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'status' => ServiceStatus::CLAIM_GARANSI,
            'estimated_cost' => 0,
        ]);

        $this->actingAsActiveUser($admin);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Aktivitas Claim Garansi')
            ->assertSee('Tanpa biaya')
            ->assertSee('Tanpa Biaya')
            ->assertDontSee('Alihkan Tiket');
    }

    public function test_back_query_is_sanitized_against_malicious_urls(): void
    {
        $admin = User::factory()->adminService()->create();
        $service = Service::factory()->create(['created_by' => $admin->id]);
        $this->actingAsActiveUser($admin);

        // URL valid dipertahankan
        $validBack = '/services?q=asus&page=2';
        $this->get(route('services.show', ['service' => $service, 'back' => $validBack]))
            ->assertOk()
            ->assertSee('href="/services?q=asus&amp;page=2"', false);

        // URL jahat diganti /services
        foreach (['https://evil.com/services', '//evil.com/services', '/users', '/services/../users', 'javascript:alert(1)'] as $evil) {
            $this->get(route('services.show', ['service' => $service, 'back' => $evil]))
                ->assertOk()
                ->assertSee('href="/services"', false)
                ->assertDontSee($evil, false);
        }
    }

    public function test_detail_page_executes_constant_number_of_queries_without_n_plus_one(): void
    {
        $admin = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($admin);

        // Tiket ringan (1 riwayat, 1 aktivitas, 1 foto)
        $light = Service::factory()->create(['created_by' => $admin->id, 'technician_id' => $tech->id]);
        ServiceStatusHistory::factory()->for($light)->create(['status' => ServiceStatus::MASUK, 'changed_by' => $admin->id]);
        $actLight = ServiceActivity::factory()->for($light)->create(['activity_type' => ActivityType::INTAKE, 'created_by' => $admin->id]);
        ServiceActivityPhoto::factory()->for($actLight, 'activity')->create();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('services.show', $light))->assertOk();
        $lightQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Tiket berat (10 riwayat, 5 aktivitas, 15 foto, 5 item, 4 pembayaran)
        $heavy = Service::factory()->create(['created_by' => $admin->id, 'technician_id' => $tech->id, 'status' => ServiceStatus::PROSES]);
        for ($i = 0; $i < 10; $i++) {
            ServiceStatusHistory::factory()->for($heavy)->create(['status' => ServiceStatus::PROSES, 'changed_by' => $tech->id]);
        }
        for ($i = 0; $i < 5; $i++) {
            $act = ServiceActivity::factory()->for($heavy)->create(['activity_type' => ActivityType::WORK_PROGRESS, 'created_by' => $tech->id]);
            ServiceActivityPhoto::factory()->count(3)->for($act, 'activity')->create();
        }
        for ($i = 0; $i < 5; $i++) {
            ServiceItem::factory()->for($heavy)->create([
                'item_type' => ItemType::SERVICE,
                'qty' => 1,
                'unit_price' => 50000,
                'subtotal' => 50000,
                'created_by_role' => Role::ADMIN_SERVICE,
                'approval_status' => ApprovalStatus::APPROVED,
            ]);
        }
        for ($i = 0; $i < 4; $i++) {
            Payment::factory()->for($heavy)->create(['amount' => 25000, 'payment_type' => PaymentType::PAYMENT, 'received_by' => $admin->id]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('services.show', $heavy))->assertOk();
        $heavyQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($lightQueryCount, $heavyQueryCount);
        $this->assertLessThanOrEqual(18, $heavyQueryCount);
    }
}
