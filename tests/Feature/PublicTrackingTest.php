<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\AdminServiceRating;
use App\Enums\ApprovalSource;
use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ReviewResolution;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\CustomerApproval;
use App\Models\Device;
use App\Models\Diagnosis;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\ServiceActivityPhoto;
use App\Models\ServiceItem;
use App\Models\ServiceReview;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use App\Services\PublicTrackingService;
use App\Support\Phone;
use App\Support\PublicToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PublicTrackingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{service: Service, owner: User, tech: User, customer: Customer, device: Device, component: ServiceItem, fee: ServiceItem, photo: ServiceActivityPhoto}
     */
    private function seedPendingApprovalTicket(): array
    {
        $owner = User::factory()->adminService()->create([
            'name' => 'Rahma Admin Rahasia',
            'username' => 'rahma_internal_secret',
        ]);
        $tech = User::factory()->teknisi()->create([
            'name' => 'Bambang Teknisi Rahasia',
            'username' => 'bambang_tech_secret',
        ]);
        $customer = Customer::factory()->create([
            'name' => 'Dewi Lestari',
            'phone' => '0812-3456-7890',
            'normalized_phone' => Phone::normalize('0812-3456-7890'),
        ]);
        $device = Device::factory()->for($customer)->create([
            'device_type' => 'Laptop',
            'brand' => 'Asus',
            'model' => 'ZenBook 14',
        ]);

        $service = Service::factory()->create([
            'service_code' => 'SRV-2026-0123',
            'public_token' => PublicToken::generate(18),
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'complaint' => 'Layar berkedip dan tidak mau boot',
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
            'estimated_cost' => 0,
            'estimated_completion' => '2026-12-30',
        ]);

        ServiceStatusHistory::query()->create([
            'service_id' => $service->id,
            'status' => ServiceStatus::MASUK,
            'note' => 'Service masuk dan tiket dibuat.',
            'changed_by' => $owner->id,
        ]);
        ServiceStatusHistory::query()->create([
            'service_id' => $service->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
            'note' => 'Admin Service menyiapkan estimasi biaya jasa.',
            'changed_by' => $owner->id,
        ]);

        $diagnosis = Diagnosis::factory()->for($service)->reviewed()->create([
            'technician_id' => $tech->id,
            'diagnosis' => 'Kabel fleksibel layar putus',
            'damage_found' => 'Jalur sinyal LVDS terkelupas',
            'recommended_action' => 'Ganti kabel fleksibel',
        ]);

        $component = ServiceItem::factory()->for($service)->component()->create([
            'diagnosis_id' => $diagnosis->id,
            'item_name' => 'Kabel Fleksibel LCD',
            'qty' => 1,
            'description' => 'Pembelian terpisah di kasir',
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);

        $fee = ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Jasa bongkar pasang LCD',
            'qty' => 1,
            'unit_price' => 250000,
            'subtotal' => 250000,
            'description' => 'Termasuk uji tampil',
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);

        $activity = ServiceActivity::query()->create([
            'service_id' => $service->id,
            'activity_type' => ActivityType::INTAKE,
            'note' => 'Foto kondisi awal perangkat diterima',
            'created_by' => $owner->id,
        ]);

        $photo = ServiceActivityPhoto::query()->create([
            'activity_id' => $activity->id,
            'stored_name' => 'secret-uuid-file.png',
            'original_name' => 'kondisi-awal.png',
            'mime_type' => 'image/png',
            'size_bytes' => 1024,
            'public_token' => PublicToken::generatePhotoToken(),
        ]);

        return compact('service', 'owner', 'tech', 'customer', 'device', 'component', 'fee', 'photo');
    }

    public function test_public_tracking_routes_have_throttle_middleware_and_no_auth(): void
    {
        $getRoutes = ['tracking.index', 'tracking.show'];
        foreach ($getRoutes as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route);
            $middleware = $route->gatherMiddleware();
            $this->assertContains('throttle:30,1', $middleware);
            $this->assertNotContains('auth', $middleware);
        }

        $postRoutes = ['tracking.approval', 'tracking.review'];
        foreach ($postRoutes as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route);
            $middleware = $route->gatherMiddleware();
            $this->assertContains('throttle:10,1', $middleware);
            $this->assertNotContains('auth', $middleware);
        }
    }

    public function test_access_control_by_token_phone_missing_proof_and_not_found(): void
    {
        $seeded = $this->seedPendingApprovalTicket();
        $service = $seeded['service'];

        // 1) Form cari di /tracking
        $this->get('/tracking')
            ->assertOk()
            ->assertSee('Lacak Servis')
            ->assertSee('Status Perangkat Anda');

        // Form cari tanpa kode / tanpa HP
        $this->get('/tracking?lookup=1&service_code=&phone=081234567890')
            ->assertOk()
            ->assertSee('Kode service wajib diisi.');

        $this->get('/tracking?lookup=1&service_code=SRV-2026-0123&phone=')
            ->assertOk()
            ->assertSee('Nomor HP wajib diisi.');

        // Form cari valid -> redirect ke /tracking/{kode}?phone=...
        $this->get('/tracking?lookup=1&service_code=SRV-2026-0123&phone=081234567890')
            ->assertRedirect(route('tracking.show', [
                'serviceCode' => 'SRV-2026-0123',
                'phone' => '081234567890',
            ]));

        // 2) Kode tidak ditemukan -> 404
        $this->get('/tracking/SRV-9999-9999?token='.$service->public_token)
            ->assertStatus(404)
            ->assertSee('Data tracking tidak ditemukan.');

        $this->getJson('/tracking/SRV-9999-9999?token='.$service->public_token)
            ->assertStatus(404)
            ->assertExactJson(['error' => 'Data tracking tidak ditemukan.']);

        // 3) Tanpa bukti -> 403 tanpa bocoran data
        $this->get('/tracking/'.$service->service_code)
            ->assertStatus(403)
            ->assertSee('Kode tracking membutuhkan token QR atau nomor HP pelanggan.')
            ->assertDontSee('Dewi Lestari')
            ->assertDontSee('ZenBook 14')
            ->assertDontSee($service->public_token);

        // 4) Token salah -> 403 tanpa bocoran data
        $this->get('/tracking/'.$service->service_code.'?token=token-salah-12345678')
            ->assertStatus(403)
            ->assertSee('Kode tracking membutuhkan token QR atau nomor HP pelanggan.')
            ->assertDontSee('Dewi Lestari');

        // 5) Nomor HP cocok (format berbeda: +62 812 3456 7890) -> 200, TANPA tombol aksi & TANPA bocor token
        $this->get('/tracking/'.$service->service_code.'?phone='.urlencode('+62 812 3456 7890'))
            ->assertOk()
            ->assertSee('SRV-2026-0123')
            ->assertSee('Dewi Lestari')
            ->assertSee('Laptop Asus ZenBook 14')
            ->assertDontSee('Setujui / ACC')
            ->assertDontSee('Tolak Pengajuan')
            ->assertDontSee($service->public_token);

        // 6) Token valid -> 200 dengan proposal & tombol aksi
        $this->get('/tracking/'.$service->service_code.'?token='.$service->public_token)
            ->assertOk()
            ->assertSee('Konfirmasi Pengajuan Servis')
            ->assertSee('Kabel Fleksibel LCD')
            ->assertSee('Jasa bongkar pasang LCD')
            ->assertSee('Rp 250.000')
            ->assertSee('Setujui / ACC')
            ->assertSee('Tolak Pengajuan');
    }

    public function test_public_payload_never_leaks_staff_identity_or_component_prices_and_includes_photo_token_and_whatsapp(): void
    {
        $seeded = $this->seedPendingApprovalTicket();
        $service = $seeded['service'];

        // Tambahkan juga satu komponen APPROVED + pembayaran untuk cek paymentSummary
        ServiceItem::factory()->for($service)->component()->approved()->locked()->create([
            'item_name' => 'Thermal Paste',
            'qty' => 1,
            'description' => 'Di kasir',
        ]);
        Payment::query()->create([
            'service_id' => $service->id,
            'amount' => 50000,
            'payment_type' => PaymentType::DP,
            'payment_method' => PaymentMethod::CASH,
            'paid_at' => now(),
            'received_by' => $seeded['owner']->id,
        ]);

        $response = $this->getJson('/tracking/'.$service->service_code.'?token='.$service->public_token)
            ->assertOk();

        $json = $response->json();
        $rawJson = $response->getContent() ?: '';

        // Tidak boleh membocorkan nama/username staf atau token publik atau nama file tersimpan
        $this->assertStringNotContainsString('Rahma Admin Rahasia', $rawJson);
        $this->assertStringNotContainsString('rahma_internal_secret', $rawJson);
        $this->assertStringNotContainsString('Bambang Teknisi Rahasia', $rawJson);
        $this->assertStringNotContainsString('bambang_tech_secret', $rawJson);
        $this->assertStringNotContainsString($service->public_token, $rawJson);
        $this->assertStringNotContainsString('secret-uuid-file.png', $rawJson);

        // Aktivitas cukup peran & URL foto lewat /foto/{token}
        $this->assertSame('ADMIN_SERVICE', $json['activities'][0]['role']);
        $this->assertArrayNotHasKey('createdBy', $json['activities'][0]);
        $this->assertArrayNotHasKey('created_by', $json['activities'][0]);
        $this->assertSame('/foto/'.$seeded['photo']->public_token, $json['activities'][0]['photos'][0]['url']);

        // Komponen tidak punya harga baik di pendingProposal maupun paymentSummary
        $this->assertArrayNotHasKey('unit_price', $json['pendingProposal']['components'][0]);
        $this->assertArrayNotHasKey('subtotal', $json['pendingProposal']['components'][0]);
        $this->assertArrayNotHasKey('unitPrice', $json['paymentSummary']['components'][0]);
        $this->assertArrayNotHasKey('subtotal', $json['paymentSummary']['components'][0]);

        // URL WhatsApp memakai nomor usaha config/business.php + pesan persis publicServicePayload
        $expectedWaPhone = Phone::normalize((string) config('business.phone'));
        $expectedMessage = implode("\n", [
            'Halo, saya ingin bertanya tentang tiket SRV-2026-0123.',
            'Nama: Dewi Lestari',
            'Perangkat: Laptop Asus ZenBook 14',
            'Status: MENUNGGU PERSETUJUAN',
        ]);
        $this->assertSame(
            'https://wa.me/'.$expectedWaPhone.'?text='.rawurlencode($expectedMessage),
            $json['whatsappUrl'],
        );
    }

    public function test_customer_approves_proposal_via_tracking_locks_items_records_history_and_rejects_replay(): void
    {
        $seeded = $this->seedPendingApprovalTicket();
        $service = $seeded['service'];

        // Approve tanpa catatan -> memakai catatan default
        $response = $this->post('/tracking/'.$service->service_code.'/approval', [
            'token' => $service->public_token,
            'status' => 'APPROVED',
            'note' => '',
        ]);

        $response->assertRedirect(route('tracking.show', [
            'serviceCode' => $service->service_code,
            'token' => $service->public_token,
        ]));

        $service->refresh();
        $this->assertSame(ServiceStatus::PROSES, $service->status);

        $approval = CustomerApproval::query()->where('service_id', $service->id)->firstOrFail();
        $this->assertSame('APP-1', $approval->approval_code);
        $this->assertSame(ApprovalStatus::APPROVED, $approval->status);
        $this->assertSame(ApprovalSource::CUSTOMER_TRACKING, $approval->confirmation_source);
        $this->assertSame($seeded['owner']->id, $approval->confirmed_by);
        $this->assertSame('Keputusan pelanggan melalui halaman tracking.', $approval->note);

        $this->assertSame(ApprovalStatus::APPROVED, $seeded['component']->refresh()->approval_status);
        $this->assertTrue($seeded['component']->is_locked);
        $this->assertSame(ApprovalStatus::APPROVED, $seeded['fee']->refresh()->approval_status);
        $this->assertTrue($seeded['fee']->is_locked);

        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::PROSES->value,
            'note' => 'Pelanggan menyetujui pengajuan melalui tracking.',
            'changed_by' => $seeded['owner']->id,
        ]);

        // Halaman tracking yang dimuat ulang tidak lagi menampilkan tombol keputusan
        $this->get('/tracking/'.$service->service_code.'?token='.$service->public_token)
            ->assertOk()
            ->assertDontSee('Setujui / ACC')
            ->assertDontSee('Tolak Pengajuan');

        // Replay ditolak 409
        $this->postJson('/tracking/'.$service->service_code.'/approval', [
            'token' => $service->public_token,
            'status' => 'REJECTED',
        ])
            ->assertStatus(409)
            ->assertExactJson(['error' => 'Pengajuan ini sudah diputuskan atau tidak lagi menunggu konfirmasi.']);

        $this->assertSame(1, CustomerApproval::query()->where('service_id', $service->id)->count());

        // Detail internal menampilkan "Pelanggan (Tracking)" di kolom Dicatat Oleh
        $this->actingAsActiveUser($seeded['owner'])
            ->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Pelanggan (Tracking)');
    }

    public function test_customer_rejects_proposal_and_guards_enforce_403_409_422(): void
    {
        $seeded = $this->seedPendingApprovalTicket();
        $service = $seeded['service'];

        // 1) Token salah -> 403
        $this->postJson('/tracking/'.$service->service_code.'/approval', [
            'token' => 'token-tidak-valid-abc',
            'status' => 'APPROVED',
        ])
            ->assertStatus(403)
            ->assertExactJson(['error' => 'Token tracking tidak valid.']);

        // 2) Hanya APPROVED|REJECTED yang diterima (REVISION_REQUESTED ditolak 422)
        $this->postJson('/tracking/'.$service->service_code.'/approval', [
            'token' => $service->public_token,
            'status' => 'REVISION_REQUESTED',
        ])->assertStatus(422);

        // 3) REJECTED -> DITOLAK_PELANGGAN + catatan + riwayat persis
        $this->postJson('/tracking/'.$service->service_code.'/approval', [
            'token' => $service->public_token,
            'status' => 'REJECTED',
            'note' => 'Biaya melebihi anggaran',
        ])->assertStatus(201);

        $service->refresh();
        $this->assertSame(ServiceStatus::DITOLAK_PELANGGAN, $service->status);
        $this->assertTrue($seeded['fee']->refresh()->is_locked);
        $this->assertSame(ApprovalStatus::REJECTED, $seeded['fee']->approval_status);

        $this->assertDatabaseHas('customer_approvals', [
            'service_id' => $service->id,
            'status' => ApprovalStatus::REJECTED->value,
            'note' => 'Biaya melebihi anggaran',
            'confirmed_by' => $seeded['owner']->id,
            'confirmation_source' => ApprovalSource::CUSTOMER_TRACKING->value,
        ]);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::DITOLAK_PELANGGAN->value,
            'note' => 'Pelanggan menolak pengajuan melalui tracking.',
            'changed_by' => $seeded['owner']->id,
        ]);

        // 4) Status MENUNGGU_PERSETUJUAN tapi tanpa item pending -> 409 pesan persis
        $emptyPending = Service::factory()->create([
            'created_by' => $seeded['owner']->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
        ]);

        $this->postJson('/tracking/'.$emptyPending->service_code.'/approval', [
            'token' => $emptyPending->public_token,
            'status' => 'APPROVED',
        ])
            ->assertStatus(409)
            ->assertExactJson(['error' => 'Tidak ada pengajuan pending yang dapat diputuskan.']);
    }

    public function test_review_validation_guards_submission_and_internal_detail_display(): void
    {
        $owner = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();
        $customer = Customer::factory()->create([
            'phone' => '0813-9999-0001',
            'normalized_phone' => Phone::normalize('0813-9999-0001'),
        ]);
        $device = Device::factory()->for($customer)->create();

        // Tiket belum DIAMBIL -> 409
        $notPickedUp = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MENUNGGU_DIAMBIL,
        ]);

        $this->postJson('/tracking/'.$notPickedUp->service_code.'/review', [
            'token' => $notPickedUp->public_token,
            'rating' => 5,
            'resolution' => 'RESOLVED',
            'admin_service' => 'GOOD',
        ])
            ->assertStatus(409)
            ->assertExactJson(['error' => 'Ulasan dapat diberikan setelah perangkat diambil.']);

        // Tiket DIAMBIL
        $pickedUp = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::DIAMBIL,
        ]);

        // Detail internal sebelum ada ulasan
        $this->actingAsActiveUser($owner)
            ->get(route('services.show', $pickedUp))
            ->assertOk()
            ->assertSee('Ulasan Pelanggan')
            ->assertSee('Pelanggan belum memberikan ulasan.');

        // Akses via HP saja pada tiket DIAMBIL: tidak menampilkan form ulasan
        $this->get('/tracking/'.$pickedUp->service_code.'?phone=081399990001')
            ->assertOk()
            ->assertSee('Untuk memberi ulasan, buka tracking melalui link atau QR pada nota servis Anda.')
            ->assertDontSee('Kirim Ulasan');

        // Token salah -> 403
        $this->postJson('/tracking/'.$pickedUp->service_code.'/review', [
            'token' => 'salah-token-123456',
            'rating' => 5,
            'resolution' => 'RESOLVED',
            'admin_service' => 'GOOD',
        ])
            ->assertStatus(403)
            ->assertExactJson(['error' => 'Token tracking tidak valid.']);

        // Validasi 1: rating < 1
        $this->postJson('/tracking/'.$pickedUp->service_code.'/review', [
            'token' => $pickedUp->public_token,
            'rating' => 0,
            'resolution' => 'RESOLVED',
            'admin_service' => 'GOOD',
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.rating.0', 'Rating minimal 1 bintang.');

        // Validasi 2: rating > 5
        $this->postJson('/tracking/'.$pickedUp->service_code.'/review', [
            'token' => $pickedUp->public_token,
            'rating' => 6,
            'resolution' => 'RESOLVED',
            'admin_service' => 'GOOD',
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.rating.0', 'Rating maksimal 5 bintang.');

        // Validasi 3: resolution wajib
        $this->postJson('/tracking/'.$pickedUp->service_code.'/review', [
            'token' => $pickedUp->public_token,
            'rating' => 5,
            'resolution' => '',
            'admin_service' => 'GOOD',
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.resolution.0', 'Pilih apakah masalah perangkat sudah teratasi.');

        // Validasi 4: admin_service wajib
        $this->postJson('/tracking/'.$pickedUp->service_code.'/review', [
            'token' => $pickedUp->public_token,
            'rating' => 5,
            'resolution' => 'RESOLVED',
            'admin_service' => '',
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.admin_service.0', 'Pilih penilaian pelayanan admin.');

        // Validasi 5: comment > 500
        $this->postJson('/tracking/'.$pickedUp->service_code.'/review', [
            'token' => $pickedUp->public_token,
            'rating' => 5,
            'resolution' => 'RESOLVED',
            'admin_service' => 'GOOD',
            'comment' => str_repeat('a', 501),
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.comment.0', 'Komentar maksimal 500 karakter.');

        // Kirim ulasan sah (menguji alias adminService sekaligus)
        $this->postJson('/tracking/'.$pickedUp->service_code.'/review', [
            'token' => $pickedUp->public_token,
            'rating' => 5,
            'resolution' => ReviewResolution::RESOLVED->value,
            'adminService' => AdminServiceRating::GOOD->value,
            'comment' => 'Laptop kembali normal, pelayanan mantap!',
        ])
            ->assertStatus(201)
            ->assertJsonPath('tracking.canReview', false)
            ->assertJsonPath('tracking.review.rating', 5)
            ->assertJsonPath('tracking.review.resolution', 'RESOLVED')
            ->assertJsonPath('tracking.review.adminService', 'GOOD');

        $review = ServiceReview::query()->where('service_id', $pickedUp->id)->firstOrFail();
        $this->assertSame($tech->id, $review->technician_id);

        // Kirim ulasan kedua kali -> 409
        $this->postJson('/tracking/'.$pickedUp->service_code.'/review', [
            'token' => $pickedUp->public_token,
            'rating' => 4,
            'resolution' => 'PARTIAL',
            'admin_service' => 'FAIR',
        ])
            ->assertStatus(409)
            ->assertExactJson(['error' => 'Ulasan untuk tiket ini sudah dikirim.']);

        // Detail internal menampilkan blok Ulasan Pelanggan lengkap
        $this->actingAsActiveUser($owner)
            ->get(route('services.show', $pickedUp))
            ->assertOk()
            ->assertSee('Ulasan Pelanggan')
            ->assertSee('5/5 · Sangat baik')
            ->assertSee('Teratasi')
            ->assertSee('Ramah &amp; jelas', false)
            ->assertSee('Laptop kembali normal, pelayanan mantap!')
            ->assertSee('· via tracking');
    }

    public function test_internal_ticket_detail_has_tracking_link_qr_and_polling_for_office(): void
    {
        $seeded = $this->seedPendingApprovalTicket();
        $service = $seeded['service'];

        $expectedTrackingUrl = route('tracking.show', [
            'serviceCode' => $service->service_code,
            'token' => $service->public_token,
        ]);

        // Admin pemilik melihat Lihat Tracking, QR Tracking SVG, dan approvalStatusPoller saat MENUNGGU_PERSETUJUAN
        $this->actingAsActiveUser($seeded['owner'])
            ->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Lihat Tracking')
            ->assertSee($expectedTrackingUrl, false)
            ->assertSee('QR Tracking')
            ->assertSee('aria-label="QR Code Tracking"', false)
            ->assertSee('approvalStatusPoller');

        // Endpoint status-poll mengembalikan status terkini
        $this->actingAsActiveUser($seeded['owner'])
            ->getJson(route('services.status-poll', $service))
            ->assertOk()
            ->assertJsonPath('status', ServiceStatus::MENUNGGU_PERSETUJUAN->value);

        // Teknisi tidak melihat tautan Lihat Tracking / QR Tracking maupun approvalStatusPoller
        $this->actingAsActiveUser($seeded['tech'])
            ->get(route('services.show', $service))
            ->assertOk()
            ->assertDontSee('Lihat Tracking')
            ->assertDontSee('QR Tracking')
            ->assertDontSee('approvalStatusPoller');

        // Setelah status berubah bukan MENUNGGU_PERSETUJUAN, poller tidak dipasang
        $service->update(['status' => ServiceStatus::PROSES]);
        $this->actingAsActiveUser($seeded['owner'])
            ->get(route('services.show', $service))
            ->assertOk()
            ->assertDontSee('approvalStatusPoller');
    }

    public function test_resolve_step_index_maps_normal_and_off_track_statuses(): void
    {
        $this->assertSame(0, PublicTrackingService::resolveStepIndex('MASUK', []));
        $this->assertSame(1, PublicTrackingService::resolveStepIndex('MENUNGGU_REVIEW_ADMIN', []));
        $this->assertSame(2, PublicTrackingService::resolveStepIndex('MENUNGGU_PERSETUJUAN', []));
        $this->assertSame(3, PublicTrackingService::resolveStepIndex('MENUNGGU_SPAREPART', []));
        $this->assertSame(3, PublicTrackingService::resolveStepIndex('SELESAI', []));
        $this->assertSame(4, PublicTrackingService::resolveStepIndex('MENUNGGU_DIAMBIL', []));
        $this->assertSame(5, PublicTrackingService::resolveStepIndex('DIAMBIL', []));

        // Status di luar alur normal mengikuti tahap terjauh pada timeline
        $timeline = [
            ['status' => 'MASUK'],
            ['status' => 'DICEK'],
            ['status' => 'MENUNGGU_PERSETUJUAN'],
            ['status' => 'DITOLAK_PELANGGAN'],
        ];
        $this->assertSame(2, PublicTrackingService::resolveStepIndex('DITOLAK_PELANGGAN', $timeline));
    }
}
