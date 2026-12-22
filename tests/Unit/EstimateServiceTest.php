<?php

namespace Tests\Unit;

use App\Enums\ApprovalStatus;
use App\Enums\DiagnosisSubmission;
use App\Enums\ItemType;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\CustomerApproval;
use App\Models\CustomerApprovalItem;
use App\Models\Diagnosis;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use App\Services\EstimateService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class EstimateServiceTest extends TestCase
{
    use RefreshDatabase;

    private EstimateService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(EstimateService::class);
    }

    /**
     * SPEC 04 — COMPONENT dicatat tanpa harga, terkait diagnosis SUBMITTED/REVIEWED,
     * SERVICE menghitung subtotal = qty * unit_price, Kepala Toko dicatat sebagai ADMIN_SERVICE.
     */
    public function test_add_component_and_service_fee_persist_expected_values_and_role(): void
    {
        $owner = User::factory()->adminService()->create();
        $kepala = User::factory()->kepalaToko()->create();
        $tech = User::factory()->teknisi()->create();

        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
        ]);
        $diagnosis = Diagnosis::factory()->for($ticket)->submitted()->create([
            'technician_id' => $tech->id,
        ]);

        // Komponen oleh pemilik: unit_price & subtotal selalu NULL meski input mengandung angka.
        $component = $this->service->addItem($ticket, $owner, [
            'item_type' => ItemType::COMPONENT->value,
            'diagnosis_id' => $diagnosis->id,
            'item_name' => '  SSD NVMe 512GB  ',
            'description' => '  Original garansi resmi  ',
            'qty' => 2,
            'unit_price' => 999999,
        ]);

        $this->assertSame(ItemType::COMPONENT, $component->item_type);
        $this->assertSame($diagnosis->id, $component->diagnosis_id);
        $this->assertSame('SSD NVMe 512GB', $component->item_name);
        $this->assertSame('Original garansi resmi', $component->description);
        $this->assertSame(2, $component->qty);
        $this->assertNull($component->unit_price);
        $this->assertNull($component->subtotal);
        $this->assertSame(Role::ADMIN_SERVICE, $component->created_by_role);
        $this->assertSame(ApprovalStatus::PENDING, $component->approval_status);
        $this->assertFalse($component->is_locked);

        // Biaya jasa oleh Kepala Toko: subtotal = qty * unit_price & created_by_role = ADMIN_SERVICE.
        $fee = $this->service->addItem($ticket, $kepala, [
            'item_type' => ItemType::SERVICE->value,
            'item_name' => 'Jasa pemasangan & install OS',
            'description' => '   ',
            'qty' => 3,
            'unit_price' => 125000,
        ]);

        $this->assertSame(ItemType::SERVICE, $fee->item_type);
        $this->assertSame(3, $fee->qty);
        $this->assertSame(125000, $fee->unit_price);
        $this->assertSame(375000, $fee->subtotal);
        $this->assertNull($fee->description);
        $this->assertSame(Role::ADMIN_SERVICE, $fee->created_by_role);
        $this->assertSame(ApprovalStatus::PENDING, $fee->approval_status);
        $this->assertFalse($fee->is_locked);
    }

    /**
     * SPEC 04 — Database CHECK constraint menolak COMPONENT yang diberi harga.
     */
    public function test_database_rejects_component_with_price(): void
    {
        $ticket = Service::factory()->create();

        $this->expectException(QueryException::class);

        ServiceItem::query()->create([
            'service_id' => $ticket->id,
            'diagnosis_id' => null,
            'item_type' => ItemType::COMPONENT,
            'item_name' => 'RAM 8GB',
            'qty' => 1,
            'unit_price' => 350000,
            'subtotal' => 350000,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);
    }

    /**
     * SPEC 01 & SPEC 04 — Teknisi dan admin bukan pemilik ditolak dengan pesan persis.
     */
    public function test_authorization_rejects_technician_and_other_admin_with_exact_messages(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Penerima']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Rudi Admin']);
        $tech = User::factory()->teknisi()->create();

        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
        ]);
        $diagnosis = Diagnosis::factory()->for($ticket)->submitted()->create(['technician_id' => $tech->id]);

        // Teknisi mencoba tambah item -> 403 pesan persis asli.
        try {
            $this->service->addItem($ticket, $tech, [
                'item_type' => ItemType::SERVICE->value,
                'item_name' => 'Jasa ilegal',
                'qty' => 1,
                'unit_price' => 50000,
            ]);
            $this->fail('Expected AuthorizationException for technician');
        } catch (AuthorizationException $e) {
            $this->assertSame('Teknisi hanya menangani diagnosis dan progress pengerjaan.', $e->getMessage());
        }

        // Admin lain mencoba tambah item -> 403 pesan kepemilikan persis asli.
        try {
            $this->service->addItem($ticket, $otherAdmin, [
                'item_type' => ItemType::COMPONENT->value,
                'diagnosis_id' => $diagnosis->id,
                'item_name' => 'Baterai',
                'qty' => 1,
            ]);
            $this->fail('Expected AuthorizationException for non-owner admin');
        } catch (AuthorizationException $e) {
            $this->assertSame(
                'Tiket ini ditangani Siti Penerima. Hanya Siti Penerima atau Kepala Toko yang dapat melanjutkan.',
                $e->getMessage(),
            );
        }
    }

    /**
     * SPEC 04 — Seluruh pesan galat validasi addItem untuk COMPONENT dan SERVICE.
     */
    public function test_add_item_enforces_all_spec_04_error_messages(): void
    {
        $owner = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();

        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
        ]);
        $otherTicket = Service::factory()->create(['created_by' => $owner->id]);

        $draftDiag = Diagnosis::factory()->for($ticket)->create([
            'technician_id' => $tech->id,
            'submission_status' => DiagnosisSubmission::DRAFT,
        ]);
        $submittedDiag = Diagnosis::factory()->for($ticket)->submitted()->create([
            'technician_id' => $tech->id,
        ]);
        $otherDiag = Diagnosis::factory()->for($otherTicket)->submitted()->create([
            'technician_id' => $tech->id,
        ]);

        // 1) COMPONENT tanpa diagnosis_id
        $this->assertEstimateValidationError(
            fn () => $this->service->addItem($ticket, $owner, [
                'item_type' => ItemType::COMPONENT->value,
                'item_name' => 'Thermal Paste',
                'qty' => 1,
            ]),
            'Komponen wajib dikaitkan dengan diagnosis.',
        );

        // 2) Diagnosis tidak sesuai dengan service
        $this->assertEstimateValidationError(
            fn () => $this->service->addItem($ticket, $owner, [
                'item_type' => ItemType::COMPONENT->value,
                'diagnosis_id' => $otherDiag->id,
                'item_name' => 'Thermal Paste',
                'qty' => 1,
            ]),
            'Diagnosis tidak sesuai dengan service.',
        );

        // 3) COMPONENT pada diagnosis masih DRAFT
        $this->assertEstimateValidationError(
            fn () => $this->service->addItem($ticket, $owner, [
                'item_type' => ItemType::COMPONENT->value,
                'diagnosis_id' => $draftDiag->id,
                'item_name' => 'Thermal Paste',
                'qty' => 1,
            ]),
            'Komponen hanya dapat ditambahkan setelah diagnosis diajukan teknisi.',
        );

        // 4) SERVICE tanpa unit_price
        $this->assertEstimateValidationError(
            fn () => $this->service->addItem($ticket, $owner, [
                'item_type' => ItemType::SERVICE->value,
                'item_name' => 'Install OS',
                'qty' => 1,
            ]),
            'Biaya jasa wajib memiliki unit price.',
        );

        // 5) COMPONENT pada tiket terminal
        $ticket->update(['status' => ServiceStatus::SELESAI]);
        $this->assertEstimateValidationError(
            fn () => $this->service->addItem($ticket->refresh(), $owner, [
                'item_type' => ItemType::COMPONENT->value,
                'diagnosis_id' => $submittedDiag->id,
                'item_name' => 'Thermal Paste',
                'qty' => 1,
            ]),
            'Tiket selesai tidak dapat ditambahkan komponen.',
        );

        // 6) SERVICE pada tiket terminal -> ServiceFeeGuard
        $this->assertEstimateValidationError(
            fn () => $this->service->addItem($ticket->refresh(), $owner, [
                'item_type' => ItemType::SERVICE->value,
                'item_name' => 'Jasa tambahan',
                'qty' => 1,
                'unit_price' => 50000,
            ]),
            'Biaya jasa tidak dapat ditambah atau diubah setelah tiket selesai/ditutup.',
        );
    }

    /**
     * SPEC 04 — Revisi biaya jasa (PUT) membuka lock, reset ke PENDING, dan memindahkan tiket ke MENUNGGU_PERSETUJUAN.
     */
    public function test_update_service_fee_rules_and_success_transition(): void
    {
        $owner = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();

        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
        ]);
        $diag = Diagnosis::factory()->for($ticket)->reviewed()->create(['technician_id' => $tech->id]);

        $component = ServiceItem::factory()->for($ticket)->component()->create([
            'diagnosis_id' => $diag->id,
            'created_by_role' => Role::ADMIN_SERVICE,
        ]);
        $lockedApproved = ServiceItem::factory()->for($ticket)->approved()->locked()->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);
        $revisionFee = ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Ganti keyboard lama',
            'qty' => 1,
            'unit_price' => 200000,
            'subtotal' => 200000,
            'approval_status' => ApprovalStatus::REVISION_REQUESTED,
            'is_locked' => false,
        ]);

        // 1) Item tak ada -> 404
        try {
            $this->service->updateServiceFee(null, $owner, [
                'item_name' => 'Tes',
                'qty' => 1,
                'unit_price' => 10000,
            ]);
            $this->fail('Expected NotFoundHttpException');
        } catch (NotFoundHttpException $e) {
            $this->assertSame('Item jasa tidak ditemukan.', $e->getMessage());
        }

        // 2) Item COMPONENT -> ditolak
        $this->assertEstimateValidationError(
            fn () => $this->service->updateServiceFee($component, $owner, [
                'item_name' => 'Ubah komponen',
                'qty' => 1,
                'unit_price' => 10000,
            ]),
            'Hanya item jasa yang dapat direvisi Admin Service.',
        );

        // 3) Item SERVICE locked & bukan REVISION_REQUESTED -> ditolak
        $this->assertEstimateValidationError(
            fn () => $this->service->updateServiceFee($lockedApproved, $owner, [
                'item_name' => 'Ubah final',
                'qty' => 1,
                'unit_price' => 120000,
            ]),
            'Item jasa yang sudah final tidak dapat direvisi.',
        );

        // 4) Item REVISION_REQUESTED -> berhasil direvisi, tiket ke MENUNGGU_PERSETUJUAN + riwayat
        $updated = $this->service->updateServiceFee($revisionFee, $owner, [
            'item_name' => 'Ganti keyboard revisi',
            'description' => 'Diskon pelanggan tetap',
            'qty' => 2,
            'unit_price' => 150000,
        ]);

        $this->assertSame('Ganti keyboard revisi', $updated->item_name);
        $this->assertSame('Diskon pelanggan tetap', $updated->description);
        $this->assertSame(2, $updated->qty);
        $this->assertSame(150000, $updated->unit_price);
        $this->assertSame(300000, $updated->subtotal);
        $this->assertSame(ApprovalStatus::PENDING, $updated->approval_status);
        $this->assertFalse($updated->is_locked);

        $this->assertSame(ServiceStatus::MENUNGGU_PERSETUJUAN, $ticket->refresh()->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $ticket->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN->value,
            'note' => 'Admin Service merevisi estimasi biaya jasa.',
            'changed_by' => $owner->id,
        ]);
    }

    /**
     * SPEC 04 — Hapus item: hanya PENDING tanpa histori approval; memperbarui updated_at + riwayat status sama.
     */
    public function test_delete_item_enforces_guards_updates_timestamp_and_records_same_status_history(): void
    {
        $owner = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();

        $pastTime = Carbon::create(2026, 1, 10, 8, 0, 0, 'Asia/Makassar');
        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
            'updated_at' => $pastTime,
        ]);
        $diag = Diagnosis::factory()->for($ticket)->submitted()->create(['technician_id' => $tech->id]);

        $pendingComponent = ServiceItem::factory()->for($ticket)->component()->create([
            'diagnosis_id' => $diag->id,
            'item_name' => 'Kipas CPU',
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);
        $pendingFee = ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Jasa Cleaning',
            'qty' => 1,
            'unit_price' => 75000,
            'subtotal' => 75000,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);

        // 1) Item tak ada -> 404
        try {
            $this->service->deleteItem(null, $owner);
            $this->fail('Expected NotFoundHttpException');
        } catch (NotFoundHttpException $e) {
            $this->assertSame('Item estimasi tidak ditemukan.', $e->getMessage());
        }

        // 2) Hapus komponen pending -> terhapus, updated_at naik, riwayat status sama
        $this->service->deleteItem($pendingComponent, $owner);
        $this->assertDatabaseMissing('service_items', ['id' => $pendingComponent->id]);
        $this->assertTrue($ticket->refresh()->updated_at->greaterThan($pastTime));
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $ticket->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN->value,
            'note' => 'Kebutuhan komponen dihapus: Kipas CPU.',
            'changed_by' => $owner->id,
        ]);

        // 3) Hapus biaya jasa pending -> terhapus + riwayat status sama
        $this->service->deleteItem($pendingFee, $owner);
        $this->assertDatabaseMissing('service_items', ['id' => $pendingFee->id]);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $ticket->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN->value,
            'note' => 'Biaya jasa dihapus: Jasa Cleaning.',
            'changed_by' => $owner->id,
        ]);

        // 4) Item PENDING yang pernah muncul di customer_approval_items -> ditolak!
        $reopenedFee = ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Jasa Pernah Diajukan',
            'qty' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);
        $approval = CustomerApproval::factory()->for($ticket)->create([
            'confirmed_by' => $owner->id,
            'status' => ApprovalStatus::REVISION_REQUESTED,
        ]);
        CustomerApprovalItem::query()->create([
            'approval_id' => $approval->id,
            'service_item_id' => $reopenedFee->id,
            'item_type_snapshot' => ItemType::SERVICE,
            'item_name_snapshot' => $reopenedFee->item_name,
            'qty_snapshot' => 1,
            'unit_price_snapshot' => 100000,
            'subtotal_snapshot' => 100000,
            'decision' => ApprovalStatus::REVISION_REQUESTED,
        ]);

        $this->assertEstimateValidationError(
            fn () => $this->service->deleteItem($reopenedFee, $owner),
            'Item yang sudah masuk histori approval tidak dapat dihapus.',
        );
        $this->assertDatabaseHas('service_items', ['id' => $reopenedFee->id]);

        // 5) Hapus biaya jasa saat transaksi sudah lunas -> ditolak ServiceFeeGuard
        $lunasTicket = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::PROSES,
        ]);
        ServiceItem::factory()->for($lunasTicket)->approved()->locked()->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 150000,
            'subtotal' => 150000,
        ]);
        Payment::factory()->for($lunasTicket)->create([
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'amount' => 150000,
        ]);
        $extraPendingFee = ServiceItem::factory()->for($lunasTicket)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 50000,
            'subtotal' => 50000,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);

        $this->assertEstimateValidationError(
            fn () => $this->service->deleteItem($extraPendingFee, $owner),
            'Biaya jasa tidak dapat ditambah atau diubah setelah transaksi lunas.',
        );

        // 6) Hapus komponen pada tiket terminal -> ditolak
        $terminalTicket = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::SELESAI,
        ]);
        $terminalComp = ServiceItem::factory()->for($terminalTicket)->component()->create([
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);

        $this->assertEstimateValidationError(
            fn () => $this->service->deleteItem($terminalComp, $owner),
            'Komponen pada tiket selesai tidak dapat dihapus.',
        );
    }

    /**
     * SPEC 03 & SPEC 04 — prepare (Siapkan Estimasi): butuh diagnosis SUBMITTED + minimal 1 biaya jasa PENDING.
     */
    public function test_prepare_validates_status_and_pending_service_fee_then_transitions(): void
    {
        $owner = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();

        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
        ]);

        $draftDiag = Diagnosis::factory()->for($ticket)->create([
            'technician_id' => $tech->id,
            'submission_status' => DiagnosisSubmission::DRAFT,
        ]);
        $submittedDiag = Diagnosis::factory()->for($ticket)->submitted()->create([
            'technician_id' => $tech->id,
        ]);

        // 1) Diagnosis tak ada -> 404
        try {
            $this->service->prepare(null, $owner);
            $this->fail('Expected NotFoundHttpException');
        } catch (NotFoundHttpException $e) {
            $this->assertSame('Diagnosis tidak ditemukan.', $e->getMessage());
        }

        // 2) Diagnosis bukan SUBMITTED -> ditolak
        $this->assertEstimateValidationError(
            fn () => $this->service->prepare($draftDiag, $owner),
            'Hanya diagnosis SUBMITTED yang dapat disiapkan estimasinya.',
        );

        // 3) Hanya ada komponen PENDING tanpa biaya jasa PENDING -> ditolak
        ServiceItem::factory()->for($ticket)->component()->create([
            'diagnosis_id' => $submittedDiag->id,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::PENDING,
        ]);
        $this->assertEstimateValidationError(
            fn () => $this->service->prepare($submittedDiag, $owner),
            'Tambahkan minimal satu biaya jasa sebelum menyiapkan estimasi.',
        );

        // 4) Setelah ada biaya jasa PENDING -> REVIEWED + reviewed_at + MENUNGGU_PERSETUJUAN + riwayat
        ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 180000,
            'subtotal' => 180000,
            'approval_status' => ApprovalStatus::PENDING,
        ]);

        $reviewed = $this->service->prepare($submittedDiag, $owner);

        $this->assertSame(DiagnosisSubmission::REVIEWED, $reviewed->submission_status);
        $this->assertNotNull($reviewed->reviewed_at);
        $this->assertSame(ServiceStatus::MENUNGGU_PERSETUJUAN, $ticket->refresh()->status);
        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $ticket->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN->value,
            'note' => 'Admin Service menyiapkan estimasi biaya jasa.',
            'changed_by' => $owner->id,
        ]);

        // 5) Diagnosis yang sudah REVIEWED ditolak bila dipanggil ulang
        $this->assertEstimateValidationError(
            fn () => $this->service->prepare($reviewed, $owner),
            'Hanya diagnosis SUBMITTED yang dapat disiapkan estimasinya.',
        );
    }

    private function assertEstimateValidationError(callable $callback, string $expectedMessage): void
    {
        try {
            $callback();
            $this->fail("Expected ValidationException with message: {$expectedMessage}");
        } catch (ValidationException $e) {
            $this->assertSame('estimate', $e->errorBag);
            $this->assertSame($expectedMessage, $e->validator->errors()->first());
        }
    }

    /**
     * Keputusan D-12: mengubah biaya jasa PENDING saat masih ada diagnosis SUBMITTED (estimasi belum disiapkan)
     * tidak boleh melompati langkah "Siapkan Approval": status tiket tidak berubah dan tidak ada riwayat "merevisi".
     */
    public function test_editing_pending_fee_before_estimate_is_prepared_does_not_skip_prepare_step(): void
    {
        $owner = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();
        $ticket = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
        ]);
        Diagnosis::factory()->for($ticket)->create([
            'technician_id' => $tech->id,
            'submission_status' => DiagnosisSubmission::SUBMITTED,
        ]);
        $fee = ServiceItem::factory()->for($ticket)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);

        $updated = $this->service->updateServiceFee($fee, $owner, ['item_name' => 'Jasa diperbarui', 'qty' => 2, 'unit_price' => 120000]);

        $this->assertSame(240000, $updated->subtotal);
        $this->assertSame(ServiceStatus::MENUNGGU_REVIEW_ADMIN, $ticket->refresh()->status);
        $this->assertDatabaseMissing('service_status_history', [
            'service_id' => $ticket->id,
            'note' => 'Admin Service merevisi estimasi biaya jasa.',
        ]);
    }
}
