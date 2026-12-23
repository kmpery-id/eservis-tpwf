<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use App\Services\PhotoStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServicePrintDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake(PhotoStorage::DISK);
    }

    public function test_access_control_for_receipt_and_invoice_routes(): void
    {
        $ownerAdmin = User::factory()->adminService()->create(['name' => 'Admin Pemilik']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Admin Lain']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Kepala Toko']);
        $tech = User::factory()->teknisi()->create(['name' => 'Teknisi Satu']);

        $service = Service::factory()->create([
            'created_by' => $ownerAdmin->id,
            'technician_id' => $tech->id,
        ]);

        // Tamu → login
        $this->get(route('services.receipt', $service))->assertRedirect('/login');
        $this->get(route('services.invoice', $service))->assertRedirect('/login');

        // Teknisi → dashboard
        $this->actingAsActiveUser($tech);
        $this->get(route('services.receipt', $service))->assertRedirect('/dashboard');
        $this->get(route('services.invoice', $service))->assertRedirect('/dashboard');

        // Admin pemilik → 200
        $this->actingAsActiveUser($ownerAdmin);
        $this->get(route('services.receipt', $service))->assertOk();
        $this->get(route('services.invoice', $service))->assertOk();

        // Admin lain (view boleh) → 200
        $this->actingAsActiveUser($otherAdmin);
        $this->get(route('services.receipt', $service))->assertOk();
        $this->get(route('services.invoice', $service))->assertOk();

        // Kepala Toko → 200
        $this->actingAsActiveUser($kepala);
        $this->get(route('services.receipt', $service))->assertOk();
        $this->get(route('services.invoice', $service))->assertOk();

        // Tiket tidak ada → 404
        $this->get('/services/999999/receipt')->assertNotFound();
        $this->get('/services/999999/invoice')->assertNotFound();
    }

    public function test_receipt_page_renders_a5_portrait_terms_qr_and_autoprint(): void
    {
        $admin = User::factory()->adminService()->create(['name' => 'Admin Penerima']);
        $customer = Customer::factory()->create([
            'name' => 'Dewi Lestari',
            'phone' => '0812-7777-8888',
        ]);
        $device = Device::factory()->for($customer)->create([
            'device_type' => 'Laptop',
            'brand' => 'Acer',
            'model' => 'Swift 3',
            'serial_number' => 'SN-ACER-99',
        ]);

        $service = Service::factory()->create([
            'service_code' => 'SRV-2026-0077',
            'public_token' => 'TokEnQr1234567890A',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'created_by' => $admin->id,
            'complaint' => 'Layar berkedip saat dibuka',
            'condition_received' => 'Bodi mulus, gores ringan di sudut',
            'accessories' => 'Charger original',
            'estimated_completion' => '2026-12-28',
            'status' => ServiceStatus::MASUK,
        ]);

        Payment::factory()->create([
            'service_id' => $service->id,
            'payment_type' => PaymentType::DP,
            'payment_method' => PaymentMethod::CASH,
            'amount' => 50000,
            'received_by' => $admin->id,
        ]);

        $expectedTrackingUrl = route('tracking.show', [
            'serviceCode' => 'SRV-2026-0077',
            'token' => 'TokEnQr1234567890A',
        ]);

        $this->actingAsActiveUser($admin);

        $response = $this->get(route('services.receipt', $service));
        $response->assertOk();
        $response->assertSee('size: A5 portrait', false);
        $response->assertSee('Tanda Terima Barang Servis');
        $response->assertSee('SRV-2026-0077');
        $response->assertSee('Dewi Lestari');
        $response->assertSee('Acer Swift 3');
        $response->assertSee('SN-ACER-99');
        $response->assertSee('Charger original');
        $response->assertSee('28 Des 2026');
        $response->assertSee('Keluhan &amp; Kondisi Awal', false);
        $response->assertSee('Layar berkedip saat dibuka');
        $response->assertSee('Bodi mulus, gores ringan di sudut');
        $response->assertSee('Ketentuan Servis');
        $response->assertSee('Barang diterima sesuai kondisi awal yang dicatat.');
        $response->assertSee('Tanda terima dibawa saat pengambilan barang.');
        $response->assertSee('Status servis dapat dipantau melalui QR tracking.');
        $response->assertSee('DP Rp 50.000; biaya final mengikuti konfirmasi pelanggan.');
        $response->assertSee('Admin Penerima');
        $response->assertSee('<svg ', false);
        $response->assertSee('data-tracking-url="'.e($expectedTrackingUrl).'"', false);
        $response->assertSee($expectedTrackingUrl);
        $response->assertDontSee("window.addEventListener('load'", false);

        $autoPrintResponse = $this->get(route('services.receipt', ['service' => $service, 'autoprint' => 1]));
        $autoPrintResponse->assertOk();
        $autoPrintResponse->assertSee("window.addEventListener('load'", false);
        $autoPrintResponse->assertSee('window.print();', false);
    }

    public function test_invoice_page_renders_service_fees_separate_components_refund_and_lunas_stamp(): void
    {
        $admin = User::factory()->adminService()->create(['name' => 'Siti Admin']);
        $kepala = User::factory()->kepalaToko()->create(['name' => 'Budi Kepala']);
        $customer = Customer::factory()->create(['name' => 'Hendra Wijaya']);
        $device = Device::factory()->for($customer)->create([
            'device_type' => 'PC',
            'brand' => 'Custom',
            'model' => 'Workstation',
        ]);

        $service = Service::factory()->create([
            'service_code' => 'SRV-2026-0088',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'created_by' => $admin->id,
            'status' => ServiceStatus::SELESAI,
            'estimated_cost' => 0,
        ]);

        ServiceItem::factory()->create([
            'service_id' => $service->id,
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Jasa Ganti PSU',
            'qty' => 1,
            'unit_price' => 200000,
            'subtotal' => 200000,
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);
        ServiceItem::factory()->component()->create([
            'service_id' => $service->id,
            'item_name' => 'PSU 650W Gold',
            'qty' => 1,
            'description' => 'Dibeli di kasir utama',
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);

        Payment::factory()->create([
            'service_id' => $service->id,
            'payment_type' => PaymentType::DP,
            'payment_method' => PaymentMethod::TRANSFER,
            'amount' => 150000,
            'received_by' => $admin->id,
            'paid_at' => now()->subHours(2),
        ]);
        Payment::factory()->create([
            'service_id' => $service->id,
            'payment_type' => PaymentType::REFUND,
            'payment_method' => PaymentMethod::CASH,
            'amount' => 50000,
            'received_by' => $kepala->id,
            'paid_at' => now()->subHour(),
        ]);

        $this->actingAsActiveUser($admin);

        // Sebelum lunas: terbayar bersih Rp 100.000, sisa Rp 100.000, tanpa stempel LUNAS.
        $response = $this->get(route('services.invoice', $service));
        $response->assertOk();
        $response->assertSee('size: A5 portrait', false);
        $response->assertSee('Ringkasan Pembayaran Servis');
        $response->assertSee('Jasa Ganti PSU');
        $response->assertSee('Rp 200.000');
        $response->assertSee('Biaya Terpisah di Kasir');
        $response->assertSee('PSU 650W Gold');
        $response->assertSee('Dibeli di kasir utama');
        $response->assertSee('Terpisah di Kasir');
        $response->assertSee('di luar E-Service');
        $response->assertSee('-Rp 50.000');
        $response->assertSee('Siti Admin (dilanjutkan Kepala Toko: Budi Kepala)');
        $response->assertSee('Rp 100.000');
        $response->assertDontSee('paid-service-stamp', false);

        // Pelunasan → status LUNAS & stempel LUNAS muncul.
        Payment::factory()->create([
            'service_id' => $service->id,
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'payment_method' => PaymentMethod::QRIS,
            'amount' => 100000,
            'received_by' => $admin->id,
            'paid_at' => now(),
        ]);

        $paidResponse = $this->get(route('services.invoice', ['service' => $service, 'autoprint' => 1]));
        $paidResponse->assertOk();
        $paidResponse->assertSee('paid-service-stamp', false);
        $paidResponse->assertSee('LUNAS');
        $paidResponse->assertSee("window.addEventListener('load'", false);
    }

    public function test_detail_page_print_buttons_are_office_only_and_intake_flash_links_receipt(): void
    {
        $ownerAdmin = User::factory()->adminService()->create(['name' => 'Admin Pemilik']);
        $otherAdmin = User::factory()->adminService()->create(['name' => 'Admin Lain']);
        $tech = User::factory()->teknisi()->create(['name' => 'Teknisi Satu']);

        $pickedUpService = Service::factory()->create([
            'created_by' => $ownerAdmin->id,
            'technician_id' => $tech->id,
            'status' => ServiceStatus::DIAMBIL,
        ]);

        $receiptUrl = route('services.receipt', $pickedUpService);
        $invoiceUrl = route('services.invoice', $pickedUpService);

        // Admin pemilik (bahkan saat tiket sudah DIAMBIL) melihat kedua tombol cetak.
        $this->actingAsActiveUser($ownerAdmin);
        $ownerDetail = $this->get(route('services.show', $pickedUpService));
        $ownerDetail->assertOk();
        $ownerDetail->assertSee('Tanda Terima');
        $ownerDetail->assertSee($receiptUrl, false);
        $ownerDetail->assertSee('Cetak Ringkasan');
        $ownerDetail->assertSee($invoiceUrl, false);

        // Admin lain (read-only) juga tetap melihat tombol cetak Tanda Terima & Cetak Ringkasan.
        $this->actingAsActiveUser($otherAdmin);
        $otherDetail = $this->get(route('services.show', $pickedUpService));
        $otherDetail->assertOk();
        $otherDetail->assertSee($receiptUrl, false);
        $otherDetail->assertSee($invoiceUrl, false);

        // Teknisi tidak melihat tombol Tanda Terima maupun Cetak Ringkasan.
        $this->actingAsActiveUser($tech);
        $techDetail = $this->get(route('services.show', $pickedUpService));
        $techDetail->assertOk();
        $techDetail->assertDontSee($receiptUrl, false);
        $techDetail->assertDontSee($invoiceUrl, false);
        $techDetail->assertDontSee('Cetak Ringkasan');

        // Setelah intake sukses, flash sukses menautkan "Cetak tanda terima".
        $this->actingAsActiveUser($ownerAdmin);
        $intakeResponse = $this->post(route('services.store'), [
            'customer' => [
                'phone' => '0812-3456-7890',
                'name' => 'Pelanggan Baru',
                'address' => 'Jl. Sudirman No. 5',
            ],
            'device' => [
                'device_type' => 'Laptop',
                'brand' => 'Asus',
                'model' => 'Zenbook',
                'serial_number' => 'SN-ZB-1',
                'notes' => 'Expired',
            ],
            'service' => [
                'service_type' => 'Perbaikan',
                'technician_id' => (string) $tech->id,
                'complaint' => 'Baterai cepat habis',
                'accessories' => 'Charger',
                'estimated_completion' => '2026-12-30',
            ],
            'photos' => [
                UploadedFile::fake()->image('awal.jpg'),
            ],
        ]);

        $created = Service::query()->latest('id')->firstOrFail();
        $intakeResponse
            ->assertRedirect(route('services.show', $created))
            ->assertSessionHas('status', 'Tiket servis berhasil dibuat.')
            ->assertSessionHas('intake_receipt_url', route('services.receipt', $created));

        $followResponse = $this->followRedirects($intakeResponse);
        $followResponse->assertOk();
        $followResponse->assertSee('Tiket servis berhasil dibuat.');
        $followResponse->assertSee('Cetak tanda terima');
        $followResponse->assertSee(route('services.receipt', $created), false);
    }
}
