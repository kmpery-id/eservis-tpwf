<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\ServiceActivityPhoto;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use App\Services\PhotoStorage;
use App\Services\ServiceCodeGenerator;
use App\Services\ServiceIntakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ServiceIntakeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake(PhotoStorage::DISK);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        $base = [
            'customer' => [
                'phone' => '0812-3456-7890',
                'name' => 'Andi Pratama',
                'address' => 'Jl. Merdeka No. 10',
            ],
            'device' => [
                'device_type' => 'Laptop',
                'brand' => 'Asus',
                'model' => 'ROG Strix',
                'serial_number' => 'SN-ASUS-001',
                'notes' => 'Expired',
            ],
            'service' => [
                'service_type' => 'Perbaikan',
                'technician_id' => '',
                'complaint' => 'Laptop mati total saat dinyalakan.',
                'accessories' => 'Charger dan tas',
                'estimated_completion' => '2026-12-30',
            ],
            'photos' => [
                UploadedFile::fake()->image('kondisi-depan.jpg'),
            ],
        ];

        return array_replace_recursive($base, $overrides);
    }

    public function test_create_page_renders_all_fields_and_only_active_technicians_sorted_by_name(): void
    {
        $admin = User::factory()->adminService()->create(['name' => 'Admin Satu']);
        User::factory()->kepalaToko()->create(['name' => 'Kepala Toko']);
        User::factory()->teknisi()->create(['name' => 'Zaki Teknisi', 'is_active' => true]);
        User::factory()->teknisi()->create(['name' => 'Budi Teknisi', 'is_active' => true]);
        User::factory()->teknisi()->inactive()->create(['name' => 'Nonaktif Teknisi']);

        $this->actingAsActiveUser($admin);

        $response = $this->get('/services/new');

        $response->assertOk()
            ->assertSee('Buat Tiket Servis')
            ->assertSee('Tiket Servis')
            ->assertSee('Buat Baru')
            ->assertSee('Informasi Pelanggan')
            ->assertSee('Informasi Perangkat')
            ->assertSee('Detail Servis')
            ->assertSee('name="customer[phone]"', false)
            ->assertSee('name="customer[name]"', false)
            ->assertSee('name="customer[address]"', false)
            ->assertSee('name="device[device_type]"', false)
            ->assertSee('name="device[brand]"', false)
            ->assertSee('name="device[model]"', false)
            ->assertSee('name="device[serial_number]"', false)
            ->assertSee('name="device[notes]"', false)
            ->assertSee('name="service[accessories]"', false)
            ->assertSee('name="service[complaint]"', false)
            ->assertSee('name="photos[]"', false)
            ->assertSee('name="service[service_type]"', false)
            ->assertSee('name="service[technician_id]"', false)
            ->assertSee('name="service[estimated_completion]"', false)
            ->assertSee('Gunakan JPG, PNG, atau WebP maksimal 5 MB per foto.')
            ->assertSee('Claim Garansi')
            ->assertSeeInOrder(['Budi Teknisi', 'Zaki Teknisi'])
            ->assertDontSee('Nonaktif Teknisi');
    }

    public function test_office_can_create_intake_with_new_customer_device_photos_and_redirects_to_detail(): void
    {
        $admin = User::factory()->adminService()->create();
        $technician = User::factory()->teknisi()->create(['name' => 'Rudi Teknisi']);
        $this->actingAsActiveUser($admin);

        $payload = $this->validPayload([
            'service' => [
                'technician_id' => $technician->id,
                'estimated_cost' => 950000,
            ],
            'photos' => [
                UploadedFile::fake()->image('nama-asli-user-1.jpg'),
                UploadedFile::fake()->image('nama-asli-user-2.png'),
            ],
        ]);

        $response = $this->post('/services', $payload);

        $service = Service::query()->firstOrFail();
        $response->assertRedirect(route('services.show', $service))
            ->assertSessionHas('status', 'Tiket servis berhasil dibuat.');

        $year = (int) now()->year;
        $this->assertSame("SRV-{$year}-0001", $service->service_code);
        $this->assertSame(18, strlen($service->public_token));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{18}$/', $service->public_token);
        $this->assertSame(ServiceStatus::MASUK, $service->status);
        $this->assertSame(0, $service->estimated_cost);
        $this->assertSame(ServiceIntakeService::DEFAULT_CONDITION_RECEIVED, $service->condition_received);
        $this->assertSame('Charger dan tas', $service->accessories);
        $this->assertSame('2026-12-30', $service->estimated_completion);
        $this->assertTrue($service->wa_notify);
        $this->assertSame($admin->id, $service->created_by);
        $this->assertSame($technician->id, $service->technician_id);

        $this->assertDatabaseHas('customers', [
            'id' => $service->customer_id,
            'name' => 'Andi Pratama',
            'phone' => '0812-3456-7890',
            'normalized_phone' => '6281234567890',
            'address' => 'Jl. Merdeka No. 10',
        ]);

        $this->assertDatabaseHas('devices', [
            'id' => $service->device_id,
            'customer_id' => $service->customer_id,
            'device_type' => 'Laptop',
            'brand' => 'Asus',
            'model' => 'ROG Strix',
            'serial_number' => 'SN-ASUS-001',
            'notes' => 'Expired',
        ]);

        $this->assertDatabaseHas('service_status_history', [
            'service_id' => $service->id,
            'status' => ServiceStatus::MASUK->value,
            'note' => 'Perangkat diterima dan tiket servis dibuat.',
            'changed_by' => $admin->id,
        ]);

        $activity = ServiceActivity::query()->where('service_id', $service->id)->firstOrFail();
        $this->assertSame(ActivityType::INTAKE, $activity->activity_type);
        $this->assertSame('Foto kondisi awal saat perangkat diterima.', $activity->note);
        $this->assertSame($admin->id, $activity->created_by);

        $photos = ServiceActivityPhoto::query()->where('activity_id', $activity->id)->get();
        $this->assertCount(2, $photos);
        foreach ($photos as $photo) {
            $this->assertStringNotContainsString('nama-asli-user', $photo->stored_name);
            $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $photo->public_token);
            Storage::disk(PhotoStorage::DISK)->assertExists(PhotoStorage::DIRECTORY.'/'.$photo->stored_name);
        }

        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee($service->service_code)
            ->assertSee('Masuk')
            ->assertSee('Andi Pratama')
            ->assertSee('Laptop')
            ->assertSee('Asus')
            ->assertSee('ROG Strix')
            ->assertSee('Laptop mati total saat dinyalakan.')
            ->assertSee(route('photos.show', $photos[0]->public_token), false)
            ->assertSee(route('photos.show', $photos[1]->public_token), false);
    }

    public function test_existing_customer_with_different_phone_format_is_reused_and_device_is_always_new(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $existing = Customer::factory()->create([
            'name' => 'Pelanggan Lama',
            'phone' => '0812-3456-7890',
            'normalized_phone' => '6281234567890',
            'address' => 'Alamat Lama',
        ]);
        Device::factory()->for($existing)->create([
            'device_type' => 'Laptop',
            'brand' => 'Asus',
            'model' => 'ROG Strix',
            'serial_number' => 'SN-ASUS-001',
        ]);

        $this->post('/services', $this->validPayload([
            'customer' => [
                'phone' => '+62 812 3456 7890',
                'name' => 'Nama Beda',
                'address' => 'Alamat Baru',
            ],
        ]))->assertRedirect();

        $this->assertSame(1, Customer::query()->count());
        $existing->refresh();
        $this->assertSame('Alamat Baru', $existing->address);
        $this->assertSame('Pelanggan Lama', $existing->name);
        $this->assertSame(2, Device::query()->where('customer_id', $existing->id)->count());

        // Jika alamat kosong pada intake berikutnya, alamat lama dipertahankan.
        $this->post('/services', $this->validPayload([
            'customer' => [
                'phone' => '6281234567890',
                'name' => 'Pelanggan Lama',
                'address' => '',
            ],
        ]))->assertRedirect();

        $this->assertSame(1, Customer::query()->count());
        $this->assertSame('Alamat Baru', $existing->refresh()->address);
        $this->assertSame(3, Device::query()->where('customer_id', $existing->id)->count());
    }

    public function test_rejects_invalid_non_technician_or_inactive_technician(): void
    {
        $admin = User::factory()->adminService()->create();
        $otherAdmin = User::factory()->adminService()->create();
        $inactiveTech = User::factory()->teknisi()->inactive()->create();
        $this->actingAsActiveUser($admin);

        foreach ([999999, $otherAdmin->id, $inactiveTech->id] as $badTechnicianId) {
            $this->from('/services/new')
                ->post('/services', $this->validPayload([
                    'service' => ['technician_id' => $badTechnicianId],
                ]))
                ->assertRedirect('/services/new')
                ->assertSessionHasErrors([
                    'service.technician_id' => 'Teknisi tidak ditemukan.',
                ]);
        }

        $this->assertSame(0, Service::query()->count());
    }

    public function test_warranty_claim_forces_status_claim_garansi_null_technician_two_histories_and_rejects_dp(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $technician = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($kepala);

        // DP > 0 ditolak pada Claim Garansi.
        $this->from('/services/new')
            ->post('/services', $this->validPayload([
                'service' => [
                    'service_type' => Service::TYPE_WARRANTY_CLAIM,
                    'dp_amount' => 50000,
                    'dp_method' => 'CASH',
                ],
            ]))
            ->assertRedirect('/services/new')
            ->assertSessionHasErrors([
                'service.dp_amount' => 'Tiket claim garansi tidak memakai DP karena tanpa biaya.',
            ]);

        $this->assertSame(0, Service::query()->count());

        // Claim Garansi sukses meski technician_id dikirim: dipaksa null, 2 riwayat status.
        $this->post('/services', $this->validPayload([
            'service' => [
                'service_type' => Service::TYPE_WARRANTY_CLAIM,
                'technician_id' => $technician->id,
                'dp_amount' => 0,
            ],
        ]))->assertRedirect();

        $service = Service::query()->firstOrFail();
        $this->assertSame(ServiceStatus::CLAIM_GARANSI, $service->status);
        $this->assertNull($service->technician_id);
        $this->assertSame(0, $service->estimated_cost);
        $this->assertSame(0, Payment::query()->count());

        $histories = ServiceStatusHistory::query()
            ->where('service_id', $service->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $histories);
        $this->assertSame(ServiceStatus::MASUK, $histories[0]->status);
        $this->assertSame('Perangkat diterima dan tiket servis dibuat.', $histories[0]->note);
        $this->assertSame(ServiceStatus::CLAIM_GARANSI, $histories[1]->status);
        $this->assertSame(
            'Tiket claim garansi: perangkat diproses melalui service center resmi.',
            $histories[1]->note,
        );
    }

    public function test_dp_creates_payment_and_requires_dp_method(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $this->from('/services/new')
            ->post('/services', $this->validPayload([
                'service' => [
                    'dp_amount' => 100000,
                    'dp_method' => '',
                ],
            ]))
            ->assertRedirect('/services/new')
            ->assertSessionHasErrors([
                'service.dp_method' => 'Metode pembayaran DP wajib diisi jika DP lebih dari 0.',
            ]);

        $this->assertSame(0, Payment::query()->count());

        $this->post('/services', $this->validPayload([
            'service' => [
                'dp_amount' => 150000,
                'dp_method' => 'QRIS',
            ],
        ]))->assertRedirect();

        $service = Service::query()->firstOrFail();
        $payment = Payment::query()->where('service_id', $service->id)->firstOrFail();

        $this->assertSame(150000, $payment->amount);
        $this->assertSame(PaymentType::DP, $payment->payment_type);
        $this->assertSame(PaymentMethod::QRIS, $payment->payment_method);
        $this->assertSame('Pembayaran DP saat penerimaan service.', $payment->note);
        $this->assertSame($admin->id, $payment->received_by);
    }

    public function test_validation_rejects_invalid_phone_photos_and_missing_required_fields_and_preserves_old_input(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        // Semua kolom wajib kosong & tanpa foto.
        $emptyResponse = $this->from('/services/new')->post('/services', []);
        $emptyResponse->assertRedirect('/services/new')
            ->assertSessionHasErrors([
                'customer.phone' => 'Nomor telepon pelanggan wajib diisi.',
                'customer.name' => 'Nama pelanggan wajib diisi.',
                'device.device_type' => 'Pilih jenis perangkat.',
                'device.brand' => 'Merk perangkat wajib diisi.',
                'device.model' => 'Model perangkat wajib diisi.',
                'device.serial_number' => 'Serial number wajib diisi.',
                'device.notes' => 'Informasi masa garansi wajib diisi.',
                'service.accessories' => 'Kelengkapan perangkat wajib diisi.',
                'service.complaint' => 'Deskripsi masalah wajib diisi.',
                'service.service_type' => 'Pilih jenis servis.',
                'photos' => 'Minimal satu foto wajib diunggah.',
            ]);

        // Nomor HP tidak valid & old() tetap tersimpan dan dirender di halaman form (alur tanpa JS).
        $this->from('/services/new')
            ->followingRedirects()
            ->post('/services', $this->validPayload([
                'customer' => [
                    'phone' => '12345',
                    'name' => 'Budi Santoso',
                ],
            ]))
            ->assertOk()
            ->assertSee('Nomor HP harus valid untuk Indonesia.')
            ->assertSee('value="Budi Santoso"', false)
            ->assertSee('value="12345"', false);

        // 6 foto ditolak.
        $sixPhotos = [];
        for ($i = 1; $i <= 6; $i++) {
            $sixPhotos[] = UploadedFile::fake()->image("foto-{$i}.jpg");
        }
        $this->from('/services/new')
            ->post('/services', $this->validPayload(['photos' => $sixPhotos]))
            ->assertRedirect('/services/new')
            ->assertSessionHasErrors([
                'photos' => 'Maksimal lima foto kondisi awal.',
            ]);

        // Mime salah ditolak.
        $this->from('/services/new')
            ->post('/services', $this->validPayload([
                'photos' => [UploadedFile::fake()->create('manual.pdf', 20, 'application/pdf')],
            ]))
            ->assertRedirect('/services/new')
            ->assertSessionHasErrors([
                'photos.0' => 'Foto harus berformat JPG, PNG, atau WebP.',
            ]);

        // Ukuran > 5 MB ditolak.
        $this->from('/services/new')
            ->post('/services', $this->validPayload([
                'photos' => [UploadedFile::fake()->image('terlalu-besar.jpg')->size(5121)],
            ]))
            ->assertRedirect('/services/new')
            ->assertSessionHasErrors([
                'photos.0' => 'Ukuran setiap foto maksimal 5 MB.',
            ]);

        // File kosong 0 byte ditolak.
        $this->from('/services/new')
            ->post('/services', $this->validPayload([
                'photos' => [UploadedFile::fake()->create('kosong.jpg', 0, 'image/jpeg')],
            ]))
            ->assertRedirect('/services/new')
            ->assertSessionHasErrors([
                'photos.0' => 'File foto kosong.',
            ]);

        $this->assertSame(0, Service::query()->count());
        $this->assertSame([], Storage::disk(PhotoStorage::DISK)->files(PhotoStorage::DIRECTORY));
    }

    public function test_rolls_back_database_and_deletes_uploaded_files_on_failure(): void
    {
        $admin = User::factory()->adminService()->create();

        $failingGenerator = new class extends ServiceCodeGenerator
        {
            public function next(?int $year = null): string
            {
                throw new RuntimeException('Simulasi kegagalan transaksi database.');
            }
        };

        $intakeService = new ServiceIntakeService($failingGenerator, new PhotoStorage);

        $data = [
            'customer' => [
                'phone' => '081355556666',
                'name' => 'Rollback Test',
                'address' => 'Jl. Gagal',
            ],
            'device' => [
                'device_type' => 'Laptop',
                'brand' => 'Dell',
                'model' => 'XPS 13',
                'serial_number' => 'SN-RB-01',
                'notes' => '1 tahun',
            ],
            'service' => [
                'service_type' => 'Perbaikan',
                'complaint' => 'Layar bergaris',
                'accessories' => 'Charger',
                'dp_amount' => 50000,
                'dp_method' => 'CASH',
            ],
        ];

        $photos = [
            UploadedFile::fake()->image('foto-1.jpg'),
            UploadedFile::fake()->image('foto-2.png'),
        ];

        try {
            $intakeService->create($admin, $data, $photos);
            $this->fail('RuntimeException seharusnya dilempar.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulasi kegagalan transaksi database.', $exception->getMessage());
        }

        $this->assertSame(0, Customer::query()->count());
        $this->assertSame(0, Device::query()->count());
        $this->assertSame(0, Service::query()->count());
        $this->assertSame(0, ServiceStatusHistory::query()->count());
        $this->assertSame(0, ServiceActivity::query()->count());
        $this->assertSame(0, ServiceActivityPhoto::query()->count());
        $this->assertSame(0, Payment::query()->count());
        $this->assertSame([], Storage::disk(PhotoStorage::DISK)->files(PhotoStorage::DIRECTORY));
    }

    public function test_access_control_blocks_guests_and_technicians(): void
    {
        $service = Service::factory()->create();

        // Tamu -> /login
        $this->get('/services/new')->assertRedirect('/login');
        $this->post('/services', $this->validPayload())->assertRedirect('/login');
        $this->get(route('services.show', $service))->assertRedirect('/login');

        // Teknisi -> /dashboard untuk rute intake, boleh lihat detail tiket (read-only)
        $teknisi = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($teknisi);

        $this->get('/services/new')->assertRedirect('/dashboard');
        $this->post('/services', $this->validPayload())->assertRedirect('/dashboard');
        $this->get(route('services.show', $service))->assertOk();
    }

    public function test_public_photo_endpoint_serves_file_with_correct_headers_and_returns_404_for_invalid_token(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $this->post('/services', $this->validPayload([
            'photos' => [UploadedFile::fake()->image('depan.png')],
        ]))->assertRedirect();

        $photo = ServiceActivityPhoto::query()->firstOrFail();

        // Logout untuk memastikan endpoint foto publik tidak butuh autentikasi.
        $this->post('/logout');

        $response = $this->get(route('photos.show', $photo->public_token));
        $response->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('max-age=3600', $cacheControl);

        // Token palsu & token pendek -> 404.
        $this->get('/foto/palsu')->assertNotFound();
        $this->get('/foto/'.str_repeat('a', 48))->assertNotFound();

        // Berkas di disk privat tidak dapat diakses langsung tanpa token.
        $directResponse = $this->get('/storage/'.PhotoStorage::DIRECTORY.'/'.$photo->stored_name);
        $this->assertTrue(in_array($directResponse->status(), [403, 404], true));

        // File hilang di disk -> 404.
        Storage::disk(PhotoStorage::DISK)->delete(PhotoStorage::DIRECTORY.'/'.$photo->stored_name);
        $this->get(route('photos.show', $photo->public_token))->assertNotFound();
    }

    public function test_service_public_tokens_are_18_alphanumeric_and_unique(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $this->post('/services', $this->validPayload())->assertRedirect();
        $this->post('/services', $this->validPayload([
            'customer' => ['phone' => '081399990000', 'name' => 'Pelanggan Dua'],
        ]))->assertRedirect();

        $tokens = Service::query()->pluck('public_token')->all();
        $this->assertCount(2, $tokens);
        $this->assertCount(2, array_unique($tokens));

        foreach ($tokens as $token) {
            $this->assertSame(18, strlen($token));
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{18}$/', $token);
        }
    }
}
