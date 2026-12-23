<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use App\Services\PhotoStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UiPolishParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_main_pages_return_200_for_each_role_with_progressive_ui_markup(): void
    {
        $this->withoutVite();

        $kepala = User::factory()->kepalaToko()->create();
        $admin = User::factory()->adminService()->create();
        $teknisi = User::factory()->teknisi()->create();

        $customer = Customer::factory()->create();
        $device = Device::factory()->for($customer)->create();
        $service = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'created_by' => $admin->id,
            'technician_id' => $teknisi->id,
            'status' => ServiceStatus::PROSES,
        ]);

        // Kepala Toko: semua halaman operasional + manajemen
        $this->actingAsActiveUser($kepala);
        foreach ([
            route('dashboard'),
            route('services.index'),
            route('services.create'),
            route('services.show', $service),
            route('customers.index'),
            route('devices.index'),
            route('users.index'),
            route('reports.index'),
            route('settings.index'),
            route('profile.show'),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        // Admin Service: operasional + profil
        $this->actingAsActiveUser($admin);
        foreach ([
            route('dashboard'),
            route('services.index'),
            route('services.create'),
            route('services.show', $service),
            route('customers.index'),
            route('devices.index'),
            route('profile.show'),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        // Teknisi: dashboard, daftar tiket, detail tiket, profil
        $this->actingAsActiveUser($teknisi);
        foreach ([
            route('dashboard'),
            route('services.index'),
            route('services.show', $service),
            route('profile.show'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_pages_keep_native_select_and_date_inputs_with_aria_and_interactive_hooks(): void
    {
        $this->withoutVite();

        $kepala = User::factory()->kepalaToko()->create();
        $teknisi = User::factory()->teknisi()->create();
        $customer = Customer::factory()->create();
        $device = Device::factory()->for($customer)->create();
        $service = Service::factory()->create([
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'created_by' => $kepala->id,
            'technician_id' => $teknisi->id,
            'status' => ServiceStatus::PROSES,
        ]);

        $this->actingAsActiveUser($kepala);

        // Daftar tiket: filter custom-select, date-range-filter, skeleton tabel, page-slide
        $listResponse = $this->get(route('services.index'));
        $listResponse->assertOk();
        $listResponse->assertSee('class="custom-select', false);
        $listResponse->assertSee('class="custom-date-picker', false);
        $listResponse->assertSee('name="status"', false);
        $listResponse->assertSee('name="technicianId"', false);
        $listResponse->assertSee('name="paymentStatus"', false);
        $listResponse->assertSee('name="dateFrom"', false);
        $listResponse->assertSee('name="dateTo"', false);
        $listResponse->assertSee('type="date"', false);
        $listResponse->assertSee('aria-haspopup="listbox"', false);
        $listResponse->assertSee('aria-haspopup="dialog"', false);
        $listResponse->assertSee('x-data="filterableTable()"', false);
        $listResponse->assertSee('data-page-slide="push"', false);

        // Intake: custom-select & custom-date-picker
        $intakeResponse = $this->get(route('services.create'));
        $intakeResponse->assertOk();
        $intakeResponse->assertSee('name="device[device_type]"', false);
        $intakeResponse->assertSee('name="service[service_type]"', false);
        $intakeResponse->assertSee('name="service[technician_id]"', false);
        $intakeResponse->assertSee('name="service[estimated_completion]"', false);
        $intakeResponse->assertSee('type="date"', false);
        $intakeResponse->assertSee('aria-haspopup="listbox"', false);
        $intakeResponse->assertSee('aria-haspopup="dialog"', false);

        // Detail tiket: anchor-bubble triggers + page-slide pop + native selects
        $detailResponse = $this->get(route('services.show', $service));
        $detailResponse->assertOk();
        $detailResponse->assertSee('data-page-slide="pop"', false);
        $detailResponse->assertSee('data-bubble-trigger="approval-modal"', false);
        $detailResponse->assertSee('data-bubble-trigger="wa-contact-modal"', false);
        $detailResponse->assertSee('data-bubble-trigger="tracking-qr-modal"', false);
        $detailResponse->assertSee('class="anchor-bubble-host"', false);
        $detailResponse->assertSee('name="status"', false);
        $detailResponse->assertSee('name="technician_id"', false);
        $detailResponse->assertSee('name="payment_type"', false);
        $detailResponse->assertSee('name="payment_method"', false);

        // Pengguna, Perangkat, Laporan
        $this->get(route('users.index'))
            ->assertOk()
            ->assertSee('name="role"', false)
            ->assertSee('name="is_active"', false)
            ->assertSee('class="custom-select', false);

        $this->get(route('devices.index'))
            ->assertOk()
            ->assertSee('name="customer_id"', false)
            ->assertSee('class="custom-select', false);

        $this->get(route('reports.index'))
            ->assertOk()
            ->assertSee('name="dateFrom"', false)
            ->assertSee('name="dateTo"', false)
            ->assertSee('name="status"', false)
            ->assertSee('name="technicianId"', false)
            ->assertSee('x-data="filterableTable()"', false);
    }

    public function test_forms_wrapped_with_custom_select_and_date_picker_preserve_business_submissions(): void
    {
        $this->withoutVite();
        Storage::fake(PhotoStorage::DISK);

        $admin = User::factory()->adminService()->create();
        $teknisiA = User::factory()->teknisi()->create(['name' => 'Teknisi Satu']);
        $teknisiB = User::factory()->teknisi()->create(['name' => 'Teknisi Dua']);

        $this->actingAsActiveUser($admin);

        // 1. POST Intake menggunakan nilai <x-select> dan <x-date-picker>
        $intakeResponse = $this->post(route('services.store'), [
            'customer' => [
                'phone' => '081234567890',
                'name' => 'Pelanggan Uji UI',
                'address' => 'Jl. Mawar No. 1',
            ],
            'device' => [
                'device_type' => 'Laptop',
                'brand' => 'Lenovo',
                'model' => 'ThinkPad X1',
                'serial_number' => 'SN-UI-001',
                'notes' => 'Tidak ada',
            ],
            'service' => [
                'accessories' => 'Charger',
                'complaint' => 'Layar berkedip saat dinyalakan.',
                'service_type' => 'Perbaikan',
                'technician_id' => (string) $teknisiA->id,
                'estimated_completion' => '2026-12-30',
            ],
            'photos' => [
                UploadedFile::fake()->image('awal.png', 200, 200),
            ],
        ]);

        $service = Service::query()->latest('id')->firstOrFail();
        $intakeResponse->assertRedirect(route('services.show', $service));
        $this->assertSame($teknisiA->id, $service->technician_id);
        $this->assertSame('2026-12-30', (string) $service->estimated_completion);

        // 2. GET Filter daftar tiket dengan status, teknisi, dan rentang tanggal
        $today = now()->format('Y-m-d');
        $filterResponse = $this->get(route('services.index', [
            'status' => ServiceStatus::MASUK->value,
            'technicianId' => (string) $teknisiA->id,
            'dateFrom' => $today,
            'dateTo' => $today,
        ]));
        $filterResponse->assertOk();
        $filterResponse->assertSee($service->service_code);

        // 3. POST Alih Tiket (menggunakan <x-select name="technician_id">)
        $transferResponse = $this->post(route('services.assign-technician', $service), [
            'transfer_type' => 'TECHNICIAN',
            'technician_id' => (string) $teknisiB->id,
            'reason' => 'Antrean teknisi pertama penuh.',
        ]);
        $transferResponse->assertRedirect(route('services.show', $service));
        $this->assertSame($teknisiB->id, $service->fresh()->technician_id);

        // 4. POST Pembayaran (menggunakan <x-select name="payment_type"> & <x-select name="payment_method">)
        ServiceItem::factory()->create([
            'service_id' => $service->id,
            'item_type' => ItemType::SERVICE,
            'item_name' => 'Jasa Ganti LCD',
            'qty' => 1,
            'unit_price' => 300000,
            'subtotal' => 300000,
            'approval_status' => ApprovalStatus::APPROVED,
            'is_locked' => true,
        ]);

        $paymentResponse = $this->post(route('services.payments.store', $service), [
            'payment_type' => PaymentType::PAYMENT->value,
            'payment_method' => PaymentMethod::TRANSFER->value,
            'amount' => '150000',
            'note' => 'DP transfer bank',
        ]);
        $paymentResponse->assertRedirect();
        $this->assertDatabaseHas('payments', [
            'service_id' => $service->id,
            'payment_type' => PaymentType::PAYMENT->value,
            'payment_method' => PaymentMethod::TRANSFER->value,
            'amount' => 150000,
        ]);
    }
}
