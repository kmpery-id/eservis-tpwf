<?php

namespace Tests\Unit;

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
use App\Models\ServiceStatusHistory;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\PhotoStorage;
use App\Services\ProgressService;
use App\Services\ServiceStatusService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ProgressServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProgressService $progressService;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PhotoStorage::DISK);
        $this->progressService = app(ProgressService::class);
    }

    public function test_technician_progress_flow_saves_wait_duration_and_sets_completed_at_once(): void
    {
        $tech = User::factory()->teknisi()->create();
        $service = Service::factory()->create([
            'technician_id' => $tech->id,
            'status' => ServiceStatus::PROSES,
            'completed_at' => null,
        ]);

        // 1) PROSES -> MENUNGGU_SPAREPART dengan durasi & catatan
        $service = $this->progressService->updateStatus($service, $tech, [
            'status' => ServiceStatus::MENUNGGU_SPAREPART->value,
            'note' => 'Menunggu SSD SATA 512 GB dari pemasok',
            'duration_amount' => 2,
            'duration_unit' => 'DAY',
        ]);

        $this->assertSame(ServiceStatus::MENUNGGU_SPAREPART, $service->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::MENUNGGU_SPAREPART->value,
            'note' => 'Menunggu SSD SATA 512 GB dari pemasok',
            'duration_minutes' => 2880,
            'changed_by' => $tech->id,
        ]);

        // 2) MENUNGGU_SPAREPART -> PROSES (catatan bawaan)
        $service = $this->progressService->updateStatus($service, $tech, [
            'status' => ServiceStatus::PROSES->value,
            'note' => '',
        ]);

        $this->assertSame(ServiceStatus::PROSES, $service->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::PROSES->value,
            'note' => 'Status service diperbarui.',
            'changed_by' => $tech->id,
        ]);

        // 3) Tambah aktivitas WORK_PROGRESS lalu tandai SELESAI -> completed_at terisi
        ServiceActivity::factory()->for($service)->create([
            'activity_type' => ActivityType::WORK_PROGRESS,
            'note' => 'Pasang SSD dan install OS',
            'duration_minutes' => 120,
            'created_by' => $tech->id,
        ]);

        $service = $this->progressService->updateStatus($service, $tech, [
            'status' => ServiceStatus::SELESAI->value,
            'note' => 'Pengujian lulus semua.',
        ]);

        $this->assertSame(ServiceStatus::SELESAI, $service->status);
        $this->assertNotNull($service->completed_at);
        $firstCompletedAt = $service->completed_at->copy();

        // 4) Uji completed_at hanya diisi sekali oleh ServiceStatusService::transition
        $existingCompletedAt = Carbon::create(2026, 5, 1, 10, 0, 0, 'Asia/Makassar');
        $serviceWithCompleted = Service::factory()->create([
            'technician_id' => $tech->id,
            'status' => ServiceStatus::PROSES,
            'completed_at' => $existingCompletedAt,
        ]);
        ServiceActivity::factory()->for($serviceWithCompleted)->create([
            'activity_type' => ActivityType::WORK_PROGRESS,
            'created_by' => $tech->id,
        ]);

        $finished = $this->progressService->updateStatus($serviceWithCompleted, $tech, [
            'status' => ServiceStatus::SELESAI->value,
        ]);

        $this->assertTrue($finished->completed_at->equalTo($existingCompletedAt));
        $this->assertNotNull($firstCompletedAt);
    }

    public function test_technician_guards_enforce_every_exact_error_message(): void
    {
        $assigned = User::factory()->teknisi()->create();
        $otherTech = User::factory()->teknisi()->create();

        $service = Service::factory()->create([
            'technician_id' => $assigned->id,
            'status' => ServiceStatus::PROSES,
        ]);

        // Teknisi bukan penugasan -> 404
        try {
            $this->progressService->updateStatus($service, $otherTech, ['status' => ServiceStatus::PROSES->value]);
            $this->fail('Seharusnya 404 teknisi lain.');
        } catch (NotFoundHttpException $e) {
            $this->assertSame('Service tidak ditemukan atau bukan tugas Anda.', $e->getMessage());
        }

        // Status di luar PROSES/MENUNGGU_SPAREPART/SELESAI -> 403 pesan persis
        foreach ([ServiceStatus::DIBATALKAN, ServiceStatus::MENUNGGU_DIAMBIL, ServiceStatus::DIAMBIL, ServiceStatus::MASUK] as $forbidden) {
            try {
                $this->progressService->updateStatus($service, $assigned, ['status' => $forbidden->value]);
                $this->fail("Seharusnya 403 untuk {$forbidden->value}.");
            } catch (AuthorizationException $e) {
                $this->assertSame('Teknisi hanya boleh memperbarui progress pekerjaan.', $e->getMessage());
            }
        }

        // Tiket sudah SELESAI -> pesan persis
        $service->update(['status' => ServiceStatus::SELESAI]);
        try {
            $this->progressService->updateStatus($service, $assigned, ['status' => ServiceStatus::PROSES->value]);
            $this->fail('Seharusnya menolak tiket selesai.');
        } catch (ValidationException $e) {
            $this->assertSame('Tiket selesai tidak memiliki action teknis lanjutan.', $e->validator->errors()->first());
        }

        // Tiket terminal lainnya -> pesan persis
        foreach ([ServiceStatus::MENUNGGU_DIAMBIL, ServiceStatus::DIAMBIL, ServiceStatus::DIBATALKAN, ServiceStatus::DITOLAK_PELANGGAN] as $terminal) {
            $service->update(['status' => $terminal]);
            try {
                $this->progressService->updateStatus($service, $assigned, ['status' => ServiceStatus::PROSES->value]);
                $this->fail("Seharusnya menolak terminal {$terminal->value}.");
            } catch (ValidationException $e) {
                $this->assertSame('Status tiket yang sudah selesai atau ditutup tidak dapat diubah.', $e->validator->errors()->first());
            }
        }

        // Sebelum approval -> pesan persis
        foreach ([ServiceStatus::MASUK, ServiceStatus::DICEK, ServiceStatus::MENUNGGU_REVIEW_ADMIN, ServiceStatus::MENUNGGU_PERSETUJUAN] as $preApproval) {
            $service->update(['status' => $preApproval]);
            try {
                $this->progressService->updateStatus($service, $assigned, ['status' => ServiceStatus::PROSES->value]);
                $this->fail("Seharusnya menolak pre-approval {$preApproval->value}.");
            } catch (ValidationException $e) {
                $this->assertSame('Progress hanya dapat diperbarui setelah pelanggan menyetujui pengerjaan.', $e->validator->errors()->first());
            }
        }

        // MENUNGGU_SPAREPART dari status selain PROSES -> pesan persis
        $service->update(['status' => ServiceStatus::MENUNGGU_SPAREPART]);
        try {
            $this->progressService->updateStatus($service, $assigned, [
                'status' => ServiceStatus::MENUNGGU_SPAREPART->value,
                'note' => 'Alasan valid',
                'duration_amount' => 1,
                'duration_unit' => 'DAY',
            ]);
            $this->fail('Seharusnya menolak MENUNGGU_SPAREPART dari MENUNGGU_SPAREPART.');
        } catch (ValidationException $e) {
            $this->assertSame('Status Menunggu Komponen hanya dapat dipilih saat service sedang diproses.', $e->validator->errors()->first());
        }

        // MENUNGGU_SPAREPART tanpa durasi -> pesan persis
        $service->update(['status' => ServiceStatus::PROSES]);
        try {
            $this->progressService->updateStatus($service, $assigned, [
                'status' => ServiceStatus::MENUNGGU_SPAREPART->value,
                'note' => 'Menunggu keyboard',
            ]);
            $this->fail('Seharusnya menolak tanpa durasi.');
        } catch (ValidationException $e) {
            $this->assertSame('Durasi menunggu komponen wajib diisi.', $e->validator->errors()->first());
        }

        // MENUNGGU_SPAREPART catatan < 3 huruf
        try {
            $this->progressService->updateStatus($service, $assigned, [
                'status' => ServiceStatus::MENUNGGU_SPAREPART->value,
                'note' => 'ab',
                'duration_amount' => 2,
                'duration_unit' => 'HOUR',
            ]);
            $this->fail('Seharusnya menolak catatan < 3 huruf.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('note', $e->errors());
        }

        // SELESAI tanpa aktivitas WORK_PROGRESS (hanya INTAKE tidak cukup) -> pesan persis
        ServiceActivity::factory()->for($service)->create([
            'activity_type' => ActivityType::INTAKE,
            'created_by' => $assigned->id,
        ]);
        try {
            $this->progressService->updateStatus($service, $assigned, [
                'status' => ServiceStatus::SELESAI->value,
            ]);
            $this->fail('Seharusnya menolak SELESAI tanpa aktivitas WORK_PROGRESS.');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Tambahkan minimal satu Aktivitas Pengerjaan dengan foto sebelum menandai service selesai.',
                $e->validator->errors()->first(),
            );
        }
    }

    public function test_office_manual_status_rules_and_d15_restriction(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Owner']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Rudi Admin']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Budi Kepala']);

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::PROSES,
        ]);

        // Admin lain ditolak 403 pesan kepemilikan persis
        try {
            $this->progressService->updateStatus($service, $otherAdmin, ['status' => ServiceStatus::DIBATALKAN->value]);
            $this->fail('Seharusnya menolak admin lain.');
        } catch (AuthorizationException $e) {
            $this->assertSame(
                'Tiket ini ditangani Siti Owner. Hanya Siti Owner atau Kepala Toko yang dapat melanjutkan.',
                $e->getMessage(),
            );
        }

        // DIAMBIL tidak boleh lewat endpoint status -> pesan persis
        try {
            $this->progressService->updateStatus($service, $owner, ['status' => ServiceStatus::DIAMBIL->value]);
            $this->fail('Seharusnya menolak DIAMBIL.');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Gunakan action Serahkan Perangkat agar validasi pembayaran dan timestamp konsisten.',
                $e->validator->errors()->first(),
            );
        }

        // MENUNGGU_DIAMBIL dari non-SELESAI -> pesan persis
        try {
            $this->progressService->updateStatus($service, $owner, ['status' => ServiceStatus::MENUNGGU_DIAMBIL->value]);
            $this->fail('Seharusnya menolak MENUNGGU_DIAMBIL dari PROSES.');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Service hanya bisa ditandai siap diambil setelah pekerjaan teknis selesai.',
                $e->validator->errors()->first(),
            );
        }

        // Keputusan D-15: status liar MASUK/DICEK/MENUNGGU_REVIEW_ADMIN/MENUNGGU_PERSETUJUAN/PROSES/SELESAI/CLAIM_GARANSI oleh kantor ditolak
        foreach ([
            ServiceStatus::MASUK,
            ServiceStatus::DICEK,
            ServiceStatus::MENUNGGU_REVIEW_ADMIN,
            ServiceStatus::MENUNGGU_PERSETUJUAN,
            ServiceStatus::PROSES,
            ServiceStatus::SELESAI,
            ServiceStatus::CLAIM_GARANSI,
        ] as $wildStatus) {
            try {
                $this->progressService->updateStatus($service, $owner, ['status' => $wildStatus->value]);
                $this->fail("D-15 seharusnya menolak {$wildStatus->value}.");
            } catch (ValidationException $e) {
                $this->assertSame('Status tujuan tidak valid untuk perubahan manual.', $e->validator->errors()->first());
            }
        }

        // Peran kantor boleh MENUNGGU_SPAREPART dari PROSES (sesuai TSX side-actions)
        $waited = $this->progressService->updateStatus($service, $owner, [
            'status' => ServiceStatus::MENUNGGU_SPAREPART->value,
            'note' => 'Menunggu PSU dari distributor',
            'duration_amount' => 3,
            'duration_unit' => 'HOUR',
        ]);
        $this->assertSame(ServiceStatus::MENUNGGU_SPAREPART, $waited->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::MENUNGGU_SPAREPART->value,
            'duration_minutes' => 180,
        ]);

        // MENUNGGU_SPAREPART dari status selain PROSES ditolak
        try {
            $this->progressService->updateStatus($waited, $owner, [
                'status' => ServiceStatus::MENUNGGU_SPAREPART->value,
                'note' => 'Ulang tunggu',
                'duration_amount' => 1,
                'duration_unit' => 'DAY',
            ]);
            $this->fail('Seharusnya menolak MENUNGGU_SPAREPART saat bukan PROSES.');
        } catch (ValidationException $e) {
            $this->assertSame('Status Menunggu Komponen hanya dapat dipilih saat service sedang diproses.', $e->validator->errors()->first());
        }

        // Kepala Toko boleh DIBATALKAN dengan catatan bawaan
        $cancelled = $this->progressService->updateStatus($waited, $kepala, [
            'status' => ServiceStatus::DIBATALKAN->value,
        ]);
        $this->assertSame(ServiceStatus::DIBATALKAN, $cancelled->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::DIBATALKAN->value,
            'note' => 'Status service diperbarui.',
            'changed_by' => $kepala->id,
        ]);

        // Status terminal tidak dapat diubah
        try {
            $this->progressService->updateStatus($cancelled, $owner, ['status' => ServiceStatus::DITOLAK_PELANGGAN->value]);
            $this->fail('Seharusnya menolak tiket terminal.');
        } catch (ValidationException $e) {
            $this->assertSame('Status tiket yang sudah selesai atau ditutup tidak dapat diubah.', $e->validator->errors()->first());
        }

        // Peran kantor boleh MENUNGGU_DIAMBIL dari SELESAI lewat updateStatus, dan DITOLAK_PELANGGAN dari non-terminal
        $doneTicket = Service::factory()->create(['created_by' => $owner->id, 'status' => ServiceStatus::SELESAI]);
        $readyTicket = $this->progressService->updateStatus($doneTicket, $owner, ['status' => ServiceStatus::MENUNGGU_DIAMBIL->value]);
        $this->assertSame(ServiceStatus::MENUNGGU_DIAMBIL, $readyTicket->status);

        $activeTicket = Service::factory()->create(['created_by' => $owner->id, 'status' => ServiceStatus::MENUNGGU_PERSETUJUAN]);
        $rejectedTicket = $this->progressService->updateStatus($activeTicket, $owner, ['status' => ServiceStatus::DITOLAK_PELANGGAN->value, 'note' => 'Pelanggan batal di telepon']);
        $this->assertSame(ServiceStatus::DITOLAK_PELANGGAN, $rejectedTicket->status);
    }

    public function test_claim_garansi_status_transitions_and_guards(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Owner']);
        $otherAdmin = User::factory()->adminService()->create();
        $kepala = User::factory()->kepalaToko()->create();
        $tech = User::factory()->teknisi()->create();

        $claim = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => null,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'status' => ServiceStatus::CLAIM_GARANSI,
        ]);

        // Teknisi ditolak 403 pesan persis
        try {
            $this->progressService->updateStatus($claim, $tech, ['status' => ServiceStatus::SELESAI->value]);
            $this->fail('Seharusnya menolak teknisi pada claim garansi.');
        } catch (AuthorizationException $e) {
            $this->assertSame('Tiket claim garansi dilanjutkan oleh Admin Service atau Kepala Toko.', $e->getMessage());
        }

        // Admin lain ditolak 403
        try {
            $this->progressService->updateStatus($claim, $otherAdmin, ['status' => ServiceStatus::DIBATALKAN->value]);
            $this->fail('Seharusnya menolak admin lain.');
        } catch (AuthorizationException $e) {
            $this->assertSame(
                'Tiket ini ditangani Siti Owner. Hanya Siti Owner atau Kepala Toko yang dapat melanjutkan.',
                $e->getMessage(),
            );
        }

        // Target selain SELESAI/DIBATALKAN ditolak pesan persis
        foreach ([ServiceStatus::PROSES, ServiceStatus::DITOLAK_PELANGGAN, ServiceStatus::MENUNGGU_DIAMBIL] as $invalidTarget) {
            try {
                $this->progressService->updateStatus($claim, $owner, ['status' => $invalidTarget->value]);
                $this->fail("Seharusnya menolak target {$invalidTarget->value}.");
            } catch (ValidationException $e) {
                $this->assertSame('Tiket claim garansi hanya dapat ditandai selesai atau dibatalkan.', $e->validator->errors()->first());
            }
        }

        // SELESAI tanpa aktivitas WORK_PROGRESS ditolak pesan persis
        try {
            $this->progressService->updateStatus($claim, $owner, ['status' => ServiceStatus::SELESAI->value]);
            $this->fail('Seharusnya menolak SELESAI tanpa aktivitas claim.');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Catat minimal satu aktivitas claim garansi (mis. dikirim/kembali dari service center) sebelum menandai selesai.',
                $e->validator->errors()->first(),
            );
        }

        // Setelah ada aktivitas WORK_PROGRESS -> SELESAI dengan catatan bawaan
        ServiceActivity::factory()->for($claim)->create([
            'activity_type' => ActivityType::WORK_PROGRESS,
            'note' => 'Kembali dari service center',
            'created_by' => $owner->id,
        ]);

        $doneClaim = $this->progressService->updateStatus($claim, $kepala, [
            'status' => ServiceStatus::SELESAI->value,
        ]);
        $this->assertSame(ServiceStatus::SELESAI, $doneClaim->status);
        $this->assertNotNull($doneClaim->completed_at);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $claim->id,
            'status' => ServiceStatus::SELESAI->value,
            'note' => 'Perangkat kembali dari service center; claim garansi selesai.',
            'changed_by' => $kepala->id,
        ]);

        // Claim lain dibatalkan -> catatan bawaan
        $claim2 = Service::factory()->create([
            'created_by' => $owner->id,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'status' => ServiceStatus::CLAIM_GARANSI,
        ]);
        $cancelledClaim = $this->progressService->updateStatus($claim2, $owner, [
            'status' => ServiceStatus::DIBATALKAN->value,
        ]);
        $this->assertSame(ServiceStatus::DIBATALKAN, $cancelledClaim->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $claim2->id,
            'status' => ServiceStatus::DIBATALKAN->value,
            'note' => 'Tiket claim garansi dibatalkan.',
            'changed_by' => $owner->id,
        ]);
    }

    public function test_mark_ready_for_pickup_rules_and_stale_instance_protection(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Owner']);
        $otherAdmin = User::factory()->adminService()->create();
        $kepala = User::factory()->kepalaToko()->create();
        $tech = User::factory()->teknisi()->create();

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::PROSES,
        ]);

        // Teknisi & Admin lain ditolak 403
        try {
            $this->progressService->markReadyForPickup($service, $tech);
            $this->fail('Seharusnya menolak teknisi.');
        } catch (AuthorizationException $e) {
            $this->assertSame('Akses tidak diizinkan.', $e->getMessage());
        }

        try {
            $this->progressService->markReadyForPickup($service, $otherAdmin);
            $this->fail('Seharusnya menolak admin lain.');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('Tiket ini ditangani Siti Owner.', $e->getMessage());
        }

        // Status bukan SELESAI -> pesan persis
        try {
            $this->progressService->markReadyForPickup($service, $owner);
            $this->fail('Seharusnya menolak status PROSES.');
        } catch (ValidationException $e) {
            $this->assertSame('Service hanya dapat ditandai siap diambil setelah status SELESAI.', $e->validator->errors()->first());
        }

        // Status SELESAI -> MENUNGGU_DIAMBIL + riwayat persis
        $service->update(['status' => ServiceStatus::SELESAI]);
        $staleDone = Service::query()->findOrFail($service->id);

        $ready = $this->progressService->markReadyForPickup($service, $kepala);
        $this->assertSame(ServiceStatus::MENUNGGU_DIAMBIL, $ready->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::MENUNGGU_DIAMBIL->value,
            'note' => 'Perangkat siap diambil pelanggan.',
            'changed_by' => $kepala->id,
        ]);

        // Instance basi yang masih memegang status SELESAI ditolak dalam transaksi terkunci
        try {
            $this->progressService->markReadyForPickup($staleDone, $owner);
            $this->fail('Instance basi seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('Service hanya dapat ditandai siap diambil setelah status SELESAI.', $e->validator->errors()->first());
        }
    }

    public function test_pickup_enforces_status_payment_photos_handover_post_diambil_locks_and_stale_instances(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Owner']);
        $otherAdmin = User::factory()->adminService()->create();
        $kepala = User::factory()->kepalaToko()->create();
        $tech = User::factory()->teknisi()->create();

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::SELESAI,
            'estimated_cost' => 0,
        ]);

        // 1) Status bukan MENUNGGU_DIAMBIL -> ditolak
        try {
            $this->progressService->pickup($service, $owner, null, [UploadedFile::fake()->image('h1.jpg')]);
            $this->fail('Seharusnya menolak status SELESAI.');
        } catch (ValidationException $e) {
            $this->assertSame('Perangkat hanya dapat diserahkan dari status MENUNGGU_DIAMBIL.', $e->validator->errors()->first());
        }

        // 2) Biaya jasa > 0 dan belum lunas (BELUM_BAYAR & SEBAGIAN) -> ditolak
        $service->update(['status' => ServiceStatus::MENUNGGU_DIAMBIL]);
        ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Ganti LCD',
            'qty' => 1,
            'unit_price' => 200000,
            'subtotal' => 200000,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);

        // Belum bayar
        try {
            $this->progressService->pickup($service, $owner, null, [UploadedFile::fake()->image('h2.jpg')]);
            $this->fail('Seharusnya menolak belum lunas.');
        } catch (ValidationException $e) {
            $this->assertSame('Perangkat belum dapat diserahkan karena pembayaran jasa belum lunas.', $e->validator->errors()->first());
        }

        // Bayar sebagian -> tetap ditolak
        Payment::factory()->for($service)->create([
            'amount' => 100000,
            'payment_type' => PaymentType::DP,
            'payment_method' => PaymentMethod::CASH,
            'received_by' => $owner->id,
        ]);
        try {
            $this->progressService->pickup($service, $owner, null, [UploadedFile::fake()->image('h3.jpg')]);
            $this->fail('Seharusnya menolak bayar sebagian.');
        } catch (ValidationException $e) {
            $this->assertSame('Perangkat belum dapat diserahkan karena pembayaran jasa belum lunas.', $e->validator->errors()->first());
        }

        // Admin lain & Teknisi ditolak 403
        try {
            $this->progressService->pickup($service, $otherAdmin, null, [UploadedFile::fake()->image('h4.jpg')]);
            $this->fail('Seharusnya menolak admin lain.');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('Tiket ini ditangani Siti Owner.', $e->getMessage());
        }
        try {
            $this->progressService->pickup($service, $tech, null, [UploadedFile::fake()->image('h5.jpg')]);
            $this->fail('Seharusnya menolak teknisi.');
        } catch (AuthorizationException $e) {
            $this->assertSame('Akses tidak diizinkan.', $e->getMessage());
        }

        // 3) Lunas -> foto 0 ditolak
        Payment::factory()->for($service)->create([
            'amount' => 100000,
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'payment_method' => PaymentMethod::QRIS,
            'received_by' => $owner->id,
        ]);

        try {
            $this->progressService->pickup($service, $owner, null, []);
            $this->fail('Seharusnya menolak 0 foto.');
        } catch (ValidationException $e) {
            $this->assertSame('Minimal satu foto wajib diunggah.', $e->validator->errors()->first());
        }

        // 4) Uji instance basi yang masih membawa eager-loaded LUNAS padahal di DB baru saja di-REFUND -> ditolak dalam kunci!
        $staleLoadedLunas = Service::query()->with(['items', 'payments'])->findOrFail($service->id);
        Payment::factory()->for($service)->create([
            'amount' => 50000,
            'payment_type' => PaymentType::REFUND,
            'payment_method' => PaymentMethod::CASH,
            'received_by' => $owner->id,
        ]);
        try {
            $this->progressService->pickup($staleLoadedLunas, $owner, null, [UploadedFile::fake()->image('h-refund.jpg')]);
            $this->fail('Seharusnya menghitung ulang pembayaran dalam transaksi terkunci.');
        } catch (ValidationException $e) {
            $this->assertSame('Perangkat belum dapat diserahkan karena pembayaran jasa belum lunas.', $e->validator->errors()->first());
        }

        // Lunasi kembali 50.000 lalu serahkan dengan catatan bawaan -> DIAMBIL + picked_up_at + HANDOVER + foto
        Payment::factory()->for($service)->create([
            'amount' => 50000,
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'payment_method' => PaymentMethod::CASH,
            'received_by' => $owner->id,
        ]);

        $staleReady = Service::query()->findOrFail($service->id);
        $pickedUp = $this->progressService->pickup($service, $kepala, null, [UploadedFile::fake()->image('bukti-serah.jpg')]);

        $this->assertSame(ServiceStatus::DIAMBIL, $pickedUp->status);
        $this->assertNotNull($pickedUp->picked_up_at);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::DIAMBIL->value,
            'note' => 'Perangkat telah diserahkan kepada pelanggan.',
            'changed_by' => $kepala->id,
        ]);

        $handover = ServiceActivity::query()
            ->where('service_id', $service->id)
            ->where('activity_type', ActivityType::HANDOVER)
            ->with('photos')
            ->firstOrFail();

        $this->assertSame('Foto bukti penyerahan perangkat kepada pelanggan.', $handover->note);
        $this->assertCount(1, $handover->photos);
        Storage::disk(PhotoStorage::DISK)->assertExists(PhotoStorage::DIRECTORY.'/'.$handover->photos->first()->stored_name);

        // 5) Ulangi serah terima memakai instance basi (masih MENUNGGU_DIAMBIL) -> ditolak dalam kunci!
        try {
            $this->progressService->pickup($staleReady, $owner, 'Ulangi', [UploadedFile::fake()->image('ulang.jpg')]);
            $this->fail('Ulangi serah terima pada instance basi seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('Perangkat hanya dapat diserahkan dari status MENUNGGU_DIAMBIL.', $e->validator->errors()->first());
        }

        // 6) Setelah DIAMBIL: tidak bisa bayar & tidak bisa ubah status
        $paymentService = app(PaymentService::class);
        try {
            $paymentService->record($pickedUp, $owner, [
                'amount' => 10000,
                'payment_type' => PaymentType::REFUND->value,
                'payment_method' => PaymentMethod::CASH->value,
            ]);
            $this->fail('Pembayaran setelah DIAMBIL seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('Service yang sudah diambil tidak dapat ditambah pembayaran baru.', $e->validator->errors()->first());
        }

        try {
            $this->progressService->updateStatus($pickedUp, $owner, ['status' => ServiceStatus::DIBATALKAN->value]);
            $this->fail('Perubahan status setelah DIAMBIL seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('Status tiket yang sudah selesai atau ditutup tidak dapat diubah.', $e->validator->errors()->first());
        }

        // 7) Tiket nol biaya (Claim Garansi / tanpa biaya jasa) boleh diserahkan langsung dengan foto
        $zeroCost = Service::factory()->create([
            'created_by' => $owner->id,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'status' => ServiceStatus::MENUNGGU_DIAMBIL,
            'estimated_cost' => 0,
        ]);

        $zeroPicked = $this->progressService->pickup($zeroCost, $owner, 'Diserahkan ke pemilik langsung', [
            UploadedFile::fake()->image('garansi-handover.png'),
        ]);
        $this->assertSame(ServiceStatus::DIAMBIL, $zeroPicked->status);
        $this->assertNotNull($zeroPicked->picked_up_at);
        $this->assertDatabaseHas('service_activities', [
            'service_id' => $zeroCost->id,
            'activity_type' => ActivityType::HANDOVER->value,
            'note' => 'Diserahkan ke pemilik langsung',
        ]);
    }

    public function test_pickup_cleans_up_photo_files_when_transaction_fails(): void
    {
        $owner = User::factory()->adminService()->create();
        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::MENUNGGU_DIAMBIL,
            'estimated_cost' => 0,
        ]);

        $failingStatusService = new class extends ServiceStatusService
        {
            public function transition(
                Service $service,
                ServiceStatus $toStatus,
                ?string $note,
                User $actor,
                ?int $durationMinutes = null,
                array $attributes = [],
            ): Service {
                throw new RuntimeException('Simulasi gagal transisi pickup.');
            }
        };

        $progressService = new ProgressService($failingStatusService, new PhotoStorage);

        try {
            $progressService->pickup($service, $owner, 'Catatan', [UploadedFile::fake()->image('fail-handover.jpg')]);
            $this->fail('RuntimeException seharusnya dilempar.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulasi gagal transisi pickup.', $e->getMessage());
        }

        $this->assertSame(ServiceStatus::MENUNGGU_DIAMBIL, $service->refresh()->status);
        $this->assertSame(0, ServiceActivity::query()->count());
        $this->assertSame(0, ServiceActivityPhoto::query()->count());
        $this->assertSame(0, ServiceStatusHistory::query()->count());
        $this->assertSame([], Storage::disk(PhotoStorage::DISK)->files(PhotoStorage::DIRECTORY));
    }
}
