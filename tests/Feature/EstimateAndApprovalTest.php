<?php

namespace Tests\Feature;

use App\Enums\ApprovalSource;
use App\Enums\ApprovalStatus;
use App\Enums\DiagnosisSubmission;
use App\Enums\ItemType;
use App\Enums\PaymentType;
use App\Enums\ServiceStatus;
use App\Models\CustomerApproval;
use App\Models\Diagnosis;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EstimateAndApprovalTest extends TestCase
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

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MENUNGGU_PERSETUJUAN,
        ]);
        $diagnosis = Diagnosis::factory()->for($service)->submitted()->create(['technician_id' => $tech->id]);
        $item = ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'qty' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
            'approval_status' => ApprovalStatus::PENDING,
        ]);

        // 1) Tamu -> redirect /login
        $this->post(route('services.items.store', $service), ['item_type' => 'SERVICE', 'item_name' => 'Tes', 'qty' => 1, 'unit_price' => 1000])->assertRedirect('/login');
        $this->put(route('service-items.update', $item), ['item_name' => 'Tes', 'qty' => 1, 'unit_price' => 1000])->assertRedirect('/login');
        $this->delete(route('service-items.destroy', $item))->assertRedirect('/login');
        $this->post(route('diagnoses.review', $diagnosis))->assertRedirect('/login');
        $this->post(route('services.approvals.store', $service), ['status' => 'APPROVED'])->assertRedirect('/login');

        // 2) Teknisi -> redirect /dashboard (middleware office)
        $this->actingAsActiveUser($tech);
        $this->post(route('services.items.store', $service), ['item_type' => 'SERVICE', 'item_name' => 'Tes', 'qty' => 1, 'unit_price' => 1000])->assertRedirect('/dashboard');
        $this->put(route('service-items.update', $item), ['item_name' => 'Tes', 'qty' => 1, 'unit_price' => 1000])->assertRedirect('/dashboard');
        $this->delete(route('service-items.destroy', $item))->assertRedirect('/dashboard');
        $this->post(route('diagnoses.review', $diagnosis))->assertRedirect('/dashboard');
        $this->post(route('services.approvals.store', $service), ['status' => 'APPROVED'])->assertRedirect('/dashboard');

        // 3) Admin bukan pemilik -> 403 dengan pesan kepemilikan persis asli
        $this->actingAsActiveUser($otherAdmin);
        $expectedOwnerMessage = 'Tiket ini ditangani Siti Penerima. Hanya Siti Penerima atau Kepala Toko yang dapat melanjutkan.';

        foreach ([
            $this->post(route('services.items.store', $service), ['item_type' => 'SERVICE', 'item_name' => 'Jasa Lain', 'qty' => 1, 'unit_price' => 10000]),
            $this->put(route('service-items.update', $item), ['item_name' => 'Revisi Ilegal', 'qty' => 1, 'unit_price' => 50000]),
            $this->delete(route('service-items.destroy', $item)),
            $this->post(route('diagnoses.review', $diagnosis)),
            $this->post(route('services.approvals.store', $service), ['status' => 'APPROVED']),
        ] as $response) {
            $response->assertForbidden();
            $this->assertSame($expectedOwnerMessage, $response->exception?->getMessage());
        }

        // 4) 404 dengan pesan persis untuk item & diagnosis tak ditemukan
        $this->actingAsActiveUser($owner);

        $missingUpdate = $this->put('/service-items/999999', ['item_name' => 'Jasa', 'qty' => 1, 'unit_price' => 50000]);
        $missingUpdate->assertNotFound();
        $this->assertSame('Item jasa tidak ditemukan.', $missingUpdate->exception?->getMessage());

        $missingDelete = $this->delete('/service-items/999999');
        $missingDelete->assertNotFound();
        $this->assertSame('Item estimasi tidak ditemukan.', $missingDelete->exception?->getMessage());

        $missingReview = $this->post('/diagnoses/999999/review');
        $missingReview->assertNotFound();
        $this->assertSame('Diagnosis tidak ditemukan.', $missingReview->exception?->getMessage());
    }

    public function test_full_http_estimate_prepare_revision_and_approval_flow_updates_detail_panel(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Admin']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Budi Kepala']);
        $tech = User::factory()->teknisi()->create(['name' => 'Andi Teknisi']);

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
            'estimated_cost' => 0,
        ]);
        $diagnosis = Diagnosis::factory()->for($service)->submitted()->create([
            'technician_id' => $tech->id,
            'diagnosis' => 'Baterai kembung dan kipas berdebu',
            'recommended_action' => 'Ganti baterai dan bersihkan kipas',
        ]);

        $this->actingAsActiveUser($owner);

        // 1) Tambah kebutuhan komponen (tanpa harga)
        $this->post(route('services.items.store', $service), [
            '_estimate_form' => 'component',
            'item_type' => ItemType::COMPONENT->value,
            'diagnosis_id' => $diagnosis->id,
            'item_name' => 'Baterai OEM 4-Cell',
            'qty' => 1,
            'description' => 'Stok kasir',
        ])->assertRedirect(route('services.show', $service));

        // 2) Tambah biaya jasa memakai format ribuan (bekerja baik dengan/tanpa JS)
        $this->post(route('services.items.store', $service), [
            '_estimate_form' => 'service_fee_create',
            'item_type' => ItemType::SERVICE->value,
            'item_name' => 'Jasa bongkar pasang baterai',
            'qty' => 1,
            'unit_price' => '150.000',
            'description' => 'Termasuk kalibrasi',
        ])->assertRedirect(route('services.show', $service));

        $fee = ServiceItem::query()
            ->where('service_id', $service->id)
            ->where('item_type', ItemType::SERVICE)
            ->firstOrFail();
        $this->assertSame(150000, $fee->unit_price);
        $this->assertSame(150000, $fee->subtotal);

        // 3) Siapkan estimasi (diagnosis -> REVIEWED, tiket -> MENUNGGU_PERSETUJUAN)
        $this->post(route('diagnoses.review', $diagnosis))
            ->assertRedirect(route('services.show', $service));

        $this->assertSame(DiagnosisSubmission::REVIEWED, $diagnosis->refresh()->submission_status);
        $this->assertSame(ServiceStatus::MENUNGGU_PERSETUJUAN, $service->refresh()->status);

        // 4) Kepala Toko mencatat REVISION_REQUESTED (APP-1) pada tiket milik Admin
        $this->actingAsActiveUser($kepala);
        $this->post(route('services.approvals.store', $service), [
            'status' => ApprovalStatus::REVISION_REQUESTED->value,
            'note' => 'Pelanggan minta negosiasi biaya jasa',
        ])->assertRedirect(route('services.show', $service));

        $this->assertSame(ServiceStatus::MENUNGGU_REVIEW_ADMIN, $service->refresh()->status);
        $this->assertSame(ApprovalStatus::REVISION_REQUESTED, $fee->refresh()->approval_status);

        // 5) Admin pemilik merevisi biaya jasa via PUT -> kembali PENDING & tiket MENUNGGU_PERSETUJUAN
        $this->actingAsActiveUser($owner);
        $this->put(route('service-items.update', $fee), [
            '_estimate_form' => 'service_fee_edit',
            '_edit_item_id' => $fee->id,
            'item_name' => 'Jasa bongkar pasang baterai (promo)',
            'qty' => 1,
            'unit_price' => '125.000',
            'description' => 'Harga disepakati',
        ])->assertRedirect(route('services.show', $service));

        $this->assertSame(125000, $fee->refresh()->subtotal);
        $this->assertSame(ServiceStatus::MENUNGGU_PERSETUJUAN, $service->refresh()->status);

        // 6) Admin pemilik mencatat APPROVED (APP-2) -> tiket PROSES, panel Detail otomatis menampilkan Rp 125.000
        $this->post(route('services.approvals.store', $service), [
            'status' => ApprovalStatus::APPROVED->value,
            'note' => 'Disetujui via WA',
        ])->assertRedirect(route('services.show', $service));

        $this->assertSame(ServiceStatus::PROSES, $service->refresh()->status);
        $this->assertSame(2, CustomerApproval::query()->where('service_id', $service->id)->count());

        // Pastikan tampilan detail menampilkan Total Jasa Rp 125.000 + riwayat APP-2 di atas APP-1 + label Kepala Toko
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Total Jasa')
            ->assertSee('Rp 125.000')
            ->assertSeeInOrder(['APP-2', 'APP-1'])
            ->assertSee('Siti Admin (dilanjutkan Kepala Toko: Budi Kepala)')
            ->assertSee('1 diagnosis · 0 komponen · 1 biaya jasa')
            ->assertSee('1 diagnosis · 1 komponen · 1 biaya jasa');
    }

    public function test_views_enforce_role_visibility_readonly_admin_nojs_queries_lock_hint_and_recorded_by_labels(): void
    {
        $owner = User::factory()->adminService()->create(['name' => 'Siti Owner']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Rudi Lain']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Budi Kepala']);
        $tech = User::factory()->teknisi()->create(['name' => 'Andi Teknisi']);

        $service = Service::factory()->create([
            'created_by' => $owner->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
            'estimated_cost' => 0,
        ]);
        $diagnosis = Diagnosis::factory()->for($service)->submitted()->create([
            'technician_id' => $tech->id,
            'diagnosis' => 'Port charger longgar',
            'recommended_action' => 'Solder ulang DC jack',
        ]);
        $pendingFee = ServiceItem::factory()->for($service)->create([
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Solder DC jack',
            'qty' => 1,
            'unit_price' => 175000,
            'subtotal' => 175000,
            'approval_status' => ApprovalStatus::PENDING,
        ]);

        // Tambahkan 2 baris riwayat approval (1 dari CUSTOMER_TRACKING tanpa catatan, 1 dari Kepala Toko melanjutkan Admin)
        CustomerApproval::factory()->for($service)->fromTracking()->create([
            'approval_code' => 'APP-1',
            'status' => ApprovalStatus::REVISION_REQUESTED,
            'note' => null,
            'proposal_snapshot_json' => [
                'diagnoses' => [['id' => $diagnosis->id]],
                'components' => [],
                'serviceFees' => [['id' => $pendingFee->id]],
            ],
            'total_service_cost_snapshot' => 175000,
            'confirmed_by' => $owner->id,
            'confirmed_at' => now()->subHour(),
        ]);
        CustomerApproval::factory()->for($service)->create([
            'approval_code' => 'APP-2',
            'status' => ApprovalStatus::APPROVED,
            'note' => 'Konfirmasi telepon',
            'proposal_snapshot_json' => [
                'diagnoses' => [['id' => $diagnosis->id]],
                'components' => [],
                'serviceFees' => [['id' => $pendingFee->id]],
            ],
            'total_service_cost_snapshot' => 175000,
            'confirmed_by' => $kepala->id,
            'confirmation_source' => ApprovalSource::ADMIN,
            'confirmed_at' => now(),
        ]);

        // 1) Teknisi TIDAK melihat panel Estimasi maupun tombol/modal Approval
        $this->actingAsActiveUser($tech);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertDontSee('id="panel-estimate"', false)
            ->assertDontSee('id="approval-modal"', false)
            ->assertDontSee('Estimasi &amp; Biaya Servis', false);

        // 2) Admin lain (read-only) melihat panel Estimasi TANPA form/tombol aksi dan TANPA modal Approval
        $this->actingAsActiveUser($otherAdmin);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('id="panel-estimate"', false)
            ->assertSee('Solder DC jack')
            ->assertSee('Rp 175.000')
            ->assertDontSee('Simpan Biaya')
            ->assertDontSee('Simpan &amp; Siapkan Approval', false)
            ->assertDontSee('id="approval-modal"', false);

        // 3) Pemilik tiket melihat panel lengkap + modal Approval + label Dicatat Oleh kedua sumber
        $this->actingAsActiveUser($owner);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('id="panel-estimate"', false)
            ->assertSee('id="approval-modal"', false)
            ->assertSee('Simpan Biaya')
            ->assertSee('Simpan &amp; Siapkan Approval', false)
            ->assertSee('Komponen dicatat sebagai kebutuhan tanpa harga; transaksi komponen terpisah di kasir.')
            ->assertSee('Pelanggan (Tracking)')
            ->assertSee('Siti Owner (dilanjutkan Kepala Toko: Budi Kepala)')
            ->assertSee('title="Tidak ada catatan"', false);

        // 4) Tanpa JS: ?add_component=1 dan ?edit_item={id} membuka form yang sesuai
        $this->get(route('services.show', ['service' => $service, 'add_component' => 1]))
            ->assertOk()
            ->assertSee('name="item_type" value="COMPONENT"', false);

        $this->get(route('services.show', ['service' => $service, 'edit_item' => $pendingFee->id]))
            ->assertOk()
            ->assertSee('Update Biaya')
            ->assertSee('action="'.route('service-items.update', $pendingFee).'"', false)
            ->assertSee('175.000');

        // 5) Saat biaya jasa dikunci (LUNAS dari item APPROVED), hint kunci muncul & form biaya jasa tersembunyi
        $pendingFee->update([
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);
        Payment::factory()->for($service)->create([
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'amount' => 175000,
            'received_by' => $owner->id,
        ]);

        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Biaya jasa dikunci karena transaksi sudah lunas atau tiket sudah selesai/ditutup.')
            ->assertDontSee('Simpan Biaya');

        // 6) Tiket Claim Garansi tidak menampilkan tombol/modal Approval
        $claim = Service::factory()->create([
            'created_by' => $owner->id,
            'service_type' => Service::TYPE_WARRANTY_CLAIM,
            'status' => ServiceStatus::CLAIM_GARANSI,
        ]);

        $this->get(route('services.show', $claim))
            ->assertOk()
            ->assertDontSee('id="approval-modal"', false);
    }
}
