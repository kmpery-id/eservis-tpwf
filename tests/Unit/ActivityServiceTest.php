<?php

namespace Tests\Unit;

use App\Enums\ActivityType;
use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\ServiceActivityPhoto;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\PhotoStorage;
use App\Services\ServiceStatusService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ActivityServiceTest extends TestCase
{
    use RefreshDatabase;

    private ActivityService $activityService;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PhotoStorage::DISK);
        $this->activityService = app(ActivityService::class);
    }

    public function test_assigned_technician_can_add_work_activity_on_proses_and_menunggu_sparepart(): void
    {
        $owner = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::PROSES,
            'updated_at' => now()->subHours(2),
        ]);

        $beforeUpdatedAt = $service->updated_at->copy();

        $activity1 = $this->activityService->add(
            service: $service,
            actor: $tech,
            data: [
                'note' => 'Membersihkan kipas dan mengganti thermal paste',
                'duration_amount' => 90,
                'duration_unit' => 'MINUTE',
            ],
            photos: [
                UploadedFile::fake()->image('proses-1.jpg'),
                UploadedFile::fake()->image('proses-2.png'),
            ],
        );

        $this->assertSame(ActivityType::WORK_PROGRESS, $activity1->activity_type);
        $this->assertSame(90, $activity1->duration_minutes);
        $this->assertSame($tech->id, $activity1->created_by);
        $this->assertCount(2, $activity1->photos);

        foreach ($activity1->photos as $photo) {
            Storage::disk(PhotoStorage::DISK)->assertExists(PhotoStorage::DIRECTORY.'/'.$photo->stored_name);
        }

        $service->refresh();
        $this->assertSame(ServiceStatus::PROSES, $service->status);
        $this->assertTrue($service->updated_at->greaterThan($beforeUpdatedAt));

        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::PROSES->value,
            'note' => 'Aktivitas pengerjaan: Membersihkan kipas dan mengganti thermal paste · Durasi: 1 jam 30 menit.',
            'duration_minutes' => null,
            'changed_by' => $tech->id,
        ]);

        // Juga diperbolehkan saat MENUNGGU_SPAREPART
        $service->update(['status' => ServiceStatus::MENUNGGU_SPAREPART]);

        $activity2 = $this->activityService->add(
            service: $service,
            actor: $tech,
            data: [
                'note' => 'Pengujian sementara sebelum komponen tiba',
                'duration_amount' => 2,
                'duration_unit' => 'HOUR',
            ],
            photos: [UploadedFile::fake()->image('tunggu-1.webp')],
        );

        $this->assertSame(120, $activity2->duration_minutes);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::MENUNGGU_SPAREPART->value,
            'note' => 'Aktivitas pengerjaan: Pengujian sementara sebelum komponen tiba · Durasi: 2 jam.',
            'changed_by' => $tech->id,
        ]);
    }

    public function test_format_duration_minutes_supports_all_four_formats(): void
    {
        $this->assertSame('45 menit', ActivityService::formatDurationMinutes(45));
        $this->assertSame('2 jam', ActivityService::formatDurationMinutes(120));
        $this->assertSame('2 jam 30 menit', ActivityService::formatDurationMinutes(150));
        $this->assertSame('2 hari', ActivityService::formatDurationMinutes(2880));
        $this->assertSame('1 hari', ActivityService::formatDurationMinutes(1440));
    }

    public function test_rejects_wrong_status_unassigned_technician_and_non_technician_on_normal_ticket(): void
    {
        $owner = User::factory()->adminService()->create();
        $kepala = User::factory()->kepalaToko()->create();
        $assigned = User::factory()->teknisi()->create();
        $otherTech = User::factory()->teknisi()->create();

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $assigned->id,
            'status' => ServiceStatus::PROSES,
        ]);

        $validData = ['note' => 'Pengerjaan valid', 'duration_amount' => 1, 'duration_unit' => 'HOUR'];
        $validPhoto = [UploadedFile::fake()->image('ok.jpg')];

        // Non-teknisi ditolak 403
        foreach ([$owner, $kepala] as $officeUser) {
            try {
                $this->activityService->add($service, $officeUser, $validData, $validPhoto);
                $this->fail('Seharusnya menolak peran non-teknisi.');
            } catch (AuthorizationException $e) {
                $this->assertSame('Akses tidak diizinkan.', $e->getMessage());
            }
        }

        // Teknisi bukan penugasan ditolak 404 pesan persis
        try {
            $this->activityService->add($service, $otherTech, $validData, $validPhoto);
            $this->fail('Seharusnya menolak teknisi lain.');
        } catch (NotFoundHttpException $e) {
            $this->assertSame('Service tidak ditemukan atau bukan tugas Anda.', $e->getMessage());
        }

        // Semua status selain PROSES dan MENUNGGU_SPAREPART ditolak pesan persis
        $disallowed = [
            ServiceStatus::MASUK,
            ServiceStatus::DICEK,
            ServiceStatus::MENUNGGU_REVIEW_ADMIN,
            ServiceStatus::MENUNGGU_PERSETUJUAN,
            ServiceStatus::SELESAI,
            ServiceStatus::MENUNGGU_DIAMBIL,
            ServiceStatus::DIAMBIL,
            ServiceStatus::DITOLAK_PELANGGAN,
            ServiceStatus::DIBATALKAN,
        ];

        foreach ($disallowed as $status) {
            $service->update(['status' => $status]);
            try {
                $this->activityService->add($service, $assigned, $validData, $validPhoto);
                $this->fail("Seharusnya menolak status {$status->value}.");
            } catch (ValidationException $e) {
                $this->assertSame(
                    'Aktivitas pengerjaan hanya dapat ditambahkan saat service sedang diproses.',
                    $e->validator->errors()->first(),
                );
            }
        }

        $this->assertSame(0, ServiceActivity::query()->count());
        $this->assertSame([], Storage::disk(PhotoStorage::DISK)->files(PhotoStorage::DIRECTORY));
    }

    public function test_claim_garansi_activity_rules_and_authorization(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Owner']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Rudi Admin']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Budi Kepala']);
        $tech = User::factory()->teknisi()->create();

        $claim = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => null,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'status' => ServiceStatus::CLAIM_GARANSI,
        ]);

        $validData = ['note' => 'Dikirim ke service center resmi', 'duration_amount' => 3, 'duration_unit' => 'DAY'];

        // Admin lain ditolak 403 pesan kepemilikan persis
        try {
            $this->activityService->add($claim, $otherAdmin, $validData, [UploadedFile::fake()->image('c1.jpg')]);
            $this->fail('Seharusnya menolak admin lain.');
        } catch (AuthorizationException $e) {
            $this->assertSame(
                'Tiket ini ditangani Siti Owner. Hanya Siti Owner atau Kepala Toko yang dapat melanjutkan.',
                $e->getMessage(),
            );
        }

        // Teknisi ditolak 403
        try {
            $this->activityService->add($claim, $tech, $validData, [UploadedFile::fake()->image('c2.jpg')]);
            $this->fail('Seharusnya menolak teknisi.');
        } catch (AuthorizationException $e) {
            $this->assertSame('Akses tidak diizinkan.', $e->getMessage());
        }

        // Admin pemilik berhasil
        $actOwner = $this->activityService->add($claim, $owner, $validData, [UploadedFile::fake()->image('c3.jpg')]);
        $this->assertSame(4320, $actOwner->duration_minutes);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $claim->id,
            'status' => ServiceStatus::CLAIM_GARANSI->value,
            'note' => 'Aktivitas claim garansi: Dikirim ke service center resmi · Durasi: 3 hari.',
            'changed_by' => $owner->id,
        ]);

        // Kepala Toko berhasil melanjutkan
        $actKepala = $this->activityService->add(
            $claim,
            $kepala,
            ['note' => 'Kembali dari service center', 'duration_amount' => 30, 'duration_unit' => 'MINUTE'],
            [UploadedFile::fake()->image('c4.png')],
        );
        $this->assertSame(30, $actKepala->duration_minutes);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $claim->id,
            'status' => ServiceStatus::CLAIM_GARANSI->value,
            'note' => 'Aktivitas claim garansi: Kembali dari service center · Durasi: 30 menit.',
            'changed_by' => $kepala->id,
        ]);
    }

    public function test_validates_note_duration_and_photo_constraints(): void
    {
        $tech = User::factory()->teknisi()->create();
        $service = Service::factory()->create([
            'technician_id' => $tech->id,
            'status' => ServiceStatus::PROSES,
        ]);

        $onePhoto = [UploadedFile::fake()->image('valid.jpg')];

        // Catatan < 3 karakter
        foreach (['', '  ', 'ab'] as $shortNote) {
            try {
                $this->activityService->add($service, $tech, [
                    'note' => $shortNote,
                    'duration_amount' => 1,
                    'duration_unit' => 'HOUR',
                ], $onePhoto);
                $this->fail('Seharusnya menolak catatan pendek.');
            } catch (ValidationException $e) {
                $this->assertSame('activity', $e->errorBag);
                $this->assertArrayHasKey('note', $e->errors());
            }
        }

        // Durasi di luar 1-10000 atau bukan integer
        foreach ([0, -5, 10001, '1.5', 'abc', ''] as $badAmount) {
            try {
                $this->activityService->add($service, $tech, [
                    'note' => 'Catatan cukup panjang',
                    'duration_amount' => $badAmount,
                    'duration_unit' => 'HOUR',
                ], $onePhoto);
                $this->fail('Seharusnya menolak durasi tak valid.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('duration_amount', $e->errors());
            }
        }

        // Satuan durasi tidak valid
        foreach (['', 'WEEK', 'SECOND'] as $badUnit) {
            try {
                $this->activityService->add($service, $tech, [
                    'note' => 'Catatan cukup panjang',
                    'duration_amount' => 2,
                    'duration_unit' => $badUnit,
                ], $onePhoto);
                $this->fail('Seharusnya menolak satuan tak valid.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('duration_unit', $e->errors());
            }
        }

        // 0 foto
        try {
            $this->activityService->add($service, $tech, [
                'note' => 'Catatan cukup panjang',
                'duration_amount' => 2,
                'duration_unit' => 'HOUR',
            ], []);
            $this->fail('Seharusnya menolak 0 foto.');
        } catch (ValidationException $e) {
            $this->assertSame('Minimal satu foto wajib diunggah.', $e->validator->errors()->first());
        }

        // 6 foto
        $sixPhotos = [];
        for ($i = 1; $i <= 6; $i++) {
            $sixPhotos[] = UploadedFile::fake()->image("foto-{$i}.jpg");
        }
        try {
            $this->activityService->add($service, $tech, [
                'note' => 'Catatan cukup panjang',
                'duration_amount' => 2,
                'duration_unit' => 'HOUR',
            ], $sixPhotos);
            $this->fail('Seharusnya menolak 6 foto.');
        } catch (ValidationException $e) {
            $this->assertSame('Maksimal lima foto per aktivitas.', $e->validator->errors()->first());
        }

        // Mime salah
        try {
            $this->activityService->add($service, $tech, [
                'note' => 'Catatan cukup panjang',
                'duration_amount' => 2,
                'duration_unit' => 'HOUR',
            ], [UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf')]);
            $this->fail('Seharusnya menolak mime PDF.');
        } catch (ValidationException $e) {
            $this->assertSame('Foto harus berformat JPG, PNG, atau WebP.', $e->validator->errors()->first());
        }

        // Ukuran > 5 MB
        try {
            $this->activityService->add($service, $tech, [
                'note' => 'Catatan cukup panjang',
                'duration_amount' => 2,
                'duration_unit' => 'HOUR',
            ], [UploadedFile::fake()->image('besar.jpg')->size(5121)]);
            $this->fail('Seharusnya menolak foto > 5 MB.');
        } catch (ValidationException $e) {
            $this->assertSame('Ukuran setiap foto maksimal 5 MB.', $e->validator->errors()->first());
        }

        $this->assertSame(0, ServiceActivity::query()->count());
        $this->assertSame([], Storage::disk(PhotoStorage::DISK)->files(PhotoStorage::DIRECTORY));
    }

    public function test_stale_service_instance_revalidates_status_inside_lock(): void
    {
        $tech = User::factory()->teknisi()->create();
        $staleService = Service::factory()->create([
            'technician_id' => $tech->id,
            'status' => ServiceStatus::PROSES,
        ]);

        // Status berubah di DB sementara instance di memori masih PROSES
        Service::query()->whereKey($staleService->id)->update(['status' => ServiceStatus::SELESAI->value]);

        try {
            $this->activityService->add(
                $staleService,
                $tech,
                ['note' => 'Aktivitas pada instance basi', 'duration_amount' => 1, 'duration_unit' => 'HOUR'],
                [UploadedFile::fake()->image('basi.jpg')],
            );
            $this->fail('Seharusnya membaca status terbaru dalam transaksi terkunci.');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Aktivitas pengerjaan hanya dapat ditambahkan saat service sedang diproses.',
                $e->validator->errors()->first(),
            );
        }

        $this->assertSame(0, ServiceActivity::query()->count());
        $this->assertSame([], Storage::disk(PhotoStorage::DISK)->files(PhotoStorage::DIRECTORY));
    }

    public function test_cleans_up_photo_files_and_rolls_back_db_when_persistence_fails(): void
    {
        $tech = User::factory()->teknisi()->create();
        $service = Service::factory()->create([
            'technician_id' => $tech->id,
            'status' => ServiceStatus::PROSES,
        ]);

        $failingStatusService = new class extends ServiceStatusService
        {
            public function recordHistory(
                Service $service,
                ServiceStatus $status,
                ?string $note,
                User $actor,
                ?int $durationMinutes = null,
            ): ServiceStatusHistory {
                throw new RuntimeException('Simulasi gagal tulis riwayat.');
            }
        };

        $activityService = new ActivityService(new PhotoStorage, $failingStatusService);

        try {
            $activityService->add(
                $service,
                $tech,
                ['note' => 'Perbaikan gagal simpan', 'duration_amount' => 1, 'duration_unit' => 'HOUR'],
                [
                    UploadedFile::fake()->image('cleanup-1.jpg'),
                    UploadedFile::fake()->image('cleanup-2.png'),
                ],
            );
            $this->fail('RuntimeException seharusnya dilempar.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulasi gagal tulis riwayat.', $e->getMessage());
        }

        $this->assertSame(0, ServiceActivity::query()->count());
        $this->assertSame(0, ServiceActivityPhoto::query()->count());
        $this->assertSame(0, ServiceStatusHistory::query()->count());
        $this->assertSame([], Storage::disk(PhotoStorage::DISK)->files(PhotoStorage::DIRECTORY));
    }
}
