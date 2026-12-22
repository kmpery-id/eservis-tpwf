<?php

namespace Tests\Unit;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\Diagnosis;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use App\Services\EstimateService;
use App\Services\FinancialSummary;
use App\Services\PaymentService;
use App\Services\ServiceFeeGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    private PaymentService $paymentService;

    private EstimateService $estimateService;

    private ServiceFeeGuard $feeGuard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paymentService = app(PaymentService::class);
        $this->estimateService = app(EstimateService::class);
        $this->feeGuard = app(ServiceFeeGuard::class);
    }

    /**
     * SPEC 04 — Pembayaran sebagian -> SEBAGIAN, pelunasan pas -> LUNAS,
     * dan overpaid tidak mungkin terjadi lewat non-refund.
     */
    public function test_records_partial_then_final_payment_and_blocks_overpayment(): void
    {
        $owner = User::factory()->adminService()->create();
        $service = $this->createApprovedService($owner, 300000);

        // 1) Pembayaran sebagian (default payment_type = PAYMENT bila tidak dikirim)
        $first = $this->paymentService->record($service, $owner, [
            'amount' => 100000,
            'payment_method' => PaymentMethod::CASH->value,
            'note' => 'Cicilan pertama',
        ]);

        $this->assertSame(PaymentType::PAYMENT, $first['payment']->payment_type);
        $this->assertSame(PaymentMethod::CASH, $first['payment']->payment_method);
        $this->assertSame(100000, $first['payment']->amount);
        $this->assertSame($owner->id, $first['payment']->received_by);
        $this->assertNotNull($first['payment']->paid_at);
        $this->assertSame('Cicilan pertama', $first['payment']->note);
        $this->assertSame(300000, $first['financialSummary']->serviceCost);
        $this->assertSame(100000, $first['financialSummary']->paid);
        $this->assertSame(200000, $first['financialSummary']->remaining);
        $this->assertSame(0, $first['financialSummary']->overpaid);
        $this->assertSame(FinancialSummary::STATUS_SEBAGIAN, $first['financialSummary']->paymentStatus);

        // 2) Melebihi sisa tagihan ditolak dengan pesan persis asli
        try {
            $this->paymentService->record($service, $owner, [
                'amount' => 200001,
                'payment_type' => PaymentType::FINAL_PAYMENT->value,
                'payment_method' => PaymentMethod::TRANSFER->value,
            ]);
            $this->fail('Expected ValidationException when amount exceeds remaining');
        } catch (ValidationException $e) {
            $this->assertSame('payment', $e->errorBag);
            $this->assertSame(
                'Nominal pembayaran melebihi sisa tagihan jasa.',
                $e->validator->errors()->first(),
            );
        }

        // 3) Pelunasan pas sisa -> LUNAS
        $second = $this->paymentService->record($service, $owner, [
            'amount' => 200000,
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
            'payment_method' => PaymentMethod::QRIS->value,
            'note' => 'Pelunasan biaya jasa service.',
        ]);

        $this->assertSame(PaymentType::FINAL_PAYMENT, $second['payment']->payment_type);
        $this->assertSame(PaymentMethod::QRIS, $second['payment']->payment_method);
        $this->assertSame(300000, $second['financialSummary']->paid);
        $this->assertSame(0, $second['financialSummary']->remaining);
        $this->assertSame(0, $second['financialSummary']->overpaid);
        $this->assertSame(FinancialSummary::STATUS_LUNAS, $second['financialSummary']->paymentStatus);

        // 4) Setelah LUNAS, pembayaran non-refund tambahan tidak bisa membuat overpaid
        try {
            $this->paymentService->record($service, $owner, [
                'amount' => 1,
                'payment_type' => PaymentType::PAYMENT->value,
                'payment_method' => PaymentMethod::CASH->value,
            ]);
            $this->fail('Expected ValidationException when service is already LUNAS');
        } catch (ValidationException $e) {
            $this->assertSame('payment', $e->errorBag);
            $this->assertSame(
                'Nominal pembayaran melebihi sisa tagihan jasa.',
                $e->validator->errors()->first(),
            );
        }

        $this->assertSame(2, Payment::query()->where('service_id', $service->id)->count());
    }

    /**
     * SPEC 04 — Refund mengurangi paid, bisa mengembalikan status ke SEBAGIAN lalu BELUM_BAYAR,
     * dan menolak nominal refund yang melebihi total pembayaran bersih.
     */
    public function test_refund_reduces_paid_reverts_status_and_blocks_excess_refund(): void
    {
        $owner = User::factory()->adminService()->create();
        $service = $this->createApprovedService($owner, 250000);

        $this->paymentService->record($service, $owner, [
            'amount' => 250000,
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
            'payment_method' => PaymentMethod::TRANSFER->value,
        ]);

        // Refund melebihi total bayar bersih -> ditolak
        try {
            $this->paymentService->record($service, $owner, [
                'amount' => 250001,
                'payment_type' => PaymentType::REFUND->value,
                'payment_method' => PaymentMethod::CASH->value,
            ]);
            $this->fail('Expected ValidationException when refund exceeds net paid');
        } catch (ValidationException $e) {
            $this->assertSame('payment', $e->errorBag);
            $this->assertSame(
                'Refund tidak boleh melebihi total pembayaran bersih.',
                $e->validator->errors()->first(),
            );
        }

        // Refund sebagian -> kembali SEBAGIAN
        $partialRefund = $this->paymentService->record($service, $owner, [
            'amount' => 100000,
            'payment_type' => PaymentType::REFUND->value,
            'payment_method' => PaymentMethod::CASH->value,
            'note' => 'Koreksi potongan diskon',
        ]);

        $this->assertSame(PaymentType::REFUND, $partialRefund['payment']->payment_type);
        $this->assertSame(150000, $partialRefund['financialSummary']->paid);
        $this->assertSame(100000, $partialRefund['financialSummary']->remaining);
        $this->assertSame(FinancialSummary::STATUS_SEBAGIAN, $partialRefund['financialSummary']->paymentStatus);

        // Refund melebihi sisa paid bersih (150.000) -> ditolak
        try {
            $this->paymentService->record($service, $owner, [
                'amount' => 150001,
                'payment_type' => PaymentType::REFUND->value,
                'payment_method' => PaymentMethod::CASH->value,
            ]);
            $this->fail('Expected ValidationException when second refund exceeds remaining paid');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Refund tidak boleh melebihi total pembayaran bersih.',
                $e->validator->errors()->first(),
            );
        }

        // Refund seluruh sisa paid (150.000) -> kembali BELUM_BAYAR
        $fullRefund = $this->paymentService->record($service, $owner, [
            'amount' => 150000,
            'payment_type' => PaymentType::REFUND->value,
            'payment_method' => PaymentMethod::TRANSFER->value,
            'note' => 'Refund penuh',
        ]);

        $this->assertSame(0, $fullRefund['financialSummary']->paid);
        $this->assertSame(250000, $fullRefund['financialSummary']->remaining);
        $this->assertSame(FinancialSummary::STATUS_BELUM_BAYAR, $fullRefund['financialSummary']->paymentStatus);
    }

    /**
     * SPEC 04 — Seluruh pesan galat bisnis: tiket DIAMBIL, biaya jasa 0 (belum disetujui),
     * dan tiket Claim Garansi (TANPA_BIAYA).
     */
    public function test_rejects_picked_up_zero_cost_and_warranty_claim_with_exact_messages(): void
    {
        $owner = User::factory()->adminService()->create();

        // 1) Tiket DIAMBIL -> tolak baik pembayaran maupun refund
        $pickedUp = $this->createApprovedService($owner, 200000, ServiceStatus::DIAMBIL);
        Payment::factory()->for($pickedUp)->create([
            'amount' => 100000,
            'payment_type' => PaymentType::DP,
            'received_by' => $owner->id,
        ]);

        foreach ([PaymentType::PAYMENT, PaymentType::REFUND] as $type) {
            try {
                $this->paymentService->record($pickedUp, $owner, [
                    'amount' => 50000,
                    'payment_type' => $type->value,
                    'payment_method' => PaymentMethod::CASH->value,
                ]);
                $this->fail("Expected ValidationException for DIAMBIL ticket ({$type->value})");
            } catch (ValidationException $e) {
                $this->assertSame('payment', $e->errorBag);
                $this->assertSame(
                    'Service yang sudah diambil tidak dapat ditambah pembayaran baru.',
                    $e->validator->errors()->first(),
                );
            }
        }

        // 2) Biaya jasa 0 (belum ada item APPROVED & estimated_cost = 0, walau ada item PENDING/COMPONENT)
        $noBill = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
            'service_type' => Service::TYPE_GENERAL,
            'estimated_cost' => 0,
        ]);
        ServiceItem::factory()->for($noBill)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 150000,
            'subtotal' => 150000,
            'approval_status' => ApprovalStatus::PENDING,
        ]);

        try {
            $this->paymentService->record($noBill, $owner, [
                'amount' => 50000,
                'payment_type' => PaymentType::PAYMENT->value,
                'payment_method' => PaymentMethod::CASH->value,
            ]);
            $this->fail('Expected ValidationException when serviceCost is 0');
        } catch (ValidationException $e) {
            $this->assertSame('payment', $e->errorBag);
            $this->assertSame(
                'Belum ada tagihan biaya jasa yang perlu dibayar.',
                $e->validator->errors()->first(),
            );
        }

        // 3) Claim Garansi (TANPA_BIAYA) -> ditolak dengan pesan yang sama
        $warranty = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::CLAIM_GARANSI,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'estimated_cost' => 0,
        ]);
        $this->assertSame(FinancialSummary::STATUS_TANPA_BIAYA, FinancialSummary::forService($warranty)->paymentStatus);

        try {
            $this->paymentService->record($warranty, $owner, [
                'amount' => 10000,
                'payment_type' => PaymentType::PAYMENT->value,
                'payment_method' => PaymentMethod::CASH->value,
            ]);
            $this->fail('Expected ValidationException for Claim Garansi ticket');
        } catch (ValidationException $e) {
            $this->assertSame('payment', $e->errorBag);
            $this->assertSame(
                'Belum ada tagihan biaya jasa yang perlu dibayar.',
                $e->validator->errors()->first(),
            );
        }
    }

    /**
     * Validasi input di PaymentService: nominal 0, negatif, non-integer, jenis/metode tak valid.
     */
    public function test_rejects_invalid_amounts_payment_types_and_methods(): void
    {
        $owner = User::factory()->adminService()->create();
        $service = $this->createApprovedService($owner, 200000);

        foreach ([0, -50000, 12.5, '12.5', '0', '-10', 'abc', '', null, true] as $badAmount) {
            try {
                $this->paymentService->record($service, $owner, [
                    'amount' => $badAmount,
                    'payment_type' => PaymentType::PAYMENT->value,
                    'payment_method' => PaymentMethod::CASH->value,
                ]);
                $this->fail('Expected ValidationException for bad amount: '.var_export($badAmount, true));
            } catch (ValidationException $e) {
                $this->assertSame('payment', $e->errorBag);
                $this->assertArrayHasKey('amount', $e->errors());
            }
        }

        foreach (['INVALID', '', 'BONUS'] as $badType) {
            try {
                $this->paymentService->record($service, $owner, [
                    'amount' => 10000,
                    'payment_type' => $badType,
                    'payment_method' => PaymentMethod::CASH->value,
                ]);
                $this->fail("Expected ValidationException for bad payment_type: {$badType}");
            } catch (ValidationException $e) {
                $this->assertSame('payment', $e->errorBag);
                $this->assertArrayHasKey('payment_type', $e->errors());
            }
        }

        foreach (['CREDIT_CARD', '', null] as $badMethod) {
            try {
                $this->paymentService->record($service, $owner, [
                    'amount' => 10000,
                    'payment_type' => PaymentType::PAYMENT->value,
                    'payment_method' => $badMethod,
                ]);
                $this->fail('Expected ValidationException for bad payment_method: '.var_export($badMethod, true));
            } catch (ValidationException $e) {
                $this->assertSame('payment', $e->errorBag);
                $this->assertArrayHasKey('payment_method', $e->errors());
            }
        }

        $this->assertSame(0, Payment::query()->where('service_id', $service->id)->count());
    }

    /**
     * Paralel/atomik (regresi): dua record berturut-turut dengan instance tiket basi yang masing-masing
     * muat sendiri-sendiri tetapi melebihi sisa bila digabung -> yang kedua ditolak karena sisa tagihan
     * dihitung ulang dari database di dalam transaksi terkunci (lockForUpdate).
     */
    public function test_second_payment_with_stale_service_instance_cannot_exceed_remaining_or_paid(): void
    {
        $owner = User::factory()->adminService()->create();
        $service = $this->createApprovedService($owner, 200000);

        // Muat relasi payments pada dua instance sebelum transaksi agar keduanya "basi" (mengira paid = 0).
        $service->load(['items', 'payments']);
        $staleCopy = Service::query()->with(['items', 'payments'])->findOrFail($service->id);

        $this->assertSame(200000, FinancialSummary::forService($staleCopy)->remaining);

        // Transaksi pertama: Rp 150.000 (muat -> sisa tinggal Rp 50.000)
        $first = $this->paymentService->record($service, $owner, [
            'amount' => 150000,
            'payment_type' => PaymentType::PAYMENT->value,
            'payment_method' => PaymentMethod::CASH->value,
        ]);
        $this->assertSame(50000, $first['financialSummary']->remaining);

        // Instance basi masih mengira remaining = 200.000 di memori
        $this->assertSame(200000, FinancialSummary::forService($staleCopy)->remaining);

        // Transaksi kedua memakai instance basi dengan Rp 150.000 -> wajib ditolak!
        try {
            $this->paymentService->record($staleCopy, $owner, [
                'amount' => 150000,
                'payment_type' => PaymentType::PAYMENT->value,
                'payment_method' => PaymentMethod::TRANSFER->value,
            ]);
            $this->fail('Pembayaran kedua dengan instance basi seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('Nominal pembayaran melebihi sisa tagihan jasa.', $e->validator->errors()->first());
        }

        $this->assertSame(1, Payment::query()->where('service_id', $service->id)->count());
        $afterSummary = FinancialSummary::forService($service->fresh());
        $this->assertSame(150000, $afterSummary->paid);
        $this->assertSame(0, $afterSummary->overpaid);

        // Skenario sama untuk REFUND dengan instance basi yang mengira paid = 150.000
        $staleForRefund = Service::query()->with(['items', 'payments'])->findOrFail($service->id);
        $this->paymentService->record($service, $owner, [
            'amount' => 100000,
            'payment_type' => PaymentType::REFUND->value,
            'payment_method' => PaymentMethod::CASH->value,
        ]);

        try {
            $this->paymentService->record($staleForRefund, $owner, [
                'amount' => 100000,
                'payment_type' => PaymentType::REFUND->value,
                'payment_method' => PaymentMethod::CASH->value,
            ]);
            $this->fail('Refund kedua dengan instance basi seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('Refund tidak boleh melebihi total pembayaran bersih.', $e->validator->errors()->first());
        }

        $this->assertSame(50000, FinancialSummary::forService($service->fresh())->paid);
    }

    /**
     * Lintas-fitur: LUNAS dari biaya disetujui mengunci tambah/ubah/hapus jasa;
     * DP/sebagian tidak mengunci; refund yang menurunkan paid di bawah biaya membuka kunci lagi.
     */
    public function test_cross_feature_payment_lunas_locks_service_fees_and_refund_unlocks_them(): void
    {
        $owner = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();
        $service = $this->createApprovedService($owner, 200000, ServiceStatus::PROSES, $tech);
        Diagnosis::factory()->for($service)->reviewed()->create(['technician_id' => $tech->id]);

        $pendingFee = ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Biaya tambahan pending',
            'qty' => 1,
            'unit_price' => 50000,
            'subtotal' => 50000,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::PENDING,
            'is_locked' => false,
        ]);

        // 1) DP / bayar sebagian (Rp 100.000 dari Rp 200.000) -> TIDAK mengunci biaya jasa
        $this->paymentService->record($service, $owner, [
            'amount' => 100000,
            'payment_type' => PaymentType::DP->value,
            'payment_method' => PaymentMethod::CASH->value,
        ]);

        $this->assertTrue($this->feeGuard->isMutable($service->fresh()));
        $this->estimateService->updateServiceFee($pendingFee, $owner, [
            'item_name' => 'Biaya tambahan direvisi saat DP',
            'qty' => 1,
            'unit_price' => 60000,
            'description' => 'Masih bisa diubah',
        ]);
        $this->assertSame(60000, $pendingFee->refresh()->subtotal);

        // Kembalikan tiket ke PROSES agar fokus menguji guard LUNAS
        $service->update(['status' => ServiceStatus::PROSES]);

        // 2) Pelunasan pas Rp 100.000 -> LUNAS dari biaya APPROVED -> mengunci tambah, ubah, dan hapus jasa
        $this->paymentService->record($service, $owner, [
            'amount' => 100000,
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
            'payment_method' => PaymentMethod::TRANSFER->value,
        ]);

        $this->assertFalse($this->feeGuard->isMutable($service->fresh()));

        // Tambah jasa ditolak
        try {
            $this->estimateService->addItem($service, $owner, [
                'item_type' => ItemType::SERVICE->value,
                'item_name' => 'Jasa baru setelah lunas',
                'qty' => 1,
                'unit_price' => 25000,
            ]);
            $this->fail('Tambah biaya jasa seharusnya ditolak saat LUNAS.');
        } catch (ValidationException $e) {
            $this->assertSame(ServiceFeeGuard::ERROR_PAID_OFF, $e->validator->errors()->first());
        }

        // Ubah jasa ditolak
        try {
            $this->estimateService->updateServiceFee($pendingFee, $owner, [
                'item_name' => 'Coba edit saat lunas',
                'qty' => 1,
                'unit_price' => 70000,
            ]);
            $this->fail('Ubah biaya jasa seharusnya ditolak saat LUNAS.');
        } catch (ValidationException $e) {
            $this->assertSame(ServiceFeeGuard::ERROR_PAID_OFF, $e->validator->errors()->first());
        }

        // Hapus jasa ditolak
        try {
            $this->estimateService->deleteItem($pendingFee, $owner);
            $this->fail('Hapus biaya jasa seharusnya ditolak saat LUNAS.');
        } catch (ValidationException $e) {
            $this->assertSame(ServiceFeeGuard::ERROR_PAID_OFF, $e->validator->errors()->first());
        }

        // 3) Refund Rp 50.000 -> status kembali SEBAGIAN -> kunci biaya jasa terbuka kembali!
        $this->paymentService->record($service, $owner, [
            'amount' => 50000,
            'payment_type' => PaymentType::REFUND->value,
            'payment_method' => PaymentMethod::CASH->value,
            'note' => 'Koreksi pembayaran',
        ]);

        $this->assertTrue($this->feeGuard->isMutable($service->fresh()));

        $added = $this->estimateService->addItem($service, $owner, [
            'item_type' => ItemType::SERVICE->value,
            'item_name' => 'Jasa pasca refund',
            'qty' => 1,
            'unit_price' => 40000,
        ]);
        $this->assertSame(40000, $added->subtotal);

        $this->estimateService->deleteItem($pendingFee, $owner);
        $this->assertDatabaseMissing('service_items', ['id' => $pendingFee->id]);
    }

    /**
     * Otorisasi domain di PaymentService: Teknisi & Admin lain ditolak, Kepala Toko boleh.
     */
    public function test_enforces_ticket_ownership_and_role_authorization(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Owner']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Rudi Lain']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Budi Kepala']);
        $tech = User::factory()->teknisi()->create();

        $service = $this->createApprovedService($owner, 150000, ServiceStatus::PROSES, $tech);

        // Teknisi ditolak
        try {
            $this->paymentService->record($service, $tech, [
                'amount' => 50000,
                'payment_method' => PaymentMethod::CASH->value,
            ]);
            $this->fail('Expected AuthorizationException for technician');
        } catch (AuthorizationException $e) {
            $this->assertSame('Akses tidak diizinkan.', $e->getMessage());
        }

        // Admin lain ditolak dengan pesan kepemilikan persis
        try {
            $this->paymentService->record($service, $otherAdmin, [
                'amount' => 50000,
                'payment_method' => PaymentMethod::CASH->value,
            ]);
            $this->fail('Expected AuthorizationException for non-owner admin');
        } catch (AuthorizationException $e) {
            $this->assertSame(
                'Tiket ini ditangani Siti Owner. Hanya Siti Owner atau Kepala Toko yang dapat melanjutkan.',
                $e->getMessage(),
            );
        }

        // Kepala Toko diizinkan melanjutkan tiket milik Admin lain
        $result = $this->paymentService->record($service, $kepala, [
            'amount' => 150000,
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
            'payment_method' => PaymentMethod::QRIS->value,
        ]);

        $this->assertSame($kepala->id, $result['payment']->received_by);
        $this->assertSame(FinancialSummary::STATUS_LUNAS, $result['financialSummary']->paymentStatus);
    }

    private function createApprovedService(
        User $owner,
        int $approvedCost,
        ServiceStatus $status = ServiceStatus::PROSES,
        ?User $tech = null,
    ): Service {
        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech?->id,
            'status' => $status,
            'service_type' => Service::TYPE_GENERAL,
            'estimated_cost' => 0,
        ]);

        ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Biaya jasa disetujui',
            'qty' => 1,
            'unit_price' => $approvedCost,
            'subtotal' => $approvedCost,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);

        return $service;
    }
}
