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

class CustomerManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_access_control_allows_office_roles_and_blocks_guest_and_teknisi(): void
    {
        $customer = Customer::factory()->create();

        $this->get('/customers')->assertRedirect('/login');
        $this->post('/customers', [])->assertRedirect('/login');
        $this->put("/customers/{$customer->id}", [])->assertRedirect('/login');

        $teknisi = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($teknisi);
        $this->get('/customers')->assertRedirect('/dashboard');
        $this->post('/customers', [
            'name' => 'Test Pelanggan',
            'phone' => '081234567890',
        ])->assertRedirect('/dashboard');
        $this->put("/customers/{$customer->id}", [
            'name' => 'Ubah Pelanggan',
            'phone' => '081234567890',
        ])->assertRedirect('/dashboard');

        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);
        $this->get('/customers')
            ->assertOk()
            ->assertSee('Pelanggan')
            ->assertSee('Tambah Pelanggan');

        $kepala = User::factory()->kepalaToko()->create();
        $this->actingAsActiveUser($kepala);
        $this->get('/customers')->assertOk();

        // Tidak ada rute hapus pelanggan
        $this->delete("/customers/{$customer->id}")->assertStatus(405);
    }

    public function test_list_orders_newest_first_and_paginates_twenty_per_page(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $oldest = Customer::factory()->create([
            'name' => 'Pelanggan Paling Lama',
            'created_at' => now()->subDays(30),
        ]);

        for ($i = 1; $i <= 23; $i++) {
            Customer::factory()->create([
                'name' => sprintf('Pelanggan Tengah %02d', $i),
                'created_at' => now()->subDays(25 - $i),
            ]);
        }

        $newest = Customer::factory()->create([
            'name' => 'Pelanggan Paling Baru',
            'created_at' => now()->addMinute(),
        ]);

        $page1 = $this->get('/customers');
        $page1->assertOk()
            ->assertSee($newest->name)
            ->assertDontSee($oldest->name)
            ->assertSee('Menampilkan 1-20 dari 25 data');

        $page2 = $this->get('/customers?page=2');
        $page2->assertOk()
            ->assertSee($oldest->name)
            ->assertDontSee($newest->name)
            ->assertSee('Menampilkan 21-25 dari 25 data');
    }

    public function test_search_matches_name_phone_and_normalized_phone(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $target = Customer::factory()->create([
            'name' => 'Rina Kartika',
            'phone' => '0813-4455-6677',
            'normalized_phone' => '6281344556677',
        ]);
        $other = Customer::factory()->create([
            'name' => 'Bambang Sudrajat',
            'phone' => '0852-9988-1122',
            'normalized_phone' => '6285299881122',
        ]);

        $this->get('/customers?q=Kartika')
            ->assertOk()
            ->assertSee($target->name)
            ->assertDontSee($other->name);

        $this->get('/customers?q=0813-4455')
            ->assertOk()
            ->assertSee($target->name)
            ->assertDontSee($other->name);

        $this->get('/customers?q=6281344556677')
            ->assertOk()
            ->assertSee($target->name)
            ->assertDontSee($other->name);
    }

    public function test_create_customer_normalizes_phone_and_redirects_to_selected(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $response = $this->post('/customers', [
            'name' => '  Dewi Lestari  ',
            'phone' => '0812-3456-7890',
            'address' => '  Jl. Merdeka No. 10  ',
        ]);

        $created = Customer::query()->where('normalized_phone', '6281234567890')->firstOrFail();

        $response->assertRedirect(route('customers.index', ['selected' => $created->id]))
            ->assertSessionHas('status', 'Pelanggan berhasil ditambahkan.');

        $this->assertSame('Dewi Lestari', $created->name);
        $this->assertSame('0812-3456-7890', $created->phone);
        $this->assertSame('6281234567890', $created->normalized_phone);
        $this->assertSame('Jl. Merdeka No. 10', $created->address);
    }

    public function test_invalid_phone_or_name_is_rejected(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $this->from('/customers')
            ->post('/customers', [
                'name' => 'A',
                'phone' => '081234567890',
            ])
            ->assertRedirect('/customers')
            ->assertSessionHasErrors('name');

        $this->from('/customers')
            ->post('/customers', [
                'name' => 'Pelanggan Valid',
                'phone' => '12345678901',
            ])
            ->assertRedirect('/customers')
            ->assertSessionHasErrors([
                'phone' => 'Nomor HP harus valid untuk Indonesia.',
            ]);

        $this->from('/customers')
            ->post('/customers', [
                'name' => 'Pelanggan Valid',
                'phone' => '08123456',
            ])
            ->assertRedirect('/customers')
            ->assertSessionHasErrors([
                'phone' => 'Nomor HP harus valid untuk Indonesia.',
            ]);

        $this->assertSame(0, Customer::query()->count());
    }

    public function test_duplicate_normalized_phone_is_rejected_with_exact_messages_on_create_and_update(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $first = Customer::factory()->create([
            'name' => 'Pelanggan Pertama',
            'phone' => '0812-3456-7890',
            'normalized_phone' => '6281234567890',
        ]);
        $second = Customer::factory()->create([
            'name' => 'Pelanggan Kedua',
            'phone' => '0857-0000-1111',
            'normalized_phone' => '6285700001111',
        ]);

        // Buat dengan format berbeda tetapi hasil normalisasi sama
        $this->from('/customers')
            ->post('/customers', [
                'name' => 'Pelanggan Baru',
                'phone' => '+62 812 3456 7890',
            ])
            ->assertRedirect('/customers')
            ->assertSessionHasErrors([
                'phone' => 'Nomor HP sudah terdaftar pada pelanggan lain. Cek data existing sebelum membuat pelanggan baru.',
            ]);

        // Ubah memakai nomor milik pelanggan lain
        $this->from("/customers?selected={$second->id}")
            ->put("/customers/{$second->id}", [
                'name' => 'Pelanggan Kedua',
                'phone' => '+62 812 3456 7890',
                'address' => '',
            ])
            ->assertRedirect("/customers?selected={$second->id}")
            ->assertSessionHasErrors([
                'phone' => 'Nomor HP sudah digunakan pelanggan lain.',
            ]);

        // Ubah milik sendiri (termasuk ganti format nomor sendiri) diperbolehkan
        $this->put("/customers/{$first->id}", [
            'name' => 'Pelanggan Pertama Diubah',
            'phone' => '+62 812 3456 7890',
            'address' => 'Alamat Baru',
        ])
            ->assertRedirect(route('customers.index', ['selected' => $first->id]))
            ->assertSessionHas('status', 'Perubahan pelanggan berhasil disimpan.');

        $first->refresh();
        $this->assertSame('Pelanggan Pertama Diubah', $first->name);
        $this->assertSame('+62 812 3456 7890', $first->phone);
        $this->assertSame('6281234567890', $first->normalized_phone);
        $this->assertSame('Alamat Baru', $first->address);
    }

    public function test_selected_customer_displays_edit_form_devices_newest_first_and_latest_ten_services(): void
    {
        $admin = User::factory()->adminService()->create();
        $teknisi = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($admin);

        $customer = Customer::factory()->create([
            'name' => 'Hendra Wijaya',
            'phone' => '0811-2233-4455',
            'normalized_phone' => '6281122334455',
            'address' => 'Jl. Sudirman 45',
        ]);

        $olderDevice = Device::factory()->create([
            'customer_id' => $customer->id,
            'device_type' => 'Printer',
            'brand' => 'Epson',
            'model' => 'L3210',
            'serial_number' => 'SN-OLD-01',
            'created_at' => now()->subDays(5),
        ]);
        $newerDevice = Device::factory()->create([
            'customer_id' => $customer->id,
            'device_type' => 'Laptop',
            'brand' => 'Lenovo',
            'model' => 'ThinkPad X1',
            'serial_number' => 'SN-NEW-02',
            'created_at' => now(),
        ]);

        // Buat 12 servis untuk memastikan hanya 10 terbaru yang tampil
        $services = [];
        for ($i = 1; $i <= 12; $i++) {
            $services[$i] = Service::factory()->create([
                'service_code' => sprintf('SRV-2026-%04d', $i),
                'customer_id' => $customer->id,
                'device_id' => $newerDevice->id,
                'technician_id' => $teknisi->id,
                'created_by' => $admin->id,
                'status' => ServiceStatus::PROSES,
                'received_at' => now()->subDays(20 - $i),
            ]);
        }

        $response = $this->get("/customers?selected={$customer->id}");
        $response->assertOk()
            ->assertSee('Edit Pelanggan')
            ->assertSee('Update Pelanggan')
            ->assertSee('Detail Pelanggan')
            ->assertSee($customer->name)
            ->assertSee($customer->phone)
            ->assertSee($customer->address)
            ->assertSeeInOrder(['SN-NEW-02', 'SN-OLD-01'])
            ->assertSee($services[12]->service_code)
            ->assertSee($services[3]->service_code)
            ->assertDontSee($services[2]->service_code)
            ->assertDontSee($services[1]->service_code)
            ->assertSee('/services/'.$services[12]->id)
            ->assertSee('Dalam Proses')
            ->assertSee(Format::dateText($services[12]->received_at));
    }
}
