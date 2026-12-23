<?php

namespace Tests\Feature\WhatsApp;

use App\Enums\ServiceStatus;
use App\Enums\WaEventType;
use App\Enums\WaOutboxStatus;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Service;
use App\Models\User;
use App\Models\WaOutboxMessage;
use App\Models\WaSetting;
use App\Services\WhatsApp\WaOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WaSettingsAndServiceUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_settings_routes_are_restricted_to_kepala_toko(): void
    {
        $this->get('/settings')->assertRedirect('/login');
        $this->get('/settings/whatsapp/status')->assertRedirect('/login');

        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);
        $this->get('/settings')->assertRedirect('/dashboard');
        $this->put('/settings/whatsapp/settings', ['auto_send' => true])->assertRedirect('/dashboard');
        $this->post('/settings/whatsapp/connect')->assertRedirect('/dashboard');
        $this->post('/settings/whatsapp/disconnect')->assertRedirect('/dashboard');
        $this->post('/settings/whatsapp/test', ['phone' => '081234567890'])->assertRedirect('/dashboard');

        $teknisi = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($teknisi);
        $this->get('/settings')->assertRedirect('/dashboard');

        $kepala = User::factory()->kepalaToko()->create();
        $this->actingAsActiveUser($kepala);
        $this->get('/settings')
            ->assertOk()
            ->assertSee('Pengaturan')
            ->assertSee('WhatsApp otomatis sedang nonaktif');
    }

    public function test_default_disabled_state_renders_settings_and_detail_without_errors_or_http_calls(): void
    {
        config(['whatsapp.enabled' => false]);
        Http::fake();

        $kepala = User::factory()->kepalaToko()->create();
        $customer = Customer::factory()->create(['phone' => '081234567890', 'normalized_phone' => '6281234567890']);
        $device = Device::factory()->create(['customer_id' => $customer->id]);
        $service = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'status' => ServiceStatus::MASUK,
            'created_by' => $kepala->id,
        ]);

        $this->actingAsActiveUser($kepala);

        $this->get('/settings')
            ->assertOk()
            ->assertSee('Nonaktif')
            ->assertSee('WHATSAPP_ENABLED=true');

        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Pesan WhatsApp')
            ->assertSee('Pesan Konfirmasi Pelanggan')
            ->assertSee('https://wa.me/6281234567890?text=')
            ->assertDontSee('Kirim via E-Service');

        Http::assertNothingSent();
    }

    public function test_settings_sidecar_qr_connect_disconnect_settings_and_test_message_send_token_header(): void
    {
        config([
            'whatsapp.enabled' => true,
            'whatsapp.sidecar_url' => 'http://127.0.0.1:3399',
            'whatsapp.sidecar_token' => 'sidecar-secret-xyz',
        ]);

        $fakeQr = '2@test-qr-payload-from-baileys-1234567890';
        Http::fake([
            'http://127.0.0.1:3399/status' => Http::sequence()
                ->push(['state' => 'qr', 'qr' => $fakeQr], 200)
                ->push(['state' => 'open', 'linkedPhone' => '6281200000101'], 200)
                ->push(['state' => 'open', 'linkedPhone' => '6281200000101'], 200),
            'http://127.0.0.1:3399/connect' => Http::response(['state' => 'connecting'], 200),
            'http://127.0.0.1:3399/disconnect' => Http::response(['state' => 'closed'], 200),
        ]);

        $kepala = User::factory()->kepalaToko()->create();
        $this->actingAsActiveUser($kepala);

        // QR ditampilkan saat state=qr
        $this->get('/settings')
            ->assertOk()
            ->assertSee('Menunggu scan')
            ->assertSee('QR Penautan WhatsApp')
            ->assertSee('<svg ', false);

        // Connect & disconnect mengirim header X-Sidecar-Token
        $this->post('/settings/whatsapp/connect')->assertRedirect('/settings');

        // Status open menyimpan linked_phone
        $this->getJson('/settings/whatsapp/status')
            ->assertOk()
            ->assertJsonPath('connection.state', 'open')
            ->assertJsonPath('settings.linked_phone', '6281200000101');
        $this->assertSame('6281200000101', WaSetting::current()->linked_phone);

        // Kirim pesan uji saat open
        $this->post('/settings/whatsapp/test', ['phone' => '081234567890'])
            ->assertRedirect('/settings')
            ->assertSessionHas('status');
        $this->assertDatabaseHas('wa_outbox', [
            'event_type' => WaEventType::TEST->value,
            'recipient_phone' => '6281234567890',
            'status' => WaOutboxStatus::PENDING->value,
        ]);

        // Disconnect mengosongkan linked_phone
        $this->post('/settings/whatsapp/disconnect')->assertRedirect('/settings');
        $this->assertNull(WaSetting::current()->linked_phone);

        // Validasi pengaturan: auto_send + test_mode tanpa test_number ditolak
        $this->put('/settings/whatsapp/settings', [
            'auto_send' => '1',
            'test_mode' => '1',
            'test_number' => '',
        ])->assertRedirect('/settings')->assertSessionHasErrors('test_number', errorBag: 'wa_settings');

        // Simpan pengaturan valid
        $this->put('/settings/whatsapp/settings', [
            'auto_send' => '1',
            'test_mode' => '1',
            'test_number' => '0812-5555-6666',
        ])->assertRedirect('/settings');

        $saved = WaSetting::current();
        $this->assertTrue($saved->auto_send);
        $this->assertTrue($saved->test_mode);
        $this->assertSame('6281255556666', $saved->test_number);

        Http::assertSent(fn (Request $r): bool => $r->hasHeader('X-Sidecar-Token', 'sidecar-secret-xyz'));
    }

    public function test_contact_manual_send_and_retry_authorization_and_ui_visibility(): void
    {
        config([
            'whatsapp.enabled' => true,
            'whatsapp.sidecar_url' => 'http://127.0.0.1:3399',
            'whatsapp.sidecar_token' => 'tok-ok',
        ]);
        Http::fake([
            'http://127.0.0.1:3399/status' => Http::response(['state' => 'open', 'linkedPhone' => '6281200000101'], 200),
        ]);

        $ownerAdmin = User::factory()->adminService()->create();
        $otherAdmin = User::factory()->adminService()->create();
        $kepala = User::factory()->kepalaToko()->create();
        $teknisi = User::factory()->teknisi()->create();

        app(WaOutbox::class)->updateSettings([
            'auto_send' => false,
            'test_mode' => true,
            'test_number' => '081199887766',
        ], $kepala->id);

        $customer = Customer::factory()->create(['name' => 'Joko', 'phone' => '081288887777', 'normalized_phone' => '6281288887777']);
        $device = Device::factory()->create(['customer_id' => $customer->id]);
        $service = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'status' => ServiceStatus::MASUK,
            'wa_notify' => true,
            'created_by' => $ownerAdmin->id,
            'technician_id' => $teknisi->id,
        ]);

        // Teknisi ditolak oleh middleware office
        $this->actingAsActiveUser($teknisi);
        $this->post(route('services.whatsapp.contact', $service), ['text' => 'Halo pelanggan'])
            ->assertRedirect('/dashboard');

        // Admin lain (bukan pemilik tiket) mendapat 403
        $this->actingAsActiveUser($otherAdmin);
        $this->post(route('services.whatsapp.contact', $service), ['text' => 'Halo pelanggan'])
            ->assertForbidden();
        $this->post(route('services.whatsapp.send', $service), ['event' => WaEventType::INTAKE->value])
            ->assertForbidden();

        // Pemilik tiket melihat tombol Kirim via E-Service (aktif & terhubung) dan bisa mengirim kontak + event terlewat
        $this->actingAsActiveUser($ownerAdmin);
        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Kirim via E-Service')
            ->assertSee('Buka di WhatsApp')
            ->assertSee('Kirim sekarang');

        $this->post(route('services.whatsapp.contact', $service), ['text' => 'Halo Joko, mohon konfirmasi servis.'])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('wa_outbox', [
            'service_id' => $service->id,
            'event_type' => WaEventType::CONTACT->value,
            'recipient_phone' => '6281288887777',
            'status' => WaOutboxStatus::PENDING->value,
        ]);

        // Kirim manual pesan terlewat INTAKE
        $this->post(route('services.whatsapp.send', $service), ['event' => WaEventType::INTAKE->value])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHas('status');

        $failedRow = WaOutboxMessage::query()
            ->where('service_id', $service->id)
            ->where('event_type', WaEventType::INTAKE)
            ->firstOrFail();
        $failedRow->forceFill(['status' => WaOutboxStatus::FAILED, 'attempts' => 3, 'last_error' => 'Timeout'])->save();

        // Admin lain tidak bisa retry pesan tiket milik ownerAdmin
        $this->actingAsActiveUser($otherAdmin);
        $this->post(route('whatsapp.outbox.retry', $failedRow))->assertForbidden();

        // Kepala Toko boleh melanjutkan (retry pesan milik ownerAdmin & kirim kontak)
        $this->actingAsActiveUser($kepala);
        $this->post(route('whatsapp.outbox.retry', $failedRow))
            ->assertRedirect(route('services.show', $service));
        $this->assertSame(WaOutboxStatus::PENDING, $failedRow->refresh()->status);

        $this->post(route('services.whatsapp.contact', $service), ['text' => 'Pesan lanjutan dari Kepala Toko.'])
            ->assertRedirect(route('services.show', $service))
            ->assertSessionHas('status');
    }
}
