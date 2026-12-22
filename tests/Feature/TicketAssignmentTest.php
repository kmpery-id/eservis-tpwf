<?php

namespace Tests\Feature;

use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use App\Services\TicketAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class TicketAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_owner_can_assign_reassign_and_return_to_operator_without_changing_status(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Owner']);
        $techA = User::factory()->teknisi()->create(['name' => 'Teknisi Alfa']);
        $techB = User::factory()->teknisi()->create(['name' => 'Teknisi Beta']);

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => null,
            'status' => ServiceStatus::DICEK,
        ]);

        $this->actingAsActiveUser($owner);

        // 1) Berikan ke teknisi baru (dari belum ditugaskan)
        $this->post(route('services.assign-technician', $service), [
            'transfer_type' => TicketAssignmentService::TRANSFER_TECHNICIAN,
            'technician_id' => $techA->id,
            'reason' => 'Spesialis laptop',
        ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHas('status');

        $service->refresh();
        $this->assertSame($techA->id, $service->technician_id);
        $this->assertSame(ServiceStatus::DICEK, $service->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::DICEK->value,
            'note' => 'Tugas teknisi diberikan kepada Teknisi Alfa. Alasan: Spesialis laptop.',
            'changed_by' => $owner->id,
        ]);

        // 2) Alihkan dari Teknisi Alfa ke Teknisi Beta
        $this->post(route('services.assign-technician', $service), [
            'transfer_type' => TicketAssignmentService::TRANSFER_TECHNICIAN,
            'technician_id' => $techB->id,
            'reason' => 'Teknisi pertama sedang cuti',
        ])->assertRedirect(route('services.show', $service));

        $service->refresh();
        $this->assertSame($techB->id, $service->technician_id);
        $this->assertSame(ServiceStatus::DICEK, $service->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::DICEK->value,
            'note' => 'Tugas teknisi dialihkan dari Teknisi Alfa ke Teknisi Beta. Alasan: Teknisi pertama sedang cuti.',
            'changed_by' => $owner->id,
        ]);

        // 3) Kembalikan ke operator (technician_id kosong/null)
        $this->post(route('services.assign-technician', $service), [
            'transfer_type' => TicketAssignmentService::TRANSFER_TECHNICIAN,
            'technician_id' => '',
            'reason' => 'Menunggu penjadwalan ulang',
        ])->assertRedirect(route('services.show', $service));

        $service->refresh();
        $this->assertNull($service->technician_id);
        $this->assertSame(ServiceStatus::DICEK, $service->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::DICEK->value,
            'note' => 'Tugas teknisi dikembalikan ke operator. Sebelumnya: Teknisi Beta. Alasan: Menunggu penjadwalan ulang.',
            'changed_by' => $owner->id,
        ]);
    }

    public function test_kepala_toko_can_transfer_admin_owned_ticket(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Admin Pemilik']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Kepala Toko']);
        $tech = User::factory()->teknisi()->create(['name' => 'Andi Teknisi']);

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => null,
            'status' => ServiceStatus::MASUK,
        ]);

        $this->actingAsActiveUser($kepala);

        $this->post(route('services.assign-technician', $service), [
            'transfer_type' => TicketAssignmentService::TRANSFER_TECHNICIAN,
            'technician_id' => $tech->id,
            'reason' => 'Diambil alih sementara',
        ])->assertRedirect(route('services.show', $service));

        $this->assertSame($tech->id, $service->refresh()->technician_id);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'changed_by' => $kepala->id,
            'note' => 'Tugas teknisi diberikan kepada Andi Teknisi. Alasan: Diambil alih sementara.',
        ]);

        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Admin · Admin Pemilik (dilanjutkan Kepala Toko: Kepala Toko)');
    }

    public function test_other_admin_gets_403_with_exact_owner_message_and_technician_is_blocked(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Pemilik']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Rudi Lain']);
        $teknisi = User::factory()->teknisi()->create();

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => null,
            'status' => ServiceStatus::MASUK,
        ]);

        // Tamu -> /login
        $this->post(route('services.assign-technician', $service), [
            'transfer_type' => TicketAssignmentService::TRANSFER_TECHNICIAN,
            'technician_id' => $teknisi->id,
            'reason' => 'Alasan valid',
        ])->assertRedirect('/login');

        // Teknisi -> /dashboard (middleware office)
        $this->actingAsActiveUser($teknisi);
        $this->post(route('services.assign-technician', $service), [
            'transfer_type' => TicketAssignmentService::TRANSFER_TECHNICIAN,
            'technician_id' => $teknisi->id,
            'reason' => 'Alasan valid',
        ])->assertRedirect('/dashboard');

        // Admin lain -> 403 dengan pesan persis asli
        $this->actingAsActiveUser($otherAdmin);
        $response = $this->post(route('services.assign-technician', $service), [
            'transfer_type' => TicketAssignmentService::TRANSFER_TECHNICIAN,
            'technician_id' => $teknisi->id,
            'reason' => 'Alasan valid',
        ]);

        $response->assertForbidden();
        $this->assertStringContainsString(
            'Tiket ini ditangani Siti Pemilik. Hanya Siti Pemilik atau Kepala Toko yang dapat melanjutkan.',
            (string) $response->exception?->getMessage(),
        );
        $this->assertNull($service->refresh()->technician_id);
        $this->assertSame(0, ServiceStatusHistory::query()->where('service_id', $service->id)->count());
    }

    public function test_warranty_claim_transfer_updates_status_service_type_cost_and_clears_technician(): void
    {
        $owner = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create(['name' => 'Teknisi Awal']);

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'service_type' => 'Perbaikan',
            'status' => ServiceStatus::DICEK,
            'estimated_cost' => 350000,
        ]);

        $this->actingAsActiveUser($owner);

        $this->post(route('services.assign-technician', $service), [
            'transfer_type' => TicketAssignmentService::TRANSFER_WARRANTY_CLAIM,
            'technician_id' => $tech->id,
            'reason' => 'Masih dalam masa garansi resmi',
        ])->assertRedirect(route('services.show', $service));

        $service->refresh();
        $this->assertSame(ServiceStatus::CLAIM_GARANSI, $service->status);
        $this->assertSame(Service::TYPE_WARRANTY_CLAIM, $service->service_type);
        $this->assertSame(0, $service->estimated_cost);
        $this->assertNull($service->technician_id);

        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::CLAIM_GARANSI->value,
            'note' => 'Tiket dialihkan ke claim garansi produk. Alasan: Masih dalam masa garansi resmi.',
            'changed_by' => $owner->id,
        ]);
    }

    public function test_rejects_terminal_statuses_and_claim_garansi(): void
    {
        $owner = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($owner);

        // CLAIM_GARANSI
        $claimService = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => null,
            'status' => ServiceStatus::CLAIM_GARANSI,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
        ]);

        $this->from(route('services.show', $claimService))
            ->post(route('services.assign-technician', $claimService), [
                'transfer_type' => TicketAssignmentService::TRANSFER_TECHNICIAN,
                'technician_id' => $tech->id,
                'reason' => 'Coba alihkan',
            ])
            ->assertRedirect(route('services.show', $claimService))
            ->assertSessionHasErrorsIn('transfer', [
                'transfer' => 'Tiket claim garansi dikerjakan service center dan tidak dapat dialihkan ke teknisi.',
            ]);

        $this->assertNull($claimService->refresh()->technician_id);

        // Semua status terminal lain
        $terminalStatuses = [
            ServiceStatus::SELESAI,
            ServiceStatus::MENUNGGU_DIAMBIL,
            ServiceStatus::DIAMBIL,
            ServiceStatus::DITOLAK_PELANGGAN,
            ServiceStatus::DIBATALKAN,
        ];

        foreach ($terminalStatuses as $terminalStatus) {
            $terminalService = Service::factory()->create([
                'created_by' => $owner->id,
                'technician_id' => null,
                'status' => $terminalStatus,
            ]);

            $this->from(route('services.show', $terminalService))
                ->post(route('services.assign-technician', $terminalService), [
                    'transfer_type' => TicketAssignmentService::TRANSFER_TECHNICIAN,
                    'technician_id' => $tech->id,
                    'reason' => 'Coba alihkan terminal',
                ])
                ->assertRedirect(route('services.show', $terminalService))
                ->assertSessionHasErrorsIn('transfer', [
                    'transfer' => 'Tiket yang sudah selesai atau ditutup tidak dapat dialihkan.',
                ]);

            $this->assertNull($terminalService->refresh()->technician_id);
        }
    }

    public function test_rejects_short_reason_and_inactive_or_non_technician_target(): void
    {
        $owner = User::factory()->adminService()->create();
        $otherAdmin = User::factory()->adminService()->create();
        $inactiveTech = User::factory()->teknisi()->inactive()->create();
        $validTech = User::factory()->teknisi()->create();

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => null,
            'status' => ServiceStatus::MASUK,
        ]);

        $this->actingAsActiveUser($owner);

        // Alasan < 3 huruf
        $this->from(route('services.show', $service))
            ->followingRedirects()
            ->post(route('services.assign-technician', $service), [
                'transfer_type' => TicketAssignmentService::TRANSFER_TECHNICIAN,
                'technician_id' => $validTech->id,
                'reason' => 'ab',
            ])
            ->assertOk()
            ->assertSee('error-text', false)
            ->assertSee('Alasan pengalihan minimal 3 karakter.');

        // Teknisi nonaktif, user bukan TEKNISI, dan id tidak ada
        foreach ([$inactiveTech->id, $otherAdmin->id, 999999] as $badId) {
            $this->from(route('services.show', $service))
                ->post(route('services.assign-technician', $service), [
                    'transfer_type' => TicketAssignmentService::TRANSFER_TECHNICIAN,
                    'technician_id' => $badId,
                    'reason' => 'Pengalihan valid',
                ])
                ->assertRedirect(route('services.show', $service))
                ->assertSessionHasErrorsIn('transfer', [
                    'technician_id' => 'Teknisi tidak ditemukan.',
                ]);
        }

        $this->assertNull($service->refresh()->technician_id);
    }

    public function test_service_policy_transfer_matrix(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Owner']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Other']);
        $kepala = User::factory()->kepalaToko()->create();
        $teknisi = User::factory()->teknisi()->create();

        $active = Service::factory()->create(['created_by' => $owner->id, 'status' => ServiceStatus::PROSES]);
        $claim = Service::factory()->create(['created_by' => $owner->id, 'status' => ServiceStatus::CLAIM_GARANSI]);
        $done = Service::factory()->create(['created_by' => $owner->id, 'status' => ServiceStatus::SELESAI]);

        $this->assertTrue(Gate::forUser($owner)->allows('transfer', $active));
        $this->assertTrue(Gate::forUser($kepala)->allows('transfer', $active));
        $this->assertFalse(Gate::forUser($otherAdmin)->allows('transfer', $active));
        $this->assertFalse(Gate::forUser($teknisi)->allows('transfer', $active));

        $this->assertFalse(Gate::forUser($owner)->allows('transfer', $claim));
        $this->assertFalse(Gate::forUser($kepala)->allows('transfer', $claim));
        $this->assertFalse(Gate::forUser($owner)->allows('transfer', $done));
        $this->assertFalse(Gate::forUser($kepala)->allows('transfer', $done));
    }
}
