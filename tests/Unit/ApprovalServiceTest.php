<?php

namespace Tests\Unit;

use App\Enums\ApprovalSource;
use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\CustomerApproval;
use App\Models\CustomerApprovalItem;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\EstimateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class ApprovalServiceTest extends TestCase
{
    use RefreshDatabase;

    private ApprovalService $approvalService;

    private EstimateService $estimateService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->approvalService = app(ApprovalService::class);
        $this->estimateService = app(EstimateService::class);
    }

    /**
     * SPEC 04 — APPROVED mengunci item, menyimpan snapshot lengkap (komponen tanpa harga),
     * dan mengubah tiket menjadi PROSES + riwayat.
     */
    public function test_record_approved_creates_snapshot_locks_items_and_transitions_to_proses(): void
    {
        $owner = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();

        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
            'estimated_cost' => 0,
            'estimated_completion' => '2026-12-30',
        ]);
        $diag = Diagnosis::factory()->for($ticket)->reviewed()->create([
            'technician_id' => $tech->id,
            'diagnosis' => 'SSD rusak bad sector',
            'damage_found' => 'Sektor baca gagal',
            'recommended_action' => 'Ganti SSD dan install ulang',
            'technician_note' => 'Data perlu dibackup',
        ]);

        $component = ServiceItem::factory()->for($ticket)->component()->create([
            'diagnosis_id' => $diag->id,
            'item_name' => 'SSD SATA 512GB',
            'qty' => 1,
            'description' => 'Beli di kasir terpisah',
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);
        $fee1 = ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Jasa pasang SSD',
            'qty' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'description' => 'Termasuk uji kestabilan',
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);
        $fee2 = ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Install OS & driver',
            'qty' => 2,
            'unit_price' => 75000,
            'subtotal' => 150000,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);

        $approval = $this->approvalService->record($ticket, $owner, [
            'status' => ApprovalStatus::APPROVED->value,
            'note' => 'Pelanggan setuju via telepon',
        ]);

        $this->assertSame('APP-1', $approval->approval_code);
        $this->assertSame(ApprovalStatus::APPROVED, $approval->status);
        $this->assertSame('Pelanggan setuju via telepon', $approval->note);
        $this->assertSame(250000, $approval->total_service_cost_snapshot);
        $this->assertSame($owner->id, $approval->confirmed_by);
        $this->assertSame(ApprovalSource::ADMIN, $approval->confirmation_source);

        // Periksa 7 kunci snapshot sesuai buildApprovalSnapshot di aplikasi asli.
        $snapshot = $approval->proposal_snapshot_json;
        $this->assertIsArray($snapshot);
        foreach (['diagnoses', 'components', 'serviceFees', 'totalServiceCost', 'intakeEstimatedCost', 'estimatedCompletion', 'capturedAt'] as $key) {
            $this->assertArrayHasKey($key, $snapshot);
        }
        $this->assertCount(1, $snapshot['diagnoses']);
        $this->assertSame('SSD rusak bad sector', $snapshot['diagnoses'][0]['diagnosis']);
        $this->assertCount(1, $snapshot['components']);
        $this->assertArrayNotHasKey('unit_price', $snapshot['components'][0]);
        $this->assertArrayNotHasKey('subtotal', $snapshot['components'][0]);
        $this->assertCount(2, $snapshot['serviceFees']);
        $this->assertSame(250000, $snapshot['totalServiceCost']);
        $this->assertSame(0, $snapshot['intakeEstimatedCost']);
        $this->assertSame('2026-12-30', $snapshot['estimatedCompletion']);

        // Snapshot item di customer_approval_items: komponen tanpa harga, jasa dengan harga.
        $this->assertDatabaseHas('customer_approval_items', [
            'approval_id' => $approval->id,
            'service_item_id' => $component->id,
            'item_type_snapshot' => ItemType::COMPONENT->value,
            'item_name_snapshot' => 'SSD SATA 512GB',
            'qty_snapshot' => 1,
            'unit_price_snapshot' => null,
            'subtotal_snapshot' => null,
            'decision' => ApprovalStatus::APPROVED->value,
        ]);
        $this->assertDatabaseHas('customer_approval_items', [
            'approval_id' => $approval->id,
            'service_item_id' => $fee1->id,
            'item_type_snapshot' => ItemType::SERVICE->value,
            'unit_price_snapshot' => 100000,
            'subtotal_snapshot' => 100000,
            'decision' => ApprovalStatus::APPROVED->value,
        ]);

        // Semua item berubah jadi APPROVED dan terkunci.
        foreach ([$component, $fee1, $fee2] as $item) {
            $item->refresh();
            $this->assertSame(ApprovalStatus::APPROVED, $item->approval_status);
            $this->assertTrue($item->is_locked);
        }

        // Status tiket PROSES + riwayat.
        $this->assertSame(ServiceStatus::PROSES, $ticket->refresh()->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $ticket->id,
            'status' => ServiceStatus::PROSES->value,
            'note' => 'Approval pelanggan dicatat: APPROVED.',
            'changed_by' => $owner->id,
        ]);
    }

    /**
     * SPEC 04 — REJECTED mengunci item dan mengubah status tiket menjadi DITOLAK_PELANGGAN.
     */
    public function test_record_rejected_locks_items_and_transitions_to_ditolak_pelanggan(): void
    {
        $owner = User::factory()->adminService()->create();
        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
        ]);
        $fee = ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 400000,
            'subtotal' => 400000,
            'approval_status' => ApprovalStatus::PENDING,
        ]);

        $approval = $this->approvalService->record($ticket, $owner, [
            'status' => ApprovalStatus::REJECTED->value,
            'note' => 'Biaya terlalu tinggi bagi pelanggan',
        ]);

        $this->assertSame('APP-1', $approval->approval_code);
        $this->assertSame(ApprovalStatus::REJECTED, $fee->refresh()->approval_status);
        $this->assertTrue($fee->is_locked);
        $this->assertSame(ServiceStatus::DITOLAK_PELANGGAN, $ticket->refresh()->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $ticket->id,
            'status' => ServiceStatus::DITOLAK_PELANGGAN->value,
            'note' => 'Approval pelanggan dicatat: REJECTED.',
            'changed_by' => $owner->id,
        ]);
    }

    /**
     * SPEC 04 — Siklus revisi penuh (append-only):
     * REVISION_REQUESTED (APP-1, item tidak locked) -> edit biaya jasa (tiket kembali MENUNGGU_PERSETUJUAN)
     * -> hapus item beranggota approval ditolak -> approval ke-2 APPROVED (APP-2) tanpa mengubah APP-1.
     */
    public function test_revision_cycle_is_append_only_preserves_app_1_and_blocks_deleting_historical_item(): void
    {
        $owner = User::factory()->adminService()->create();
        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
        ]);
        $fee = ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Reball GPU',
            'qty' => 1,
            'unit_price' => 500000,
            'subtotal' => 500000,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);

        // Putaran 1: REVISION_REQUESTED -> APP-1, item tidak terkunci, tiket ke MENUNGGU_REVIEW_ADMIN.
        $app1 = $this->approvalService->record($ticket, $owner, [
            'status' => ApprovalStatus::REVISION_REQUESTED->value,
            'note' => 'Pelanggan minta opsi lebih hemat',
        ]);

        $this->assertSame('APP-1', $app1->approval_code);
        $this->assertSame(500000, $app1->total_service_cost_snapshot);
        $this->assertSame(ApprovalStatus::REVISION_REQUESTED, $fee->refresh()->approval_status);
        $this->assertFalse($fee->is_locked);
        $this->assertSame(ServiceStatus::MENUNGGU_REVIEW_ADMIN, $ticket->refresh()->status);

        // Revisi biaya jasa -> item kembali PENDING, tiket kembali MENUNGGU_PERSETUJUAN.
        $this->estimateService->updateServiceFee($fee, $owner, [
            'item_name' => 'Servis pendingin GPU',
            'qty' => 1,
            'unit_price' => 300000,
            'description' => 'Opsi revisi',
        ]);

        $this->assertSame(ApprovalStatus::PENDING, $fee->refresh()->approval_status);
        $this->assertSame(ServiceStatus::MENUNGGU_PERSETUJUAN, $ticket->refresh()->status);

        // Meski status item kini PENDING, item sudah masuk customer_approval_items -> tidak boleh dihapus!
        try {
            $this->estimateService->deleteItem($fee, $owner);
            $this->fail('Expected ValidationException when deleting item with approval history');
        } catch (ValidationException $e) {
            $this->assertSame('Item yang sudah masuk histori approval tidak dapat dihapus.', $e->validator->errors()->first());
        }
        $this->assertDatabaseHas('service_items', ['id' => $fee->id]);

        // Putaran 2: APPROVED -> APP-2 tercatat baru tanpa mengubah APP-1.
        $app2 = $this->approvalService->record($ticket, $owner, [
            'status' => ApprovalStatus::APPROVED->value,
            'note' => 'Pelanggan menyetujui opsi revisi',
        ]);

        $this->assertSame('APP-2', $app2->approval_code);
        $this->assertSame(300000, $app2->total_service_cost_snapshot);
        $this->assertSame(ServiceStatus::PROSES, $ticket->refresh()->status);
        $this->assertTrue($fee->refresh()->is_locked);

        // Pastikan APP-1 tidak berubah sedikit pun (append-only).
        $app1Fresh = CustomerApproval::query()->findOrFail($app1->id);
        $this->assertSame('APP-1', $app1Fresh->approval_code);
        $this->assertSame(ApprovalStatus::REVISION_REQUESTED, $app1Fresh->status);
        $this->assertSame(500000, $app1Fresh->total_service_cost_snapshot);
        $this->assertSame('Pelanggan minta opsi lebih hemat', $app1Fresh->note);
        $this->assertSame(2, CustomerApproval::query()->where('service_id', $ticket->id)->count());
    }

    /**
     * SPEC 04 — Subset item_ids hanya mencatat approval pada item PENDING yang dipilih.
     */
    public function test_subset_item_ids_only_approves_selected_pending_items(): void
    {
        $owner = User::factory()->adminService()->create();
        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
        ]);

        $feeA = ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Jasa A',
            'qty' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'approval_status' => ApprovalStatus::PENDING,
        ]);
        $feeB = ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Jasa B',
            'qty' => 1,
            'unit_price' => 200000,
            'subtotal' => 200000,
            'approval_status' => ApprovalStatus::PENDING,
        ]);

        $approval = $this->approvalService->record($ticket, $owner, [
            'status' => ApprovalStatus::APPROVED->value,
            'item_ids' => [$feeA->id],
        ]);

        $this->assertSame(100000, $approval->total_service_cost_snapshot);
        $this->assertSame(1, $approval->items->count());
        $this->assertSame(ApprovalStatus::APPROVED, $feeA->refresh()->approval_status);
        $this->assertTrue($feeA->is_locked);
        $this->assertSame(ApprovalStatus::PENDING, $feeB->refresh()->approval_status);
        $this->assertFalse($feeB->is_locked);
    }

    /**
     * SPEC 04 — Pesan galat saat status tiket bukan MENUNGGU_PERSETUJUAN atau item target kosong.
     */
    public function test_rejects_invalid_ticket_status_and_empty_targets_with_exact_messages(): void
    {
        $owner = User::factory()->adminService()->create();

        // 1) Status bukan MENUNGGU_PERSETUJUAN
        $notReady = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
        ]);
        ServiceItem::factory()->for($notReady)->create([
            'item_type' => ItemType::SERVICE,
            'approval_status' => ApprovalStatus::PENDING,
        ]);

        try {
            $this->approvalService->record($notReady, $owner, ['status' => ApprovalStatus::APPROVED->value]);
            $this->fail('Expected ValidationException for non-MENUNGGU_PERSETUJUAN status');
        } catch (ValidationException $e) {
            $this->assertSame('approval', $e->errorBag);
            $this->assertSame(
                'Approval pelanggan hanya dapat dicatat setelah estimasi disiapkan.',
                $e->validator->errors()->first(),
            );
        }

        // 2) Tidak ada proposal pending (tanpa item_ids)
        $emptyPending = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
        ]);

        try {
            $this->approvalService->record($emptyPending, $owner, ['status' => ApprovalStatus::APPROVED->value]);
            $this->fail('Expected ValidationException when no pending items');
        } catch (ValidationException $e) {
            $this->assertSame('Tidak ada proposal pending untuk dicatat approval-nya.', $e->validator->errors()->first());
        }

        // 3) Dengan item_ids yang tidak cocok / bukan PENDING
        $approvedItem = ServiceItem::factory()->for($emptyPending)->approved()->locked()->create([
            'item_type' => ItemType::SERVICE,
        ]);

        try {
            $this->approvalService->record($emptyPending, $owner, [
                'status' => ApprovalStatus::APPROVED->value,
                'item_ids' => [$approvedItem->id],
            ]);
            $this->fail('Expected ValidationException when item_ids match no pending items');
        } catch (ValidationException $e) {
            $this->assertSame('Tidak ada item yang dapat dicatat approval-nya.', $e->validator->errors()->first());
        }
    }

    /**
     * SPEC 04 — Transaksi atomik: kegagalan di tengah transaksi melakukan rollback menyeluruh.
     */
    public function test_transaction_rolls_back_completely_when_failure_occurs_midway(): void
    {
        $owner = User::factory()->adminService()->create();
        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
        ]);
        $fee = ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 150000,
            'subtotal' => 150000,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);

        CustomerApprovalItem::creating(function (): void {
            throw new RuntimeException('Simulasi gagal di tengah transaksi');
        });

        try {
            $this->approvalService->record($ticket, $owner, [
                'status' => ApprovalStatus::APPROVED->value,
            ]);
            $this->fail('Expected RuntimeException to test rollback');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulasi gagal di tengah transaksi', $e->getMessage());
        } finally {
            CustomerApprovalItem::flushEventListeners();
        }

        // Tidak ada perubahan sebagian tersimpan di DB.
        $this->assertSame(0, CustomerApproval::query()->where('service_id', $ticket->id)->count());
        $this->assertSame(0, CustomerApprovalItem::query()->count());
        $this->assertSame(ApprovalStatus::PENDING, $fee->refresh()->approval_status);
        $this->assertFalse($fee->is_locked);
        $this->assertSame(ServiceStatus::MENUNGGU_PERSETUJUAN, $ticket->refresh()->status);
        $this->assertSame(0, ServiceStatusHistory::query()->where('service_id', $ticket->id)->count());
    }

    /**
     * Fondasi T12 — Inti transaksi recordWithSource mendukung sumber CUSTOMER_TRACKING.
     */
    public function test_record_with_source_supports_customer_tracking_for_t12_reuse(): void
    {
        $owner = User::factory()->adminService()->create();
        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
        ]);
        ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 120000,
            'subtotal' => 120000,
            'approval_status' => ApprovalStatus::PENDING,
        ]);

        $approval = $this->approvalService->recordWithSource(
            service: $ticket,
            actor: $owner,
            data: ['status' => ApprovalStatus::APPROVED->value, 'note' => 'Setuju lewat tracking'],
            source: ApprovalSource::CUSTOMER_TRACKING,
            historyNote: 'Pelanggan menyetujui estimasi melalui halaman tracking.',
        );

        $this->assertSame(ApprovalSource::CUSTOMER_TRACKING, $approval->confirmation_source);
        $this->assertSame(ServiceStatus::PROSES, $ticket->refresh()->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $ticket->id,
            'status' => ServiceStatus::PROSES->value,
            'note' => 'Pelanggan menyetujui estimasi melalui halaman tracking.',
        ]);
    }

    /**
     * Regresi (orkestrator): keputusan kedua yang datang dengan instance tiket "basi" (mis. Admin dan tracking
     * publik bersamaan / klik ganda) harus ditolak dan hanya SATU approval yang tercatat; validasi dibaca ulang
     * dari database di dalam transaksi, bukan dari model yang dipegang pemanggil.
     */
    public function test_second_decision_with_stale_service_instance_is_rejected_and_only_one_approval_exists(): void
    {
        $owner = User::factory()->adminService()->create();
        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
        ]);
        ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 90000,
            'subtotal' => 90000,
            'approval_status' => ApprovalStatus::PENDING,
        ]);
        $staleCopy = Service::query()->findOrFail($ticket->id);

        $this->approvalService->recordWithSource($ticket, $owner, ['status' => ApprovalStatus::APPROVED->value], ApprovalSource::ADMIN);

        $this->assertSame(ServiceStatus::MENUNGGU_PERSETUJUAN, $staleCopy->status, 'instance basi masih mengira tiket menunggu persetujuan');

        try {
            $this->approvalService->recordWithSource($staleCopy, $owner, ['status' => ApprovalStatus::REJECTED->value], ApprovalSource::CUSTOMER_TRACKING);
            $this->fail('Keputusan kedua seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('Approval pelanggan hanya dapat dicatat setelah estimasi disiapkan.', $e->errors()['approval'][0]);
        }

        $this->assertSame(1, CustomerApproval::query()->where('service_id', $ticket->id)->count());
        $this->assertSame(ServiceStatus::PROSES, $ticket->refresh()->status);
    }
}
