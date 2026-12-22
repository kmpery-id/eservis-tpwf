<?php

namespace Tests\Feature;

use App\Enums\DiagnosisSubmission;
use App\Enums\ServiceStatus;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiagnosisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_authorization_blocks_guests_office_roles_and_unassigned_technicians(): void
    {
        $admin = User::factory()->adminService()->create();
        $kepala = User::factory()->kepalaToko()->create();
        $assigned = User::factory()->teknisi()->create();
        $otherTech = User::factory()->teknisi()->create();

        $service = Service::factory()->create([
            'created_by' => $admin->id,
            'technician_id' => $assigned->id,
            'status' => ServiceStatus::MASUK,
        ]);
        $diagnosis = Diagnosis::factory()->for($service)->create([
            'technician_id' => $assigned->id,
            'submission_status' => DiagnosisSubmission::DRAFT,
        ]);

        // 1) Tamu -> /login pada seluruh endpoint
        $this->post(route('services.start-check', $service))->assertRedirect('/login');
        $this->post(route('services.diagnoses.store', $service), ['diagnosis' => 'Cek board'])->assertRedirect('/login');
        $this->put(route('diagnoses.update', $diagnosis), ['diagnosis' => 'Ubah board'])->assertRedirect('/login');
        $this->post(route('diagnoses.submit', $diagnosis))->assertRedirect('/login');

        // 2) Admin Service & Kepala Toko -> 403 pada seluruh endpoint
        foreach ([$admin, $kepala] as $officeUser) {
            $this->actingAsActiveUser($officeUser);

            $this->post(route('services.start-check', $service))->assertForbidden();
            $this->post(route('services.diagnoses.store', $service), ['diagnosis' => 'Cek board'])->assertForbidden();
            $this->put(route('diagnoses.update', $diagnosis), ['diagnosis' => 'Ubah board'])->assertForbidden();
            $this->post(route('diagnoses.submit', $diagnosis))->assertForbidden();
        }

        // 3) Teknisi lain (bukan yang ditugaskan) -> 404 dengan pesan persis
        $this->actingAsActiveUser($otherTech);

        $r1 = $this->post(route('services.start-check', $service));
        $r1->assertNotFound();
        $this->assertSame('Service tidak ditemukan atau bukan tugas Anda.', $r1->exception?->getMessage());

        $r2 = $this->post(route('services.diagnoses.store', $service), ['diagnosis' => 'Cek board']);
        $r2->assertNotFound();
        $this->assertSame('Service tidak ditemukan atau bukan tugas Anda.', $r2->exception?->getMessage());

        $r3 = $this->put(route('diagnoses.update', $diagnosis), ['diagnosis' => 'Ubah board']);
        $r3->assertNotFound();
        $this->assertSame('Service tidak ditemukan atau bukan tugas Anda.', $r3->exception?->getMessage());

        $r4 = $this->post(route('diagnoses.submit', $diagnosis));
        $r4->assertNotFound();
        $this->assertSame('Service tidak ditemukan atau bukan tugas Anda.', $r4->exception?->getMessage());

        // Tidak ada mutasi yang terjadi
        $this->assertSame(ServiceStatus::MASUK, $service->refresh()->status);
        $this->assertSame(1, Diagnosis::query()->where('service_id', $service->id)->count());
        $this->assertSame(DiagnosisSubmission::DRAFT, $diagnosis->refresh()->submission_status);
    }

    public function test_assigned_technician_end_to_end_check_draft_edit_and_submit_flow(): void
    {
        $admin = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create(['name' => 'Andi Teknisi']);

        $service = Service::factory()->create([
            'created_by' => $admin->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MASUK,
        ]);

        $this->actingAsActiveUser($tech);

        // 1) Mulai pemeriksaan -> DICEK + riwayat
        $this->post(route('services.start-check', $service), [
            'back' => '/services?status=MASUK',
        ])
            ->assertRedirect(route('services.show', ['service' => $service, 'back' => '/services?status=MASUK']))
            ->assertSessionHas('status', 'Pemeriksaan dimulai.');

        $this->assertSame(ServiceStatus::DICEK, $service->refresh()->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::DICEK->value,
            'note' => 'Teknisi mulai pemeriksaan.',
            'changed_by' => $tech->id,
        ]);

        // 2) Tambah draft diagnosis
        $this->post(route('services.diagnoses.store', $service), [
            'diagnosis' => 'Motherboard konslet jalur 19V',
            'damage_found' => 'MOSFET PQ101 short',
            'recommended_action' => 'Ganti MOSFET jalur 19V',
            'technician_note' => 'Estimasi 2 hari kerja',
        ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHas('status', 'Draft diagnosis berhasil disimpan.');

        $diagnosis = Diagnosis::query()->where('service_id', $service->id)->firstOrFail();
        $this->assertSame(DiagnosisSubmission::DRAFT, $diagnosis->submission_status);
        $this->assertSame($tech->id, $diagnosis->technician_id);

        // 3) Edit draft diagnosis
        $this->put(route('diagnoses.update', $diagnosis), [
            'diagnosis' => 'Motherboard konslet jalur 19V dan kapasitor filter',
            'damage_found' => 'MOSFET PQ101 dan PC105 short',
            'recommended_action' => 'Ganti MOSFET dan kapasitor jalur 19V',
            'technician_note' => 'Cek stabilitas daya 1 jam',
        ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHas('status', 'Draft diagnosis berhasil diperbarui.');

        $diagnosis->refresh();
        $this->assertSame('Motherboard konslet jalur 19V dan kapasitor filter', $diagnosis->diagnosis);
        $this->assertSame('Ganti MOSFET dan kapasitor jalur 19V', $diagnosis->recommended_action);

        // 4) Ajukan diagnosis ke Admin -> SUBMITTED & tiket MENUNGGU_REVIEW_ADMIN
        $this->post(route('diagnoses.submit', $diagnosis))
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHas('status', 'Diagnosis dikirim ke Admin Service.');

        $diagnosis->refresh();
        $service->refresh();
        $this->assertSame(DiagnosisSubmission::SUBMITTED, $diagnosis->submission_status);
        $this->assertNotNull($diagnosis->submitted_at);
        $this->assertSame(ServiceStatus::MENUNGGU_REVIEW_ADMIN, $service->status);

        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN->value,
            'note' => 'Diagnosis dikirim ke Admin Service.',
            'changed_by' => $tech->id,
        ]);

        // Riwayat status tampil di halaman detail
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Teknisi mulai pemeriksaan.')
            ->assertSee('Diagnosis dikirim ke Admin Service.')
            ->assertSee('Menunggu Admin');
    }

    public function test_adding_diagnosis_directly_from_masuk_transitions_to_dicek_with_history(): void
    {
        $tech = User::factory()->teknisi()->create();
        $service = Service::factory()->create([
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MASUK,
        ]);

        $this->actingAsActiveUser($tech);

        $this->post(route('services.diagnoses.store', $service), [
            'diagnosis' => 'SSD NVMe tidak terdeteksi BIOS',
        ])->assertRedirect(route('services.show', $service));

        $this->assertSame(ServiceStatus::DICEK, $service->refresh()->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::DICEK->value,
            'note' => 'Teknisi menambahkan diagnosis dan mulai pemeriksaan.',
            'changed_by' => $tech->id,
        ]);
    }

    public function test_validation_rejects_empty_or_short_diagnosis_on_create_and_update(): void
    {
        $tech = User::factory()->teknisi()->create();
        $service = Service::factory()->create([
            'technician_id' => $tech->id,
            'status' => ServiceStatus::DICEK,
        ]);
        $draft = Diagnosis::factory()->for($service)->create([
            'technician_id' => $tech->id,
            'diagnosis' => 'Diagnosis awal valid',
            'submission_status' => DiagnosisSubmission::DRAFT,
        ]);

        $this->actingAsActiveUser($tech);

        foreach (['', '  ', 'ab'] as $invalidText) {
            $this->from(route('services.show', $service))
                ->post(route('services.diagnoses.store', $service), [
                    '_diagnosis_form' => 'create',
                    'diagnosis' => $invalidText,
                ])
                ->assertRedirect(route('services.show', $service))
                ->assertSessionHasErrorsIn('diagnosis', ['diagnosis']);

            $this->from(route('services.show', $service))
                ->put(route('diagnoses.update', $draft), [
                    '_diagnosis_form' => 'edit',
                    '_diagnosis_id' => $draft->id,
                    'diagnosis' => $invalidText,
                ])
                ->assertRedirect(route('services.show', $service))
                ->assertSessionHasErrorsIn('diagnosis', ['diagnosis']);
        }

        // Pastikan error tampil di halaman setelah follow redirect
        $this->from(route('services.show', $service))
            ->followingRedirects()
            ->post(route('services.diagnoses.store', $service), [
                '_diagnosis_form' => 'create',
                'diagnosis' => 'xy',
                'damage_found' => 'Kipas macet',
            ])
            ->assertOk()
            ->assertSee('Hasil diagnosis wajib diisi minimal 3 karakter.')
            ->assertSee('Kipas macet');

        $this->assertSame('Diagnosis awal valid', $draft->refresh()->diagnosis);
        $this->assertSame(1, Diagnosis::query()->where('service_id', $service->id)->count());
    }

    public function test_http_endpoints_enforce_business_rules_and_ownership_after_reassignment(): void
    {
        $techA = User::factory()->teknisi()->create();
        $techB = User::factory()->teknisi()->create();

        $service = Service::factory()->create([
            'technician_id' => $techB->id,
            'status' => ServiceStatus::DICEK,
        ]);

        $draftByA = Diagnosis::factory()->for($service)->create([
            'technician_id' => $techA->id,
            'diagnosis' => 'Draft milik A',
            'submission_status' => DiagnosisSubmission::DRAFT,
        ]);
        $submittedByB = Diagnosis::factory()->for($service)->submitted()->create([
            'technician_id' => $techB->id,
            'diagnosis' => 'Sudah diajukan B',
        ]);

        $this->actingAsActiveUser($techB);

        // Start check saat sudah DICEK -> pesan persis
        $this->from(route('services.show', $service))
            ->post(route('services.start-check', $service))
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHasErrorsIn('diagnosis', [
                'diagnosis' => 'Pemeriksaan hanya dapat dimulai dari status MASUK.',
            ]);

        // Edit & submit draft milik teknisi A -> 403 pesan persis
        $editResp = $this->put(route('diagnoses.update', $draftByA), [
            'diagnosis' => 'Coba ubah draft A',
        ]);
        $editResp->assertForbidden();
        $this->assertSame('Diagnosis bukan milik teknisi ini.', $editResp->exception?->getMessage());

        $submitResp = $this->post(route('diagnoses.submit', $draftByA));
        $submitResp->assertForbidden();
        $this->assertSame('Diagnosis bukan milik teknisi ini.', $submitResp->exception?->getMessage());

        // Edit & submit diagnosis SUBMITTED milik sendiri -> pesan persis
        $this->from(route('services.show', $service))
            ->put(route('diagnoses.update', $submittedByB), [
                'diagnosis' => 'Coba ubah submitted',
            ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHasErrorsIn('diagnosis', [
                'diagnosis' => 'Diagnosis yang sudah diajukan tidak dapat diedit langsung.',
            ]);

        $this->from(route('services.show', $service))
            ->post(route('diagnoses.submit', $submittedByB))
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHasErrorsIn('diagnosis', [
                'diagnosis' => 'Hanya diagnosis DRAFT yang dapat diajukan.',
            ]);

        // Tiket terminal: tambah & ubah ditolak dengan pesan persis
        $service->update(['status' => ServiceStatus::SELESAI]);
        $draftByB = Diagnosis::factory()->for($service)->create([
            'technician_id' => $techB->id,
            'submission_status' => DiagnosisSubmission::DRAFT,
        ]);

        $this->from(route('services.show', $service))
            ->post(route('services.diagnoses.store', $service), [
                'diagnosis' => 'Coba tambah terminal',
            ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHasErrorsIn('diagnosis', [
                'diagnosis' => 'Tiket sudah tidak dapat ditambahkan diagnosis baru.',
            ]);

        $this->from(route('services.show', $service))
            ->put(route('diagnoses.update', $draftByB), [
                'diagnosis' => 'Coba ubah terminal',
            ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHasErrorsIn('diagnosis', [
                'diagnosis' => 'Tiket selesai tidak dapat mengubah diagnosis.',
            ]);

        $this->assertSame(0, ServiceStatusHistory::query()->where('service_id', $service->id)->count());
    }

    public function test_view_renders_correct_panels_buttons_hints_and_edit_diagnosis_query_per_role(): void
    {
        $admin = User::factory()->adminService()->create();
        $kepala = User::factory()->kepalaToko()->create();
        $techA = User::factory()->teknisi()->create(['name' => 'Teknisi A']);
        $techB = User::factory()->teknisi()->create(['name' => 'Teknisi B']);

        $service = Service::factory()->create([
            'created_by' => $admin->id,
            'technician_id' => $techA->id,
            'status' => ServiceStatus::MASUK,
        ]);

        // 1) Admin & Kepala Toko TIDAK melihat Progress Pengerjaan maupun panel Diagnosis
        foreach ([$admin, $kepala] as $officeUser) {
            $this->actingAsActiveUser($officeUser);
            $this->get(route('services.show', $service))
                ->assertOk()
                ->assertDontSee('Progress Pengerjaan')
                ->assertDontSee('id="panel-diagnosis"', false)
                ->assertDontSee('Mulai Pemeriksaan');
        }

        // 2) Teknisi ditugaskan pada status MASUK tanpa diagnosis
        $this->actingAsActiveUser($techA);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Progress Pengerjaan')
            ->assertSee('Status Pengerjaan')
            ->assertSee('Status Diagnosis')
            ->assertSee('Belum ada diagnosis')
            ->assertSee('Mulai Pemeriksaan')
            ->assertSee('id="panel-diagnosis"', false)
            ->assertSee('0 data')
            ->assertSee('Tambah Diagnosis')
            ->assertDontSee('Mode lihat saja.')
            ->assertDontSee('Lanjutkan Pengerjaan')
            ->assertDontSee('Menunggu Komponen')
            ->assertDontSee('Tandai Selesai');

        // 3) Teknisi lain (bukan ditugaskan) melihat hint Mode lihat saja & tanpa tombol aksi
        $this->actingAsActiveUser($techB);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Progress Pengerjaan')
            ->assertSee('Mode lihat saja. Aksi hanya tersedia untuk teknisi yang ditugaskan.')
            ->assertSee('Diagnosis dapat dilihat, tetapi hanya teknisi yang ditugaskan yang dapat menambah atau mengubahnya.')
            ->assertDontSee('Mulai Pemeriksaan')
            ->assertDontSee('Tambah Diagnosis')
            ->assertDontSee('Simpan Diagnosis');

        // 4) Status DICEK + campuran diagnosis: REVIEWED, DRAFT milik sendiri, DRAFT milik teknisi lain
        $service->update(['status' => ServiceStatus::DICEK]);
        $reviewed = Diagnosis::factory()->for($service)->reviewed()->create([
            'technician_id' => $techA->id,
            'diagnosis' => 'Diagnosis pertama sudah review',
            'recommended_action' => 'Ganti thermal paste',
        ]);
        $ownDraft = Diagnosis::factory()->for($service)->create([
            'technician_id' => $techA->id,
            'diagnosis' => 'Draft milik teknisi A',
            'damage_found' => 'Engsel patah',
            'recommended_action' => 'Perbaiki dudukan engsel',
            'technician_note' => 'Butuh lem khusus',
            'submission_status' => DiagnosisSubmission::DRAFT,
        ]);
        $otherDraft = Diagnosis::factory()->for($service)->create([
            'technician_id' => $techB->id,
            'diagnosis' => 'Draft milik teknisi B',
            'submission_status' => DiagnosisSubmission::DRAFT,
        ]);

        $this->actingAsActiveUser($techA);
        $response = $this->get(route('services.show', $service));
        $response->assertOk()
            ->assertSee('3 data')
            ->assertSee('Diagnosis Tambahan')
            ->assertDontSee('Mulai Pemeriksaan')
            ->assertSee('Diagnosis pertama sudah review')
            ->assertSee('Draft milik teknisi A')
            ->assertSee('Draft milik teknisi B')
            ->assertSee(route('diagnoses.submit', $ownDraft), false)
            ->assertDontSee(route('diagnoses.submit', $reviewed), false)
            ->assertDontSee(route('diagnoses.submit', $otherDraft), false);

        // 5) ?edit_diagnosis={ownDraft} mengisi form edit tanpa JS
        $this->get(route('services.show', ['service' => $service, 'edit_diagnosis' => $ownDraft->id]))
            ->assertOk()
            ->assertSee('Update Draft Diagnosis')
            ->assertSee('action="'.route('diagnoses.update', $ownDraft).'"', false)
            ->assertSee('Draft milik teknisi A')
            ->assertSee('Engsel patah')
            ->assertSee('Perbaiki dudukan engsel')
            ->assertSee('Butuh lem khusus');

        // 6) ?edit_diagnosis={otherDraft} dan ?edit_diagnosis={reviewed} diabaikan (tidak membuka mode edit)
        $this->get(route('services.show', ['service' => $service, 'edit_diagnosis' => $otherDraft->id]))
            ->assertOk()
            ->assertDontSee('action="'.route('diagnoses.update', $otherDraft).'"', false);

        $this->get(route('services.show', ['service' => $service, 'edit_diagnosis' => $reviewed->id]))
            ->assertOk()
            ->assertDontSee('action="'.route('diagnoses.update', $reviewed).'"', false);

        // 7) Tiket SELESAI: tombol Tambah Diagnosis, Edit, Ajukan ke Admin disembunyikan
        $service->update(['status' => ServiceStatus::SELESAI]);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertDontSee('Tambah Diagnosis')
            ->assertDontSee('Diagnosis Tambahan')
            ->assertDontSee('Ajukan ke Admin')
            ->assertDontSee(route('diagnoses.submit', $ownDraft), false);
    }
}
