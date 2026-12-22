<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\ServiceActivityPhoto;
use App\Models\ServiceItem;
use App\Models\User;
use App\Services\PhotoStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProgressAndHandoverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake(PhotoStorage::DISK);
    }

    public function test_route_authorization_blocks_guests_other_admins_and_wrong_roles(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Owner']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Rudi Admin']);
        $assignedTech = User::factory()->teknisi()->create();
        $otherTech = User::factory()->teknisi()->create();

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $assignedTech->id,
            'status' => ServiceStatus::PROSES,
        ]);

        $claim = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => null,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'status' => ServiceStatus::CLAIM_GARANSI,
        ]);

        // 1) Tamu -> /login
        $this->post(route('services.activities.store', $service))->assertRedirect('/login');
        $this->post(route('services.status.update', $service))->assertRedirect('/login');
        $this->post(route('services.ready-for-pickup', $service))->assertRedirect('/login');
        $this->post(route('services.pickup', $service))->assertRedirect('/login');

        // 2) Teknisi pada rute office-only -> /dashboard
        $this->actingAsActiveUser($assignedTech);
        $this->post(route('services.ready-for-pickup', $service))->assertRedirect('/dashboard');
        $this->post(route('services.pickup', $service))->assertRedirect('/dashboard');

        // Teknisi pada status tiket claim -> 403 pesan persis
        $claimStatusResp = $this->post(route('services.status.update', $claim), [
            'status' => ServiceStatus::SELESAI->value,
        ]);
        $claimStatusResp->assertForbidden();
        $this->assertSame(
            'Tiket claim garansi dilanjutkan oleh Admin Service atau Kepala Toko.',
            $claimStatusResp->exception?->getMessage(),
        );

        // Teknisi pada aktivitas tiket claim -> 403
        $this->post(route('services.activities.store', $claim), [
            'note' => 'Aktivitas liar',
            'duration_amount' => 1,
            'duration_unit' => 'HOUR',
            'photos' => [UploadedFile::fake()->image('a.jpg')],
        ])->assertForbidden();

        // 3) Teknisi bukan penugasan -> 404 pesan persis
        $this->actingAsActiveUser($otherTech);
        $r1 = $this->post(route('services.activities.store', $service), [
            'note' => 'Bukan tugas',
            'duration_amount' => 1,
            'duration_unit' => 'HOUR',
            'photos' => [UploadedFile::fake()->image('b.jpg')],
        ]);
        $r1->assertNotFound();
        $this->assertSame('Service tidak ditemukan atau bukan tugas Anda.', $r1->exception?->getMessage());

        $r2 = $this->post(route('services.status.update', $service), [
            'status' => ServiceStatus::PROSES->value,
        ]);
        $r2->assertNotFound();
        $this->assertSame('Service tidak ditemukan atau bukan tugas Anda.', $r2->exception?->getMessage());

        // 4) Admin pemilik pada aktivitas tiket non-claim -> 403
        $this->actingAsActiveUser($owner);
        $this->post(route('services.activities.store', $service), [
            'note' => 'Admin coba isi aktivitas teknisi',
            'duration_amount' => 1,
            'duration_unit' => 'HOUR',
            'photos' => [UploadedFile::fake()->image('c.jpg')],
        ])->assertForbidden();

        // 5) Admin lain -> 403 pesan kepemilikan persis di semua aksi kantor
        $this->actingAsActiveUser($otherAdmin);
        $expectedOwnerMsg = 'Tiket ini ditangani Siti Owner. Hanya Siti Owner atau Kepala Toko yang dapat melanjutkan.';

        foreach ([
            $this->post(route('services.status.update', $service), ['status' => ServiceStatus::DIBATALKAN->value]),
            $this->post(route('services.ready-for-pickup', $service)),
            $this->post(route('services.pickup', $service), ['photos' => [UploadedFile::fake()->image('d.jpg')]]),
            $this->post(route('services.activities.store', $claim), [
                'note' => 'Admin lain coba claim',
                'duration_amount' => 1,
                'duration_unit' => 'DAY',
                'photos' => [UploadedFile::fake()->image('e.jpg')],
            ]),
        ] as $resp) {
            $resp->assertForbidden();
            $this->assertSame($expectedOwnerMsg, $resp->exception?->getMessage());
        }
    }

    public function test_full_http_progress_activity_ready_and_handover_flow_with_back_preservation(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Owner']);
        $tech = User::factory()->teknisi()->create(['name' => 'Andi Teknisi']);

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::PROSES,
            'estimated_cost' => 0,
        ]);
        ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Servis Motherboard',
            'qty' => 1,
            'unit_price' => 300000,
            'subtotal' => 300000,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);

        // 1) Teknisi mencatat aktivitas pengerjaan dengan foto (form multipart biasa, tanpa JS)
        $this->actingAsActiveUser($tech);
        $this->post(route('services.activities.store', $service), [
            'note' => 'Ganti MOSFET jalur 19V dan uji daya',
            'duration_amount' => 2,
            'duration_unit' => 'HOUR',
            'photos' => [UploadedFile::fake()->image('mosfet.jpg')],
            'back' => '/services?status=PROSES',
        ])
            ->assertRedirect(route('services.show', ['service' => $service, 'back' => '/services?status=PROSES']))
            ->assertSessionHas('status', 'Aktivitas berhasil ditambahkan.');

        $workPhoto = ServiceActivityPhoto::query()->firstOrFail();

        // Aktivitas & foto langsung tampil di panel Aktivitas dan timeline
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Ganti MOSFET jalur 19V dan uji daya')
            ->assertSee('Durasi 2 jam')
            ->assertSee('Aktivitas pengerjaan: Ganti MOSFET jalur 19V dan uji daya · Durasi: 2 jam.')
            ->assertSee(route('photos.show', $workPhoto->public_token), false);

        // 2) Teknisi memindahkan ke Menunggu Komponen lalu Lanjutkan Pengerjaan lalu Tandai Selesai
        $this->post(route('services.status.update', $service), [
            'status' => ServiceStatus::MENUNGGU_SPAREPART->value,
            'note' => 'Menunggu kapasitor SMD',
            'duration_amount' => 1,
            'duration_unit' => 'DAY',
            '_status_modal' => 'component_wait',
        ])->assertRedirect(route('services.show', $service));
        $this->assertSame(ServiceStatus::MENUNGGU_SPAREPART, $service->refresh()->status);

        $this->post(route('services.status.update', $service), [
            'status' => ServiceStatus::PROSES->value,
            'note' => 'Kapasitor tiba, lanjut solder',
        ])->assertRedirect(route('services.show', $service));
        $this->assertSame(ServiceStatus::PROSES, $service->refresh()->status);

        $this->post(route('services.status.update', $service), [
            'status' => ServiceStatus::SELESAI->value,
            'note' => 'Laptop menyala normal',
        ])->assertRedirect(route('services.show', $service));
        $this->assertSame(ServiceStatus::SELESAI, $service->refresh()->status);
        $this->assertNotNull($service->completed_at);

        // 3) Admin menandai Siap Diambil
        $this->actingAsActiveUser($owner);
        $this->post(route('services.ready-for-pickup', $service))
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHas('status', 'Perangkat ditandai siap diambil.');
        $this->assertSame(ServiceStatus::MENUNGGU_DIAMBIL, $service->refresh()->status);

        // 4) Serah terima sebelum lunas ditolak + pesan persis
        $this->from(route('services.show', $service))
            ->post(route('services.pickup', $service), [
                'note' => 'Coba serahkan belum lunas',
                'photos' => [UploadedFile::fake()->image('belum-lunas.jpg')],
            ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHasErrorsIn('pickup', [
                'pickup' => 'Perangkat belum dapat diserahkan karena pembayaran jasa belum lunas.',
            ]);

        // 5) Lunasi pembayaran lalu serahkan perangkat dengan foto bukti
        Payment::factory()->for($service)->create([
            'amount' => 300000,
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'payment_method' => PaymentMethod::TRANSFER,
            'received_by' => $owner->id,
        ]);

        $this->post(route('services.pickup', $service), [
            'note' => 'Diterima langsung oleh pelanggan',
            'photos' => [UploadedFile::fake()->image('serah-terima.png')],
        ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHas('status', 'Perangkat berhasil diserahkan kepada pelanggan.');

        $service->refresh();
        $this->assertSame(ServiceStatus::DIAMBIL, $service->status);
        $this->assertNotNull($service->picked_up_at);

        $handover = ServiceActivity::query()
            ->where('service_id', $service->id)
            ->where('activity_type', ActivityType::HANDOVER)
            ->with('photos')
            ->firstOrFail();

        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Perangkat telah diserahkan kepada pelanggan.')
            ->assertSee(route('photos.show', $handover->photos->first()->public_token), false);

        // 6) Setelah DIAMBIL: pembayaran dan ubah status ditolak
        $this->from(route('services.show', $service))
            ->post(route('services.payments.store', $service), [
                'amount' => 50000,
                'payment_type' => PaymentType::REFUND->value,
                'payment_method' => PaymentMethod::CASH->value,
            ])
            ->assertSessionHasErrorsIn('payment', [
                'payment' => 'Service yang sudah diambil tidak dapat ditambah pembayaran baru.',
            ]);

        $this->from(route('services.show', $service))
            ->post(route('services.status.update', $service), [
                'status' => ServiceStatus::DIBATALKAN->value,
            ])
            ->assertSessionHasErrorsIn('status', [
                'status' => 'Status tiket yang sudah selesai atau ditutup tidak dapat diubah.',
            ]);
    }

    public function test_claim_garansi_http_end_to_end_flow(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Owner']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Budi Kepala']);

        $claim = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => null,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'status' => ServiceStatus::CLAIM_GARANSI,
            'estimated_cost' => 0,
        ]);

        // Admin pemilik mencatat aktivitas claim
        $this->actingAsActiveUser($owner);
        $this->post(route('services.activities.store', $claim), [
            'note' => 'Unit diterima kembali dari service center resmi',
            'duration_amount' => 5,
            'duration_unit' => 'DAY',
            'photos' => [UploadedFile::fake()->image('claim-done.jpg')],
        ])->assertRedirect(route('services.show', $claim));

        // Kepala Toko menandai selesai -> siap diambil -> serah terima tanpa biaya
        $this->actingAsActiveUser($kepala);
        $this->post(route('services.status.update', $claim), [
            'status' => ServiceStatus::SELESAI->value,
        ])->assertRedirect(route('services.show', $claim));
        $this->assertSame(ServiceStatus::SELESAI, $claim->refresh()->status);

        $this->post(route('services.ready-for-pickup', $claim))
            ->assertRedirect(route('services.show', $claim));
        $this->assertSame(ServiceStatus::MENUNGGU_DIAMBIL, $claim->refresh()->status);

        $this->post(route('services.pickup', $claim), [
            'photos' => [UploadedFile::fake()->image('claim-handover.jpg')],
        ])->assertRedirect(route('services.show', $claim));

        $claim->refresh();
        $this->assertSame(ServiceStatus::DIAMBIL, $claim->status);
        $this->assertNotNull($claim->picked_up_at);
    }

    public function test_view_matrix_buttons_hints_no_js_modals_and_shared_photo_uploader(): void
    {
        $owner = User::factory()->adminService()->create();
        $otherAdmin = User::factory()->adminService()->create();
        $kepala = User::factory()->kepalaToko()->create();
        $tech = User::factory()->teknisi()->create();
        $otherTech = User::factory()->teknisi()->create();

        // 1) Shared PhotoUploader dipakai ulang pada halaman intake (/services/new)
        $this->actingAsActiveUser($owner);
        $this->get('/services/new')
            ->assertOk()
            ->assertSee('x-data="photoUploader(', false)
            ->assertSee('id="intake-photo-picker"', false);

        // 2) PROSES tanpa aktivitas:
        //    - Teknisi ditugaskan: Menunggu Komponen, Tandai Selesai (disabled) + hint, Tambah Aktivitas, input catatan progress
        //    - Teknisi lain: Mode lihat saja, tanpa tombol
        //    - Admin pemilik: Perbarui Status (Dibatalkan & Ditolak Pelanggan) + Menunggu Komponen, tanpa Tambah Aktivitas
        //    - Admin lain: tanpa blok Perbarui Status
        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::PROSES,
            'estimated_cost' => 0,
        ]);

        $this->actingAsActiveUser($tech);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Menunggu Komponen')
            ->assertSee('Tandai Selesai')
            ->assertSee('Tambahkan minimal satu aktivitas dengan foto sebelum menandai selesai.')
            ->assertSee('Catatan progress optional')
            ->assertSee('Tambah Aktivitas')
            ->assertSee('id="work-activity-photo-picker"', false)
            ->assertSee('x-data="photoUploader(', false)
            ->assertDontSee('Lanjutkan Pengerjaan')
            ->assertDontSee('Perbarui Status');

        // Mode tanpa JS: ?modal=activity dan ?modal=component-wait membuka modal
        $this->get(route('services.show', ['service' => $service, 'modal' => 'activity']))
            ->assertOk()
            ->assertSee('id="activity-modal"', false)
            ->assertSee('initialOpen: true', false);

        $this->get(route('services.show', ['service' => $service, 'modal' => 'component-wait']))
            ->assertOk()
            ->assertSee('id="component-wait-modal"', false)
            ->assertSee('initialOpen: true', false);

        // Teknisi lain tidak melihat tombol aksi
        $this->actingAsActiveUser($otherTech);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Mode lihat saja.')
            ->assertDontSee('Tambah Aktivitas')
            ->assertDontSee('Menunggu Komponen')
            ->assertDontSee('Tandai Selesai');

        // Admin pemilik di PROSES melihat Perbarui Status + Action administratif + Menunggu Komponen
        $this->actingAsActiveUser($owner);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Perbarui Status')
            ->assertSee('Action administratif')
            ->assertSee('value="DIBATALKAN"', false)
            ->assertSee('value="DITOLAK_PELANGGAN"', false)
            ->assertSee('Menunggu Komponen')
            ->assertDontSee('Tindak Lanjut');

        // Admin lain tidak melihat blok Perbarui Status maupun Menunggu Komponen
        $this->actingAsActiveUser($otherAdmin);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertDontSee('Perbarui Status')
            ->assertDontSee('Menunggu Komponen');

        // 3) PROSES dengan >=1 aktivitas -> hint hilang, tombol Tandai Selesai aktif (submit)
        ServiceActivity::factory()->for($service)->create([
            'activity_type' => ActivityType::WORK_PROGRESS,
            'note' => 'Aktivitas satu',
            'created_by' => $tech->id,
        ]);

        $this->actingAsActiveUser($tech);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('value="SELESAI"', false)
            ->assertDontSee('Tambahkan minimal satu aktivitas dengan foto sebelum menandai selesai.');

        // 4) MENUNGGU_SPAREPART -> Teknisi melihat Lanjutkan Pengerjaan & Tambah Aktivitas
        $service->update(['status' => ServiceStatus::MENUNGGU_SPAREPART]);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Lanjutkan Pengerjaan')
            ->assertSee('Tambah Aktivitas')
            ->assertDontSee('Tandai Selesai');

        // 5) SELESAI -> Admin melihat judul "Tindak Lanjut" & tombol "Tandai Siap Diambil" (tanpa Perbarui Status)
        $service->update(['status' => ServiceStatus::SELESAI]);
        $this->actingAsActiveUser($owner);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Tindak Lanjut')
            ->assertSee('Tandai Siap Diambil')
            ->assertDontSee('Perbarui Status');

        // 6) MENUNGGU_DIAMBIL belum lunas -> Serahkan Perangkat nonaktif + hint sisa tagihan
        $service->update(['status' => ServiceStatus::MENUNGGU_DIAMBIL]);
        ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 150000,
            'subtotal' => 150000,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);

        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Tindak Lanjut')
            ->assertSee('Serahkan Perangkat')
            ->assertSee('Sisa tagihan Rp 150.000. Lunasi dulu sebelum menyerahkan perangkat.')
            ->assertDontSee('Tanpa biaya, perangkat dapat langsung diserahkan.');

        // 7) MENUNGGU_DIAMBIL setelah lunas -> tombol aktif + ?modal=pickup membuka modal dengan shared uploader
        Payment::factory()->for($service)->create([
            'amount' => 150000,
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'payment_method' => PaymentMethod::CASH,
            'received_by' => $owner->id,
        ]);

        $this->get(route('services.show', ['service' => $service, 'modal' => 'pickup']))
            ->assertOk()
            ->assertSee('id="pickup-modal"', false)
            ->assertSee('id="handover-photo-picker"', false)
            ->assertSee('x-data="photoUploader(', false)
            ->assertSee('initialOpen: true', false)
            ->assertDontSee('Lunasi dulu sebelum menyerahkan perangkat.');

        // 8) MENUNGGU_DIAMBIL tanpa biaya -> hint "Tanpa biaya, perangkat dapat langsung diserahkan."
        $zeroTicket = Service::factory()->create([
            'created_by' => $owner->id,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'status' => ServiceStatus::MENUNGGU_DIAMBIL,
            'estimated_cost' => 0,
        ]);

        $this->actingAsActiveUser($kepala);
        $this->get(route('services.show', $zeroTicket))
            ->assertOk()
            ->assertSee('Tanpa biaya, perangkat dapat langsung diserahkan.')
            ->assertSee('Serahkan Perangkat');

        // 9) CLAIM_GARANSI -> Perbarui Status hanya DIBATALKAN (tanpa DITOLAK_PELANGGAN) + Tambah Aktivitas Claim + Tandai Selesai (kembali dari service center)
        $claimTicket = Service::factory()->create([
            'created_by' => $owner->id,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'status' => ServiceStatus::CLAIM_GARANSI,
        ]);

        $this->actingAsActiveUser($owner);
        $this->get(route('services.show', $claimTicket))
            ->assertOk()
            ->assertSee('Perbarui Status')
            ->assertSee('value="DIBATALKAN"', false)
            ->assertDontSee('value="DITOLAK_PELANGGAN"', false)
            ->assertSee('Tambah Aktivitas Claim')
            ->assertSee('Tandai Selesai (kembali dari service center)')
            ->assertSee('Tambah Aktivitas');

        // 10) DIAMBIL -> blok Perbarui Status & Tindak Lanjut hilang total
        $service->update(['status' => ServiceStatus::DIAMBIL]);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertDontSee('Perbarui Status')
            ->assertDontSee('Tindak Lanjut')
            ->assertDontSee('Serahkan Perangkat');
    }
}
