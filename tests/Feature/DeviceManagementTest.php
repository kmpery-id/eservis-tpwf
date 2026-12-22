<?php

namespace Tests\Feature;

use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Service;
use App\Models\User;
use App\Support\Format;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_access_control_allows_office_roles_and_blocks_guest_and_teknisi(): void
    {
        $device = Device::factory()->create();

        $this->get('/devices')->assertRedirect('/login');
        $this->post('/devices', [])->assertRedirect('/login');
        $this->put("/devices/{$device->id}", [])->assertRedirect('/login');

        $teknisi = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($teknisi);
        $this->get('/devices')->assertRedirect('/dashboard');
        $this->post('/devices', [])->assertRedirect('/dashboard');
        $this->put("/devices/{$device->id}", [])->assertRedirect('/dashboard');

        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);
        $this->get('/devices')
            ->assertOk()
            ->assertSee('Perangkat')
            ->assertSee('Tambah Perangkat');

        $kepala = User::factory()->kepalaToko()->create();
        $this->actingAsActiveUser($kepala);
        $this->get('/devices')->assertOk();

        // Tidak ada rute hapus perangkat
        $this->delete("/devices/{$device->id}")->assertStatus(405);
    }

    public function test_list_joins_customer_name_orders_newest_first_and_paginates_twenty_per_page(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $customer = Customer::factory()->create(['name' => 'Pemilik Utama']);

        $oldest = Device::factory()->create([
            'customer_id' => $customer->id,
            'model' => 'MODEL-LAMA-001',
            'created_at' => now()->subDays(30),
        ]);

        for ($i = 1; $i <= 21; $i++) {
            Device::factory()->create([
                'customer_id' => $customer->id,
                'model' => sprintf('MODEL-TENGAH-%02d', $i),
                'created_at' => now()->subDays(25 - $i),
            ]);
        }

        $newest = Device::factory()->create([
            'customer_id' => $customer->id,
            'model' => 'MODEL-BARU-999',
            'created_at' => now()->addMinute(),
        ]);

        $this->get('/devices')
            ->assertOk()
            ->assertSee('Pemilik Utama')
            ->assertSee($newest->model)
            ->assertDontSee($oldest->model)
            ->assertSee('Menampilkan 1-20 dari 23 data');

        $this->get('/devices?page=2')
            ->assertOk()
            ->assertSee($oldest->model)
            ->assertDontSee($newest->model)
            ->assertSee('Menampilkan 21-23 dari 23 data');
    }

    public function test_search_matches_every_device_column_and_customer_name_and_filters_by_customer_id(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $customerA = Customer::factory()->create(['name' => 'Citra Melati']);
        $customerB = Customer::factory()->create(['name' => 'Dodi Pratama']);

        $deviceA = Device::factory()->create([
            'customer_id' => $customerA->id,
            'device_type' => 'Ultrabook',
            'brand' => 'AsusZen',
            'model' => 'UX425EA',
            'serial_number' => 'SN-UNIK-8899',
        ]);
        $deviceB = Device::factory()->create([
            'customer_id' => $customerB->id,
            'device_type' => 'Printer',
            'brand' => 'CanonPix',
            'model' => 'G2010',
            'serial_number' => 'SN-LAIN-1122',
        ]);

        foreach (['Ultrabook', 'AsusZen', 'UX425EA', 'SN-UNIK-8899', 'Citra Melati'] as $query) {
            $this->get('/devices?q='.urlencode($query))
                ->assertOk()
                ->assertSee($deviceA->model)
                ->assertDontSee($deviceB->model);
        }

        $this->get("/devices?customerId={$customerB->id}")
            ->assertOk()
            ->assertSee($deviceB->model)
            ->assertDontSee($deviceA->model);
    }

    public function test_create_and_update_device_succeed_and_redirect_to_selected(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        // Tanpa pelanggan tombol simpan nonaktif
        $this->get('/devices')
            ->assertOk()
            ->assertSee('disabled', false)
            ->assertSee('value="Laptop"', false);

        $customer1 = Customer::factory()->create(['name' => 'Zainal Abidin']);
        $customer2 = Customer::factory()->create(['name' => 'Agus Salim']);

        // Select pelanggan diurutkan berdasarkan nama (Agus sebelum Zainal)
        $this->get('/devices')
            ->assertOk()
            ->assertSeeInOrder(['Agus Salim', 'Zainal Abidin']);

        $createResponse = $this->post('/devices', [
            'customer_id' => $customer1->id,
            'device_type' => '  Laptop  ',
            'brand' => '  Lenovo  ',
            'model' => '  IdeaPad 5  ',
            'serial_number' => '  SN-12345  ',
            'notes' => '  Bodi mulus  ',
        ]);

        $device = Device::query()->where('serial_number', 'SN-12345')->firstOrFail();

        $createResponse->assertRedirect(route('devices.index', ['selected' => $device->id]))
            ->assertSessionHas('status', 'Perangkat berhasil ditambahkan.');

        $this->assertSame($customer1->id, $device->customer_id);
        $this->assertSame('Laptop', $device->device_type);
        $this->assertSame('Lenovo', $device->brand);
        $this->assertSame('IdeaPad 5', $device->model);
        $this->assertSame('Bodi mulus', $device->notes);

        $updateResponse = $this->put("/devices/{$device->id}", [
            'customer_id' => $customer2->id,
            'device_type' => 'PC Desktop',
            'brand' => 'HP',
            'model' => 'ProDesk 400',
            'serial_number' => '',
            'notes' => '',
        ]);

        $updateResponse->assertRedirect(route('devices.index', ['selected' => $device->id]))
            ->assertSessionHas('status', 'Perubahan perangkat berhasil disimpan.');

        $device->refresh();
        $this->assertSame($customer2->id, $device->customer_id);
        $this->assertSame('PC Desktop', $device->device_type);
        $this->assertSame('HP', $device->brand);
        $this->assertSame('ProDesk 400', $device->model);
        $this->assertNull($device->serial_number);
        $this->assertNull($device->notes);
    }

    public function test_invalid_customer_and_missing_required_fields_are_rejected(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $customer = Customer::factory()->create();

        // Pelanggan tidak ada
        $this->from('/devices')
            ->post('/devices', [
                'customer_id' => 999999,
                'device_type' => 'Laptop',
                'brand' => 'Asus',
                'model' => 'VivoBook',
            ])
            ->assertRedirect('/devices')
            ->assertSessionHasErrors('customer_id');

        // Field wajib kosong -> pesan Bahasa Indonesia sesuai asli
        $this->from('/devices')
            ->post('/devices', [
                'customer_id' => '',
                'device_type' => '',
                'brand' => '',
                'model' => '',
            ])
            ->assertRedirect('/devices')
            ->assertSessionHasErrors([
                'customer_id' => 'Pelanggan, jenis perangkat, merk, dan model wajib diisi.',
                'device_type' => 'Pelanggan, jenis perangkat, merk, dan model wajib diisi.',
                'brand' => 'Pelanggan, jenis perangkat, merk, dan model wajib diisi.',
                'model' => 'Pelanggan, jenis perangkat, merk, dan model wajib diisi.',
            ]);

        // Jenis perangkat kurang dari 2 karakter
        $this->from('/devices')
            ->post('/devices', [
                'customer_id' => $customer->id,
                'device_type' => 'X',
                'brand' => 'Asus',
                'model' => 'VivoBook',
            ])
            ->assertRedirect('/devices')
            ->assertSessionHasErrors('device_type');

        $this->assertSame(0, Device::query()->count());
    }

    public function test_selected_device_displays_owner_phone_details_and_latest_ten_services(): void
    {
        $admin = User::factory()->adminService()->create();
        $teknisi = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($admin);

        $customer = Customer::factory()->create([
            'name' => 'Siti Aminah',
            'phone' => '0819-7788-9900',
            'normalized_phone' => '6281977889900',
        ]);
        $device = Device::factory()->create([
            'customer_id' => $customer->id,
            'device_type' => 'Laptop',
            'brand' => 'Dell',
            'model' => 'Latitude 5420',
            'serial_number' => 'SN-DELL-5420',
            'notes' => 'Engsel kanan sedikit longgar',
        ]);

        $services = [];
        for ($i = 1; $i <= 11; $i++) {
            $services[$i] = Service::factory()->create([
                'service_code' => sprintf('SRV-2026-%04d', 100 + $i),
                'customer_id' => $customer->id,
                'device_id' => $device->id,
                'technician_id' => $teknisi->id,
                'created_by' => $admin->id,
                'status' => ServiceStatus::SELESAI,
                'received_at' => now()->subDays(15 - $i),
            ]);
        }

        $this->get("/devices?selected={$device->id}")
            ->assertOk()
            ->assertSee('Edit Perangkat')
            ->assertSee('Update Perangkat')
            ->assertSee('Detail Perangkat')
            ->assertSee('Laptop Dell Latitude 5420')
            ->assertSee('Siti Aminah - 0819-7788-9900')
            ->assertSee('SN-DELL-5420')
            ->assertSee('Engsel kanan sedikit longgar')
            ->assertSee($services[11]->service_code)
            ->assertSee($services[2]->service_code)
            ->assertDontSee($services[1]->service_code)
            ->assertSee('/services/'.$services[11]->id)
            ->assertSee('Selesai')
            ->assertSee(Format::dateText($services[11]->received_at));
    }
}
