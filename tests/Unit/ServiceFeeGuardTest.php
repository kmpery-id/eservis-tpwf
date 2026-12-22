<?php

namespace Tests\Unit;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Services\ServiceFeeGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServiceFeeGuardTest extends TestCase
{
    use RefreshDatabase;

    private ServiceFeeGuard $guard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guard = app(ServiceFeeGuard::class);
    }

    /**
     * SPEC 04 — Guard kunci biaya jasa (aturan 1): semua status terminal mengunci biaya jasa.
     */
    public function test_blocks_all_terminal_statuses_with_exact_spec_04_message(): void
    {
        $terminalStatuses = [
            ServiceStatus::SELESAI,
            ServiceStatus::MENUNGGU_DIAMBIL,
            ServiceStatus::DIAMBIL,
            ServiceStatus::DITOLAK_PELANGGAN,
            ServiceStatus::DIBATALKAN,
            ServiceStatus::CLAIM_GARANSI,
        ];

        foreach ($terminalStatuses as $status) {
            $service = Service::factory()->create(['status' => $status]);

            $this->assertFalse($this->guard->isMutable($service));

            try {
                $this->guard->assertMutable($service);
                $this->fail("Expected ValidationException for terminal status {$status->value}");
            } catch (ValidationException $e) {
                $this->assertSame('estimate', $e->errorBag);
                $this->assertSame(
                    'Biaya jasa tidak dapat ditambah atau diubah setelah tiket selesai/ditutup.',
                    $e->validator->errors()->first(),
                );
            }
        }
    }

    /**
     * SPEC 04 — Guard kunci biaya jasa (aturan 2): sumber APPROVED dan status bayar LUNAS mengunci biaya jasa.
     */
    public function test_locks_when_approved_service_fees_are_paid_in_full_lunas(): void
    {
        $service = Service::factory()->create([
            'status' => ServiceStatus::PROSES,
            'estimated_cost' => 0,
        ]);

        ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 250000,
            'subtotal' => 250000,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);

        Payment::factory()->for($service)->create([
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'amount' => 250000,
        ]);

        $this->assertFalse($this->guard->isMutable($service));

        try {
            $this->guard->assertMutable($service);
            $this->fail('Expected ValidationException when APPROVED cost is LUNAS');
        } catch (ValidationException $e) {
            $this->assertSame('estimate', $e->errorBag);
            $this->assertSame(
                'Biaya jasa tidak dapat ditambah atau diubah setelah transaksi lunas.',
                $e->validator->errors()->first(),
            );
        }
    }

    /**
     * SPEC 04 — DP atau pembayaran sebagian (SEBAGIAN) tidak mengunci biaya jasa.
     */
    public function test_partial_payment_and_dp_do_not_lock_service_fees(): void
    {
        $service = Service::factory()->create([
            'status' => ServiceStatus::PROSES,
            'estimated_cost' => 0,
        ]);

        ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 300000,
            'subtotal' => 300000,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::APPROVED,
        ]);

        Payment::factory()->for($service)->create([
            'payment_type' => PaymentType::DP,
            'amount' => 100000,
        ]);

        $this->assertTrue($this->guard->isMutable($service));
        $this->guard->assertMutable($service);
        $this->assertTrue(true);
    }

    /**
     * SPEC 04 — Biaya nol tidak pernah LUNAS sehingga tidak mengunci biaya jasa.
     */
    public function test_zero_approved_cost_is_never_lunas_and_remains_mutable(): void
    {
        $service = Service::factory()->create([
            'status' => ServiceStatus::PROSES,
            'estimated_cost' => 0,
        ]);

        ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 0,
            'subtotal' => 0,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::APPROVED,
        ]);

        $this->assertTrue($this->guard->isMutable($service));
        $this->guard->assertMutable($service);
        $this->assertTrue(true);
    }

    /**
     * SPEC 04 — Estimasi awal lama (costSource = ESTIMATE) meski dibayar penuh tidak mengunci biaya jasa.
     */
    public function test_legacy_estimate_paid_in_full_does_not_lock_service_fees(): void
    {
        $service = Service::factory()->create([
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
            'estimated_cost' => 200000,
        ]);

        Payment::factory()->for($service)->create([
            'payment_type' => PaymentType::DP,
            'amount' => 200000,
        ]);

        $this->assertTrue($this->guard->isMutable($service));
        $this->guard->assertMutable($service);
        $this->assertTrue(true);
    }

    /**
     * SPEC 04 — Setelah refund menurunkan pembayaran di bawah total disetujui, biaya kembali dapat diubah.
     */
    public function test_refund_bringing_paid_below_approved_cost_unlocks_service_fees(): void
    {
        $service = Service::factory()->create([
            'status' => ServiceStatus::PROSES,
            'estimated_cost' => 0,
        ]);

        ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 200000,
            'subtotal' => 200000,
            'created_by_role' => Role::ADMIN_SERVICE,
            'approval_status' => ApprovalStatus::APPROVED,
        ]);

        Payment::factory()->for($service)->create([
            'payment_type' => PaymentType::PAYMENT,
            'amount' => 200000,
        ]);

        $this->assertFalse($this->guard->isMutable($service));

        Payment::factory()->for($service)->create([
            'payment_type' => PaymentType::REFUND,
            'amount' => 50000,
        ]);

        $this->assertTrue($this->guard->isMutable($service));
        $this->guard->assertMutable($service);
        $this->assertTrue(true);
    }
}
