<?php

namespace Tests\Unit;

use App\Enums\DiagnosisSubmission;
use App\Enums\ServiceStatus;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use App\Services\DiagnosisService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class DiagnosisServiceTest extends TestCase
{
    use RefreshDatabase;

    private DiagnosisService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(DiagnosisService::class);
    }

    public function test_start_check_transitions_masuk_to_dicek_and_records_exact_history(): void
    {
        $tech = User::factory()->teknisi()->create();
        $ticket = Service::factory()->create([
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MASUK,
        ]);

        $updated = $this->service->startCheck($ticket, $tech);

        $this->assertSame(ServiceStatus::DICEK, $updated->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $ticket->id,
            'status' => ServiceStatus::DICEK->value,
            'note' => 'Teknisi mulai pemeriksaan.',
            'changed_by' => $tech->id,
        ]);
    }

    public function test_start_check_rejects_statuses_other_than_masuk_with_exact_message(): void
    {
        $tech = User::factory()->teknisi()->create();

        foreach ([ServiceStatus::DICEK, ServiceStatus::MENUNGGU_REVIEW_ADMIN, ServiceStatus::PROSES, ServiceStatus::SELESAI, ServiceStatus::CLAIM_GARANSI] as $status) {
            $ticket = Service::factory()->create([
                'technician_id' => $tech->id,
                'status' => $status,
            ]);

            try {
                $this->service->startCheck($ticket, $tech);
                $this->fail("Expected ValidationException for status {$status->value}");
            } catch (ValidationException $e) {
                $this->assertSame('diagnosis', $e->errorBag);
                $this->assertSame(
                    'Pemeriksaan hanya dapat dimulai dari status MASUK.',
                    $e->validator->errors()->first(),
                );
            }
        }
    }

    public function test_create_diagnosis_from_masuk_automatically_moves_ticket_to_dicek_with_history(): void
    {
        $tech = User::factory()->teknisi()->create();
        $ticket = Service::factory()->create([
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MASUK,
        ]);

        $diagnosis = $this->service->create($ticket, $tech, [
            'diagnosis' => '  IC power short di jalur utama  ',
            'damage_found' => '  Kapasitor C12 hangus  ',
            'recommended_action' => '   ',
            'technician_note' => 'Perlu cek ulang setelah ganti',
        ]);

        $this->assertSame(DiagnosisSubmission::DRAFT, $diagnosis->submission_status);
        $this->assertSame('IC power short di jalur utama', $diagnosis->diagnosis);
        $this->assertSame('Kapasitor C12 hangus', $diagnosis->damage_found);
        $this->assertNull($diagnosis->recommended_action);
        $this->assertSame('Perlu cek ulang setelah ganti', $diagnosis->technician_note);
        $this->assertNull($diagnosis->submitted_at);

        $this->assertSame(ServiceStatus::DICEK, $ticket->refresh()->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $ticket->id,
            'status' => ServiceStatus::DICEK->value,
            'note' => 'Teknisi menambahkan diagnosis dan mulai pemeriksaan.',
            'changed_by' => $tech->id,
        ]);
    }

    public function test_create_diagnosis_from_non_masuk_keeps_status_and_allows_second_diagnosis_after_review(): void
    {
        $tech = User::factory()->teknisi()->create();
        $ticket = Service::factory()->create([
            'technician_id' => $tech->id,
            'status' => ServiceStatus::PROSES,
        ]);

        Diagnosis::factory()->for($ticket)->reviewed()->create([
            'technician_id' => $tech->id,
            'diagnosis' => 'Diagnosis awal sudah direview',
        ]);

        $second = $this->service->create($ticket, $tech, [
            'diagnosis' => 'Ditemukan kerusakan tambahan pada konektor baterai',
            'damage_found' => null,
            'recommended_action' => 'Ganti konektor baterai',
            'technician_note' => null,
        ]);

        $this->assertSame(DiagnosisSubmission::DRAFT, $second->submission_status);
        $this->assertSame(ServiceStatus::PROSES, $ticket->refresh()->status);
        $this->assertSame(2, Diagnosis::query()->where('service_id', $ticket->id)->count());
        $this->assertSame(0, ServiceStatusHistory::query()->where('service_id', $ticket->id)->count());
    }

    public function test_create_diagnosis_rejects_all_terminal_statuses_with_exact_message(): void
    {
        $tech = User::factory()->teknisi()->create();
        $terminals = [
            ServiceStatus::SELESAI,
            ServiceStatus::MENUNGGU_DIAMBIL,
            ServiceStatus::DIAMBIL,
            ServiceStatus::DITOLAK_PELANGGAN,
            ServiceStatus::DIBATALKAN,
            ServiceStatus::CLAIM_GARANSI,
        ];

        foreach ($terminals as $status) {
            $ticket = Service::factory()->create([
                'technician_id' => $tech->id,
                'status' => $status,
            ]);

            try {
                $this->service->create($ticket, $tech, ['diagnosis' => 'Tes diagnosis terminal']);
                $this->fail("Expected ValidationException for terminal status {$status->value}");
            } catch (ValidationException $e) {
                $this->assertSame('diagnosis', $e->errorBag);
                $this->assertSame(
                    'Tiket sudah tidak dapat ditambahkan diagnosis baru.',
                    $e->validator->errors()->first(),
                );
            }
        }
    }

    public function test_update_diagnosis_succeeds_for_own_draft_and_rejects_invalid_states(): void
    {
        $techA = User::factory()->teknisi()->create();
        $techB = User::factory()->teknisi()->create();

        $ticket = Service::factory()->create([
            'technician_id' => $techA->id,
            'status' => ServiceStatus::DICEK,
        ]);

        $draft = Diagnosis::factory()->for($ticket)->create([
            'technician_id' => $techA->id,
            'diagnosis' => 'Draft lama',
            'damage_found' => 'Kerusakan lama',
            'submission_status' => DiagnosisSubmission::DRAFT,
        ]);

        // 1) Sukses ubah draft sendiri
        $updated = $this->service->update($draft, $techA, [
            'diagnosis' => 'Draft diperbarui lengkap',
            'damage_found' => '',
            'recommended_action' => 'Ganti fleksibel LCD',
            'technician_note' => 'Butuh part original',
        ]);

        $this->assertSame('Draft diperbarui lengkap', $updated->diagnosis);
        $this->assertNull($updated->damage_found);
        $this->assertSame('Ganti fleksibel LCD', $updated->recommended_action);
        $this->assertSame('Butuh part original', $updated->technician_note);

        // 2) Draft milik teknisi lain (tiket dialihkan ke techB, draft masih milik techA) -> 403
        $ticket->update(['technician_id' => $techB->id]);
        try {
            $this->service->update($draft->refresh(), $techB, ['diagnosis' => 'Coba ubah milik A']);
            $this->fail('Expected AuthorizationException for other technician diagnosis');
        } catch (AuthorizationException $e) {
            $this->assertSame('Diagnosis bukan milik teknisi ini.', $e->getMessage());
        }

        // 3) Setelah SUBMITTED -> ditolak
        $ticket->update(['technician_id' => $techA->id]);
        $submitted = Diagnosis::factory()->for($ticket)->submitted()->create([
            'technician_id' => $techA->id,
        ]);
        try {
            $this->service->update($submitted, $techA, ['diagnosis' => 'Coba edit submitted']);
            $this->fail('Expected ValidationException for submitted diagnosis');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Diagnosis yang sudah diajukan tidak dapat diedit langsung.',
                $e->validator->errors()->first(),
            );
        }

        // 4) Pada tiket terminal -> ditolak
        $ticket->update(['status' => ServiceStatus::SELESAI]);
        try {
            $this->service->update($draft->refresh(), $techA, ['diagnosis' => 'Coba edit saat selesai']);
            $this->fail('Expected ValidationException for terminal ticket');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Tiket selesai tidak dapat mengubah diagnosis.',
                $e->validator->errors()->first(),
            );
        }
    }

    public function test_submit_diagnosis_transitions_to_menunggu_review_admin_and_validates_guards(): void
    {
        $techA = User::factory()->teknisi()->create();
        $techB = User::factory()->teknisi()->create();

        $ticket = Service::factory()->create([
            'technician_id' => $techA->id,
            'status' => ServiceStatus::DICEK,
        ]);

        $draft = Diagnosis::factory()->for($ticket)->create([
            'technician_id' => $techA->id,
            'submission_status' => DiagnosisSubmission::DRAFT,
        ]);

        // 1) Sukses ajukan draft milik sendiri
        $submitted = $this->service->submit($draft, $techA);

        $this->assertSame(DiagnosisSubmission::SUBMITTED, $submitted->submission_status);
        $this->assertNotNull($submitted->submitted_at);
        $this->assertSame(ServiceStatus::MENUNGGU_REVIEW_ADMIN, $ticket->refresh()->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $ticket->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN->value,
            'note' => 'Diagnosis dikirim ke Admin Service.',
            'changed_by' => $techA->id,
        ]);

        // 2) Ajukan ulang diagnosis yang sudah SUBMITTED -> ditolak
        try {
            $this->service->submit($submitted, $techA);
            $this->fail('Expected ValidationException when submitting non-DRAFT');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Hanya diagnosis DRAFT yang dapat diajukan.',
                $e->validator->errors()->first(),
            );
        }

        // 3) Ajukan diagnosis REVIEWED -> ditolak
        $reviewed = Diagnosis::factory()->for($ticket)->reviewed()->create([
            'technician_id' => $techA->id,
        ]);
        try {
            $this->service->submit($reviewed, $techA);
            $this->fail('Expected ValidationException when submitting REVIEWED');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Hanya diagnosis DRAFT yang dapat diajukan.',
                $e->validator->errors()->first(),
            );
        }

        // 4) Ajukan draft milik teknisi lain setelah pengalihan -> 403
        $draftByA = Diagnosis::factory()->for($ticket)->create([
            'technician_id' => $techA->id,
            'submission_status' => DiagnosisSubmission::DRAFT,
        ]);
        $ticket->update(['technician_id' => $techB->id]);

        try {
            $this->service->submit($draftByA->refresh(), $techB);
            $this->fail('Expected AuthorizationException when submitting other technician draft');
        } catch (AuthorizationException $e) {
            $this->assertSame('Diagnosis bukan milik teknisi ini.', $e->getMessage());
        }
    }

    public function test_authorization_guards_reject_non_technician_and_unassigned_technician(): void
    {
        $admin = User::factory()->adminService()->create();
        $kepala = User::factory()->kepalaToko()->create();
        $assigned = User::factory()->teknisi()->create();
        $otherTech = User::factory()->teknisi()->create();

        $ticket = Service::factory()->create([
            'technician_id' => $assigned->id,
            'status' => ServiceStatus::MASUK,
        ]);

        foreach ([$admin, $kepala] as $officeUser) {
            try {
                $this->service->startCheck($ticket, $officeUser);
                $this->fail('Expected AuthorizationException for office role');
            } catch (AuthorizationException $e) {
                $this->assertSame('Akses tidak diizinkan.', $e->getMessage());
            }
        }

        try {
            $this->service->startCheck($ticket, $otherTech);
            $this->fail('Expected NotFoundHttpException for unassigned technician');
        } catch (NotFoundHttpException $e) {
            $this->assertSame('Service tidak ditemukan atau bukan tugas Anda.', $e->getMessage());
        }
    }
}
