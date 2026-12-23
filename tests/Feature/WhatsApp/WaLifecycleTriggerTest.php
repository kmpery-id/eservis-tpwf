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
use App\Services\ProgressService;
use App\Services\ServiceIntakeService;
use App\Services\WhatsApp\WaOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class WaLifecycleTriggerTest extends TestCase
{
    use RefreshDatabase;

    public function test_intake_ready_for_pickup_and_pickup_triggers_enqueue_when_wa_notify_and_auto_send(): void
    {
        Storage::fake('local');
        Http::fake();
        config(['whatsapp.enabled' => false]);

        $admin = User::factory()->adminService()->create();
        $tech = User::factory()->teknisi()->create();

        app(WaOutbox::class)->updateSettings(['auto_send' => true, 'test_mode' => true, 'test_number' => '081122334455'], $admin->id);

        $photo = UploadedFile::fake()->image('awal.png', 400, 300);
        $service = app(ServiceIntakeService::class)->create($admin, [
            'customer' => [
                'name' => 'Hendra Wijaya',
                'phone' => '081234567891',
                'address' => 'Jl. Pengayoman',
            ],
            'device' => [
                'device_type' => 'Laptop',
                'brand' => 'Asus',
                'model' => 'VivoBook',
            ],
            'service' => [
                'service_type' => 'Perbaikan',
                'technician_id' => $tech->id,
                'complaint' => 'Mati total',
                'condition_received' => 'Baret halus',
                'dp_amount' => 50000,
                'dp_method' => 'CASH',
            ],
        ], [$photo]);

        $intakeRow = WaOutboxMessage::query()
            ->where('service_id', $service->id)
            ->where('event_type', WaEventType::INTAKE)
            ->first();

        $this->assertNotNull($intakeRow);
        $this->assertSame(WaOutboxStatus::PENDING, $intakeRow->status);
        $this->assertSame('6281234567891', $intakeRow->recipient_phone);
        $this->assertSame('INTAKE:'.$service->id, $intakeRow->dedupe_key);

        // Siap diambil (SELESAI -> MENUNGGU_DIAMBIL)
        $service->forceFill(['status' => ServiceStatus::SELESAI])->save();
        app(ProgressService::class)->markReadyForPickup($service, $admin);

        $readyRow = WaOutboxMessage::query()
            ->where('service_id', $service->id)
            ->where('event_type', WaEventType::READY_FOR_PICKUP)
            ->first();

        $this->assertNotNull($readyRow);
        $this->assertSame(WaOutboxStatus::PENDING, $readyRow->status);
        $this->assertSame('READY_FOR_PICKUP:'.$service->id, $readyRow->dedupe_key);

        // Serah terima (MENUNGGU_DIAMBIL -> DIAMBIL)
        $handoverPhoto = UploadedFile::fake()->image('serah.png', 400, 300);
        app(ProgressService::class)->pickup($service, $admin, 'Diserahkan lengkap', [$handoverPhoto]);

        $pickupRow = WaOutboxMessage::query()
            ->where('service_id', $service->id)
            ->where('event_type', WaEventType::PICKUP)
            ->first();

        $this->assertNotNull($pickupRow);
        $this->assertSame(WaOutboxStatus::PENDING, $pickupRow->status);
        $this->assertSame('PICKUP:'.$service->id, $pickupRow->dedupe_key);

        // Default WHATSAPP_ENABLED=false tidak boleh mengirim HTTP apa pun
        Http::assertNothingSent();
    }

    public function test_ready_and_pickup_do_not_enqueue_when_wa_notify_is_false(): void
    {
        Storage::fake('local');
        $admin = User::factory()->adminService()->create();
        app(WaOutbox::class)->updateSettings(['auto_send' => true], $admin->id);

        $customer = Customer::factory()->create(['phone' => '081234567899', 'normalized_phone' => '6281234567899']);
        $device = Device::factory()->create(['customer_id' => $customer->id]);
        $service = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'status' => ServiceStatus::SELESAI,
            'wa_notify' => false,
            'estimated_cost' => 0,
            'created_by' => $admin->id,
        ]);

        app(ProgressService::class)->markReadyForPickup($service, $admin);
        app(ProgressService::class)->pickup($service->refresh(), $admin, 'Bukti', [UploadedFile::fake()->image('b.png')]);

        $this->assertSame(0, WaOutboxMessage::query()->where('service_id', $service->id)->count());
    }

    public function test_after_commit_does_not_enqueue_when_transaction_rolls_back(): void
    {
        $admin = User::factory()->adminService()->create();
        app(WaOutbox::class)->updateSettings(['auto_send' => true], $admin->id);

        $customer = Customer::factory()->create(['phone' => '081200001111', 'normalized_phone' => '6281200001111']);
        $device = Device::factory()->create(['customer_id' => $customer->id]);
        $service = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'status' => ServiceStatus::SELESAI,
            'wa_notify' => true,
            'created_by' => $admin->id,
        ]);

        try {
            DB::transaction(function () use ($service, $admin): void {
                app(ProgressService::class)->markReadyForPickup($service, $admin);
                throw new RuntimeException('Simulasi rollback');
            });
        } catch (RuntimeException) {
            // diharapkan
        }

        $this->assertSame(ServiceStatus::SELESAI, $service->refresh()->status);
        $this->assertSame(0, WaOutboxMessage::query()->where('service_id', $service->id)->count());
    }
}
