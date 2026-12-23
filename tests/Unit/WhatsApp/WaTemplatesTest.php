<?php

namespace Tests\Unit\WhatsApp;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\ServiceStatus;
use App\Enums\WaEventType;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use App\Models\WaOutboxMessage;
use App\Services\WhatsApp\WaTemplates;
use App\Support\QrCodeSvg;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_intake_template_matches_reference_output(): void
    {
        $templates = new WaTemplates;
        $profile = [
            'name' => 'E-Service TPWF',
            'phone' => '0812-0000-0101',
            'address' => 'Jl. Contoh Merdeka No. 12, Makassar',
            'hours' => 'Senin–Sabtu 09.00–17.00 WITA',
            'mapsUrl' => 'https://maps.example/toko',
            'warranty' => '30 hari jasa servis',
        ];

        $text = $templates->renderTicketMessage(WaEventType::INTAKE, [
            'customerName' => 'Budi Santoso',
            'serviceCode' => 'SRV-2026-0001',
            'device' => 'Laptop Lenovo ThinkPad X1',
            'complaint' => 'Tidak bisa menyala',
            'accessories' => 'Charger + tas',
            'dpAmount' => 150000,
            'dpMethod' => 'TRANSFER',
            'estimatedCompletion' => '2026-12-28',
            'occurredAt' => '2026-12-23T06:30:00Z',
            'trackingUrl' => 'https://eservice.example/tracking/SRV-2026-0001?token=ABC123',
        ], $profile);

        $expected = implode("\n", [
            'Halo Budi Santoso,',
            '',
            'Perangkat Laptop Lenovo ThinkPad X1 sudah kami terima dengan kode servis *SRV-2026-0001*.',
            'Keluhan: Tidak bisa menyala',
            'Kelengkapan: Charger + tas',
            'DP: Rp150.000 (Transfer)',
            'Estimasi selesai: 28 Desember 2026',
            '',
            'Pantau status servis Anda melalui:',
            'https://eservice.example/tracking/SRV-2026-0001?token=ABC123',
            '',
            'E-Service TPWF',
            'Jl. Contoh Merdeka No. 12, Makassar',
            'Telp/WA: 0812-0000-0101',
        ]);

        $this->assertSame($expected, $text);
    }

    public function test_ready_for_pickup_template_matches_reference_for_remaining_and_paid(): void
    {
        $templates = new WaTemplates;
        $profile = [
            'name' => 'E-Service TPWF',
            'phone' => '0812-0000-0101',
            'address' => 'Jl. Contoh Merdeka No. 12, Makassar',
            'hours' => 'Senin–Sabtu 09.00–17.00',
            'mapsUrl' => 'https://maps.example/toko',
        ];

        $withRemaining = $templates->renderTicketMessage(WaEventType::READY_FOR_PICKUP, [
            'customerName' => 'Siti Aminah',
            'serviceCode' => 'SRV-2026-0002',
            'device' => 'Printer Epson L3210',
            'serviceCost' => 250000,
            'paid' => 100000,
            'remaining' => 150000,
            'occurredAt' => '2026-12-23T06:30:00Z',
            'trackingUrl' => 'https://eservice.example/tracking/SRV-2026-0002?token=XYZ',
        ], $profile);

        $expectedRemaining = implode("\n", [
            'Halo Siti Aminah,',
            '',
            'Perangkat Printer Epson L3210 (SRV-2026-0002) sudah *SIAP DIAMBIL* ✅',
            '',
            'Total jasa: Rp250.000',
            'Sudah dibayar: Rp100.000',
            'Sisa tagihan: Rp150.000 (dilunasi saat pengambilan)',
            '',
            'Ambil di: Jl. Contoh Merdeka No. 12, Makassar',
            'Lokasi: https://maps.example/toko',
            'Jam operasional: Senin–Sabtu 09.00–17.00',
            'Mohon tunjukkan kode servis saat pengambilan.',
            '',
            'Tracking: https://eservice.example/tracking/SRV-2026-0002?token=XYZ',
            '',
            'E-Service TPWF',
            'Telp/WA: 0812-0000-0101',
        ]);

        $this->assertSame($expectedRemaining, $withRemaining);

        $lunas = $templates->renderTicketMessage(WaEventType::READY_FOR_PICKUP, [
            'customerName' => 'Siti Aminah',
            'serviceCode' => 'SRV-2026-0002',
            'device' => 'Printer Epson L3210',
            'serviceCost' => 250000,
            'paid' => 250000,
            'remaining' => 0,
            'occurredAt' => '2026-12-23T06:30:00Z',
            'trackingUrl' => 'https://eservice.example/tracking/SRV-2026-0002?token=XYZ',
        ], $profile);

        $this->assertStringContainsString('Status pembayaran: *LUNAS*', $lunas);
        $this->assertStringNotContainsString('Sisa tagihan:', $lunas);
    }

    public function test_pickup_test_and_contact_templates_match_reference(): void
    {
        $templates = new WaTemplates;
        $profile = [
            'name' => 'E-Service TPWF',
            'phone' => '0812-0000-0101',
            'address' => 'Jl. Contoh Merdeka No. 12',
            'warranty' => 'Garansi jasa 14 hari',
        ];

        $pickup = $templates->renderTicketMessage(WaEventType::PICKUP, [
            'customerName' => 'Andi Pratama',
            'serviceCode' => 'SRV-2026-0003',
            'device' => 'Laptop Asus ZenBook',
            'occurredAt' => '2026-12-23T06:30:00Z', // 14.30 Asia/Makassar (+08:00)
            'trackingUrl' => 'https://eservice.example/tracking/SRV-2026-0003?token=TOK',
        ], $profile);

        $expectedPickup = implode("\n", [
            'Halo Andi Pratama,',
            '',
            'Terima kasih sudah mempercayakan servis Laptop Asus ZenBook (SRV-2026-0003) kepada E-Service TPWF. Perangkat sudah diambil pada 23 Des 2026, 14.30. 🙏',
            '',
            'Garansi servis: Garansi jasa 14 hari',
            '',
            'Kami ingin terus memperbaiki layanan. Mohon luangkan 1 menit untuk memberi ulasan (bintang + penilaian pelayanan admin) melalui link berikut:',
            'https://eservice.example/tracking/SRV-2026-0003?token=TOK',
            '',
            'Ulasan Anda sangat membantu kami. Terima kasih!',
            '',
            'E-Service TPWF',
        ]);

        $this->assertSame($expectedPickup, $pickup);

        $now = Carbon::parse('2026-12-23 15:05:00', 'Asia/Makassar');
        $testMsg = $templates->renderTestMessage($profile, $now);

        $expectedTest = implode("\n", [
            'Pesan uji dari E-Service TPWF ✅',
            '',
            'Koneksi WhatsApp otomatis E-Service berhasil. Pesan ini dikirim dari halaman Pengaturan.',
            'Waktu: 23 Des 2026, 15.05',
        ]);

        $this->assertSame($expectedTest, $testMsg);

        $contactRow = new WaOutboxMessage([
            'event_type' => WaEventType::CONTACT,
            'payload_json' => json_encode(['text' => 'Halo, silakan konfirmasi estimasi.'], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Halo, silakan konfirmasi estimasi.', $templates->renderOutboxText($contactRow, $profile));
    }

    public function test_build_customer_contact_message_covers_status_branches(): void
    {
        $templates = new WaTemplates;
        $admin = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();
        $customer = Customer::factory()->create(['name' => 'Rina Sari', 'phone' => '081234567890', 'normalized_phone' => '6281234567890']);
        $device = Device::factory()->create(['customer_id' => $customer->id, 'device_type' => 'Laptop', 'brand' => 'Dell', 'model' => 'XPS 13']);

        $service = Service::factory()->create([
            'service_code' => 'SRV-2026-0099',
            'public_token' => 'TOKEN99887766554433',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'complaint' => 'Layar berkedip',
            'status' => ServiceStatus::MASUK,
            'created_by' => $admin->id,
            'technician_id' => $tech->id,
        ]);

        $masukText = $templates->buildCustomerContactMessage($service);
        $this->assertStringContainsString('Halo Rina Sari,', $masukText);
        $this->assertStringContainsString('Status saat ini: Masuk.', $masukText);
        $this->assertStringContainsString('SRV-2026-0099', $masukText);

        $service->status = ServiceStatus::MENUNGGU_PERSETUJUAN;
        $service->save();

        $diagnosis = Diagnosis::factory()->create([
            'service_id' => $service->id,
            'technician_id' => $tech->id,
            'diagnosis' => 'Kabel fleksibel LCD longgar',
            'recommended_action' => 'Ganti kabel fleksibel dan servis konektor',
        ]);

        ServiceItem::factory()->create([
            'service_id' => $service->id,
            'diagnosis_id' => $diagnosis->id,
            'item_type' => ItemType::COMPONENT,
            'item_name' => 'Kabel Fleksibel LCD',
            'description' => 'Original',
            'qty' => 1,
            'unit_price' => null,
            'subtotal' => null,
            'approval_status' => ApprovalStatus::PENDING,
        ]);

        ServiceItem::factory()->create([
            'service_id' => $service->id,
            'diagnosis_id' => $diagnosis->id,
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Jasa penggantian kabel LCD',
            'qty' => 1,
            'unit_price' => 200000,
            'subtotal' => 200000,
            'approval_status' => ApprovalStatus::PENDING,
        ]);

        $service->refresh();
        $approvalText = $templates->buildCustomerContactMessage($service);
        $this->assertStringContainsString('Hasil pemeriksaan perangkat dengan kode SRV-2026-0099:', $approvalText);
        $this->assertStringContainsString('- Kabel fleksibel LCD longgar', $approvalText);
        $this->assertStringContainsString('- Kabel Fleksibel LCD x1 (Original)', $approvalText);
        $this->assertStringContainsString('- Jasa penggantian kabel LCD x1: Rp 200.000', $approvalText);
        $this->assertStringContainsString('Total biaya jasa/service: Rp 200.000', $approvalText);
    }

    public function test_qr_code_svg_renders_long_baileys_qr_payload(): void
    {
        $baileysQr = '2@'.str_repeat('AbCdEfGhIjKlMnOpQrStUvWxYz0123456789+/', 6).',key1234567890';
        $this->assertGreaterThan(213, strlen($baileysQr));

        $svg = QrCodeSvg::render($baileysQr, 240, 4, 'QR Penautan WhatsApp');
        $this->assertStringStartsWith('<svg ', $svg);
        $this->assertStringContainsString('aria-label="QR Penautan WhatsApp"', $svg);
        $this->assertStringContainsString('<path fill="#111111"', $svg);
    }
}
