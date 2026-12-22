<?php

namespace Tests\Feature;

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
use App\Services\ServiceFeeGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_route_authorization_blocks_guests_technicians_and_other_admins(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Penerima']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Rudi Admin']);
        $tech = User::factory()->teknisi()->create();

        $service = $this->createApprovedService($owner, 200000);

        $payload = [
            'amount' => 50000,
            'payment_type' => PaymentType::PAYMENT->value,
            'payment_method' => PaymentMethod::CASH->value,
        ];

        // 1) Tamu -> redirect /login
        $this->post(route('services.payments.store', $service), $payload)
            ->assertRedirect('/login');

        // 2) Teknisi -> redirect /dashboard (gerbang office)
        $this->actingAsActiveUser($tech);
        $this->post(route('services.payments.store', $service), $payload)
            ->assertRedirect('/dashboard');

        // 3) Admin lain -> 403 pesan kepemilikan persis asli
        $this->actingAsActiveUser($otherAdmin);
        $response = $this->post(route('services.payments.store', $service), $payload);
        $response->assertForbidden();
        $this->assertSame(
            'Tiket ini ditangani Siti Penerima. Hanya Siti Penerima atau Kepala Toko yang dapat melanjutkan.',
            $response->exception?->getMessage(),
        );

        $this->assertSame(0, Payment::query()->where('service_id', $service->id)->count());
    }

    public function test_full_http_payment_flow_formatted_nominal_actor_label_and_cross_feature_lock(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Admin']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Budi Kepala']);
        $tech = User::factory()->teknisi()->create();

        $service = $this->createApprovedService($owner, 250000, ServiceStatus::PROSES, $tech);
        Diagnosis::factory()->for($service)->reviewed()->create(['technician_id' => $tech->id]);

        // 1) Admin pemilik mencatat pembayaran sebagian dengan nominal berformat ribuan
        $this->actingAsActiveUser($owner);
        $this->post(route('services.payments.store', $service), [
            'amount' => '100.000',
            'payment_type' => PaymentType::PAYMENT->value,
            'payment_method' => PaymentMethod::QRIS->value,
            'note' => 'Cicilan pertama',
            'back' => '/services?status=PROSES',
        ])
            ->assertRedirect(route('services.show', ['service' => $service, 'back' => '/services?status=PROSES']))
            ->assertSessionHas('status', 'Pembayaran berhasil dicatat.');

        $this->assertDatabaseHas('payments', [
            'service_id' => $service->id,
            'amount' => 100000,
            'payment_type' => PaymentType::PAYMENT->value,
            'payment_method' => PaymentMethod::QRIS->value,
            'received_by' => $owner->id,
        ]);

        // Saat masih SEBAGIAN, panel Detail & Pembayaran menunjukkan angka benar dan biaya jasa belum terkunci
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Rp 250.000')
            ->assertSee('Rp 100.000')
            ->assertSee('Rp 150.000')
            ->assertSee('Sebagian')
            ->assertSee('Simpan Biaya')
            ->assertDontSee('Biaya jasa dikunci karena transaksi sudah lunas');

        // 2) Kepala Toko mencatat pelunasan pada tiket milik Admin -> LUNAS
        $this->actingAsActiveUser($kepala);
        $this->post(route('services.payments.store', $service), [
            'amount' => '150000',
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
            'payment_method' => PaymentMethod::TRANSFER->value,
            'note' => 'Pelunasan biaya jasa service.',
        ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHas('status', 'Pembayaran berhasil dicatat.');

        // Setelah LUNAS: form biaya jasa hilang + hint kunci muncul + POST tambah jasa ditolak server
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Lunas')
            ->assertSee('Siti Admin (dilanjutkan Kepala Toko: Budi Kepala)')
            ->assertSee('Biaya jasa dikunci karena transaksi sudah lunas atau tiket sudah selesai/ditutup.')
            ->assertDontSee('Simpan Biaya');

        $this->from(route('services.show', $service))
            ->post(route('services.items.store', $service), [
                'item_type' => ItemType::SERVICE->value,
                'item_name' => 'Jasa saat lunas',
                'qty' => 1,
                'unit_price' => 50000,
            ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHasErrorsIn('estimate', ['estimate' => ServiceFeeGuard::ERROR_PAID_OFF]);

        // 3) Refund Rp 50.000 -> status kembali SEBAGIAN, tampil minus (-Rp 50.000), dan kunci biaya jasa terbuka
        $this->post(route('services.payments.store', $service), [
            'amount' => '50.000',
            'payment_type' => PaymentType::REFUND->value,
            'payment_method' => PaymentMethod::CASH->value,
            'note' => 'Koreksi kelebihan bayar',
        ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHas('status', 'Pembayaran berhasil dicatat.');

        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Sebagian')
            ->assertSee('Rp 200.000')
            ->assertSee('Rp 50.000')
            ->assertSee('Refund/Koreksi')
            ->assertSee('-Rp 50.000')
            ->assertSee('Riwayat pembayaran (3)')
            ->assertSee('Simpan Biaya');
    }

    public function test_http_validation_and_business_errors_reopen_payment_modal_with_exact_messages(): void
    {
        $owner = User::factory()->adminService()->create();
        $service = $this->createApprovedService($owner, 120000);
        $this->actingAsActiveUser($owner);

        // 1) Nominal 0 / negatif / non-integer ditolak ke errorBag payment
        foreach (['0', '-5000', '150.5', 'abc'] as $invalidAmount) {
            $this->from(route('services.show', $service))
                ->post(route('services.payments.store', $service), [
                    'amount' => $invalidAmount,
                    'payment_type' => PaymentType::PAYMENT->value,
                    'payment_method' => PaymentMethod::CASH->value,
                ])
                ->assertRedirect(route('services.show', $service))
                ->assertSessionHasErrorsIn('payment', ['amount']);
        }

        // 2) Jenis & metode tidak valid ditolak
        $this->from(route('services.show', $service))
            ->post(route('services.payments.store', $service), [
                'amount' => 10000,
                'payment_type' => 'UNKNOWN',
                'payment_method' => 'CRYPTO',
            ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHasErrorsIn('payment', ['payment_type', 'payment_method']);

        // 3) Melebihi sisa tagihan -> pesan persis asli dan modal terbuka otomatis saat follow redirect
        $this->followingRedirects()
            ->from(route('services.show', $service))
            ->post(route('services.payments.store', $service), [
                'amount' => '150.000',
                'payment_type' => PaymentType::PAYMENT->value,
                'payment_method' => PaymentMethod::CASH->value,
                'note' => 'Kelebihan',
            ])
            ->assertOk()
            ->assertSee('Nominal pembayaran melebihi sisa tagihan jasa.')
            ->assertSee('initialOpen: true', false)
            ->assertSee('value="Kelebihan"', false);

        // 4) Refund tanpa pembayaran -> pesan persis asli
        $this->from(route('services.show', $service))
            ->post(route('services.payments.store', $service), [
                'amount' => 10000,
                'payment_type' => PaymentType::REFUND->value,
                'payment_method' => PaymentMethod::CASH->value,
            ])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHasErrorsIn('payment', [
                'amount' => 'Refund tidak boleh melebihi total pembayaran bersih.',
            ]);

        // 5) Klaim garansi (TANPA_BIAYA) -> pesan persis asli
        $warranty = Service::factory()->create([
            'created_by' => $owner->id,
            'status' => ServiceStatus::CLAIM_GARANSI,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'estimated_cost' => 0,
        ]);

        $this->from(route('services.show', $warranty))
            ->post(route('services.payments.store', $warranty), [
                'amount' => 25000,
                'payment_type' => PaymentType::PAYMENT->value,
                'payment_method' => PaymentMethod::CASH->value,
            ])
            ->assertRedirect(route('services.show', $warranty))
            ->assertSessionHasErrorsIn('payment', [
                'payment' => 'Belum ada tagihan biaya jasa yang perlu dibayar.',
            ]);

        // 6) Tiket DIAMBIL -> pesan persis asli
        $pickedUp = $this->createApprovedService($owner, 100000, ServiceStatus::DIAMBIL);

        $this->from(route('services.show', $pickedUp))
            ->post(route('services.payments.store', $pickedUp), [
                'amount' => 50000,
                'payment_type' => PaymentType::PAYMENT->value,
                'payment_method' => PaymentMethod::CASH->value,
            ])
            ->assertRedirect(route('services.show', $pickedUp))
            ->assertSessionHasErrorsIn('payment', [
                'payment' => 'Service yang sudah diambil tidak dapat ditambah pembayaran baru.',
            ]);
    }

    public function test_views_enforce_role_visibility_diambil_hides_button_history_order_and_nojs_fallback(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Owner']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Rudi Lain']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Budi Kepala']);
        $tech = User::factory()->teknisi()->create();

        $service = $this->createApprovedService($owner, 300000, ServiceStatus::PROSES, $tech);

        // Tambahkan 3 riwayat dengan urutan waktu berbeda untuk memastikan urutan paid_at ASC, id ASC
        Payment::factory()->for($service)->create([
            'amount' => 100000,
            'payment_type' => PaymentType::PAYMENT,
            'payment_method' => PaymentMethod::TRANSFER,
            'note' => 'Kedua secara kronologis',
            'received_by' => $kepala->id,
            'paid_at' => now()->subMinutes(20),
        ]);
        Payment::factory()->for($service)->create([
            'amount' => 50000,
            'payment_type' => PaymentType::DP,
            'payment_method' => PaymentMethod::CASH,
            'note' => 'Pertama saat masuk',
            'received_by' => $owner->id,
            'paid_at' => now()->subHour(),
        ]);
        Payment::factory()->for($service)->create([
            'amount' => 25000,
            'payment_type' => PaymentType::REFUND,
            'payment_method' => PaymentMethod::QRIS,
            'note' => 'Ketiga refund koreksi',
            'received_by' => $owner->id,
            'paid_at' => now()->subMinutes(5),
        ]);

        // 1) Teknisi TIDAK melihat panel Pembayaran maupun modal
        $this->actingAsActiveUser($tech);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertDontSee('id="panel-payment"', false)
            ->assertDontSee('id="payment-modal"', false)
            ->assertDontSee('Ringkasan transaksi biaya jasa.');

        // 2) Admin lain (bukan pemilik) melihat panel & riwayat, TANPA tombol Catat Pembayaran & TANPA modal
        $this->actingAsActiveUser($otherAdmin);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('id="panel-payment"', false)
            ->assertSee('Riwayat pembayaran (3)')
            ->assertDontSee('Catat Pembayaran')
            ->assertDontSee('id="payment-modal"', false)
            ->assertDontSee('Cetak Ringkasan');

        // 3) Pemilik melihat panel lengkap, urutan riwayat benar, label Indonesia, refund minus, ActorLabel, tanpa Cetak Ringkasan
        $this->actingAsActiveUser($owner);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('id="panel-payment"', false)
            ->assertSee('id="payment-modal"', false)
            ->assertSee('Ringkasan transaksi biaya jasa.')
            ->assertSee('Rp 300.000')
            ->assertSee('Rp 125.000')
            ->assertSee('Rp 175.000')
            ->assertSee('Catat Pembayaran')
            ->assertDontSee('Cetak Ringkasan')
            ->assertSeeInOrder([
                'Pertama saat masuk',
                'Kedua secara kronologis',
                'Ketiga refund koreksi',
            ])
            ->assertSeeInOrder(['DP', 'Tunai', 'Rp 50.000'])
            ->assertSeeInOrder(['Pembayaran', 'Transfer', 'Rp 100.000', 'Siti Owner (dilanjutkan Kepala Toko: Budi Kepala)'])
            ->assertSeeInOrder(['Refund/Koreksi', 'QRIS', '-Rp 25.000']);

        // 4) Mode tanpa JS: ?payment=1 membuka <dialog ... open>, ?payment=1&fill_final=1 mengisi sisa tagihan
        $this->get(route('services.show', ['service' => $service, 'payment' => 1]))
            ->assertOk()
            ->assertSee('id="payment-modal"', false)
            ->assertSee('initialOpen: true', false)
            ->assertSee('name="amount"', false);

        $this->get(route('services.show', ['service' => $service, 'payment' => 1, 'fill_final' => 1]))
            ->assertOk()
            ->assertSee('value="175.000"', false)
            ->assertSee('value="Pelunasan biaya jasa service."', false);

        // 5) Tiket DIAMBIL menyembunyikan tombol Catat Pembayaran & modal bagi pemilik maupun Kepala Toko
        $service->update(['status' => ServiceStatus::DIAMBIL]);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('id="panel-payment"', false)
            ->assertDontSee('Catat Pembayaran')
            ->assertDontSee('id="payment-modal"', false);

        $this->actingAsActiveUser($kepala);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('id="panel-payment"', false)
            ->assertDontSee('Catat Pembayaran')
            ->assertDontSee('id="payment-modal"', false);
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
            'item_name' => 'Jasa servis disetujui',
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
