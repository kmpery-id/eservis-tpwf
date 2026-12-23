<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\ApprovalSource;
use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentType;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\CustomerApproval;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\ServiceActivityPhoto;
use App\Models\ServiceItem;
use App\Models\ServiceReview;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use App\Services\PhotoStorage;
use Carbon\Carbon;
use Database\Seeders\DemoSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_populates_all_statuses_workflows_photos_reviews_and_months(): void
    {
        Storage::fake(PhotoStorage::DISK);
        $this->seed(UserSeeder::class);

        $this->artisan('db:seed', ['--class' => DemoSeeder::class])
            ->expectsOutputToContain('Data demo berhasil dibuat')
            ->assertSuccessful();

        // Carbon::setTestNow wajib dikembalikan setelah seeder selesai
        $this->assertFalse(Carbon::hasTestNow());

        // 30 tiket dengan minimal 1 tiket di setiap 12 status
        $this->assertSame(30, Service::query()->count());
        foreach (ServiceStatus::cases() as $status) {
            $count = Service::query()->where('status', $status)->count();
            $this->assertGreaterThanOrEqual(
                1,
                $count,
                "Status {$status->value} seharusnya memiliki minimal 1 tiket demo.",
            );
        }

        // Pembagian kepemilikan admin1/admin2 dan penugasan teknisi1/teknisi2
        $users = User::query()->whereIn('username', ['kepala', 'admin1', 'admin2', 'teknisi1', 'teknisi2'])->pluck('id', 'username');
        $this->assertGreaterThan(0, Service::query()->where('created_by', $users['admin1'])->count());
        $this->assertGreaterThan(0, Service::query()->where('created_by', $users['admin2'])->count());
        $this->assertGreaterThan(0, Service::query()->where('technician_id', $users['teknisi1'])->count());
        $this->assertGreaterThan(0, Service::query()->where('technician_id', $users['teknisi2'])->count());

        // Komponen (tanpa harga) & biaya jasa (subtotal = qty * unit_price)
        $components = ServiceItem::query()->where('item_type', ItemType::COMPONENT)->get();
        $fees = ServiceItem::query()->where('item_type', ItemType::SERVICE)->get();
        $this->assertGreaterThan(0, $components->count());
        $this->assertGreaterThan(0, $fees->count());
        foreach ($components as $component) {
            $this->assertNull($component->unit_price);
            $this->assertNull($component->subtotal);
        }
        foreach ($fees as $fee) {
            $this->assertSame($fee->qty * $fee->unit_price, $fee->subtotal);
        }

        // Siklus revisi APP-1 (REVISION_REQUESTED) -> APP-2 (APPROVED) dan keputusan lewat tracking publik
        $revisedServiceIds = CustomerApproval::query()
            ->where('approval_code', 'APP-2')
            ->pluck('service_id');
        $this->assertGreaterThanOrEqual(1, $revisedServiceIds->count());

        $firstRevisedId = $revisedServiceIds->first();
        $app1 = CustomerApproval::query()
            ->where('service_id', $firstRevisedId)
            ->where('approval_code', 'APP-1')
            ->first();
        $app2 = CustomerApproval::query()
            ->where('service_id', $firstRevisedId)
            ->where('approval_code', 'APP-2')
            ->first();
        $this->assertNotNull($app1);
        $this->assertNotNull($app2);
        $this->assertSame(ApprovalStatus::REVISION_REQUESTED, $app1->status);
        $this->assertSame(ApprovalStatus::APPROVED, $app2->status);
        $this->assertIsArray($app2->proposal_snapshot_json);
        $this->assertArrayHasKey('totalServiceCost', $app2->proposal_snapshot_json);

        $this->assertGreaterThanOrEqual(
            1,
            CustomerApproval::query()->where('confirmation_source', ApprovalSource::CUSTOMER_TRACKING)->count(),
        );

        // Semua jenis pembayaran (DP, PAYMENT, FINAL_PAYMENT, REFUND) tersedia
        foreach (PaymentType::cases() as $paymentType) {
            $this->assertGreaterThanOrEqual(
                1,
                Payment::query()->where('payment_type', $paymentType)->count(),
                "Jenis pembayaran {$paymentType->value} seharusnya ada pada data demo.",
            );
        }

        // Ulasan pelanggan tersedia untuk rating 1-5 pada tiket DIAMBIL
        $ratings = ServiceReview::query()->pluck('rating')->unique()->sort()->values()->all();
        $this->assertSame([1, 2, 3, 4, 5], $ratings);

        // Foto GD tersimpan melalui PhotoStorage untuk intake, progres, dan serah terima
        foreach ([ActivityType::INTAKE, ActivityType::WORK_PROGRESS, ActivityType::HANDOVER] as $activityType) {
            $this->assertGreaterThanOrEqual(
                1,
                ServiceActivity::query()->where('activity_type', $activityType)->count(),
                "Aktivitas {$activityType->value} seharusnya ada.",
            );
        }

        $photos = ServiceActivityPhoto::query()->get();
        $this->assertGreaterThan(30, $photos->count());
        foreach ($photos as $photo) {
            $path = PhotoStorage::DIRECTORY.'/'.$photo->stored_name;
            Storage::disk(PhotoStorage::DISK)->assertExists($path);
            $this->assertSame('image/png', $photo->mime_type);
        }

        // Sebaran waktu: terdapat tiket bulan lalu dan bulan ini untuk perbandingan dashboard/laporan
        $startOfThisMonth = now()->startOfMonth();
        $this->assertGreaterThanOrEqual(
            1,
            Service::query()->where('received_at', '<', $startOfThisMonth)->count(),
            'Harus ada tiket dari bulan lalu.',
        );
        $this->assertGreaterThanOrEqual(
            1,
            Service::query()->where('received_at', '>=', $startOfThisMonth)->count(),
            'Harus ada tiket pada bulan ini.',
        );

        // Setiap tiket memiliki riwayat status lewat service domain
        $this->assertGreaterThanOrEqual(30, ServiceStatusHistory::query()->count());
    }

    public function test_demo_seeder_is_additive_and_idempotent(): void
    {
        Storage::fake(PhotoStorage::DISK);
        $this->seed(UserSeeder::class);

        $existingCustomer = Customer::factory()->create([
            'name' => 'Pelanggan Eksisting',
            'phone' => '081299998888',
            'normalized_phone' => '6281299998888',
        ]);

        $this->artisan('db:seed', ['--class' => DemoSeeder::class])
            ->assertSuccessful();

        $this->assertDatabaseHas('customers', ['id' => $existingCustomer->id]);

        $serviceCount = Service::query()->count();
        $customerCount = Customer::query()->count();
        $approvalCount = CustomerApproval::query()->count();
        $paymentCount = Payment::query()->count();
        $photoCount = ServiceActivityPhoto::query()->count();
        $reviewCount = ServiceReview::query()->count();

        // Jalankan kedua kalinya: keluar dengan pesan dan tidak menggandakan data
        $this->artisan('db:seed', ['--class' => DemoSeeder::class])
            ->expectsOutputToContain('Data demo sudah ada.')
            ->assertSuccessful();

        $this->assertSame($serviceCount, Service::query()->count());
        $this->assertSame($customerCount, Customer::query()->count());
        $this->assertSame($approvalCount, CustomerApproval::query()->count());
        $this->assertSame($paymentCount, Payment::query()->count());
        $this->assertSame($photoCount, ServiceActivityPhoto::query()->count());
        $this->assertSame($reviewCount, ServiceReview::query()->count());
    }

    public function test_demo_seeder_refuses_to_run_in_production_without_flag(): void
    {
        Storage::fake(PhotoStorage::DISK);
        $this->app->detectEnvironment(fn () => 'production');
        putenv('SEED_DEMO');
        unset($_ENV['SEED_DEMO'], $_SERVER['SEED_DEMO']);

        $this->expectException(RuntimeException::class);

        $this->artisan('db:seed', [
            '--class' => DemoSeeder::class,
            '--force' => true,
        ]);
    }

    public function test_demo_seeder_runs_in_production_when_seed_demo_flag_is_true(): void
    {
        Storage::fake(PhotoStorage::DISK);
        $this->seed(UserSeeder::class);

        $this->app->detectEnvironment(fn () => 'production');
        putenv('SEED_DEMO=true');
        $_ENV['SEED_DEMO'] = 'true';
        $_SERVER['SEED_DEMO'] = 'true';

        try {
            $this->artisan('db:seed', [
                '--class' => DemoSeeder::class,
                '--force' => true,
            ])->assertSuccessful();

            $this->assertSame(30, Service::query()->count());
        } finally {
            putenv('SEED_DEMO');
            unset($_ENV['SEED_DEMO'], $_SERVER['SEED_DEMO']);
        }
    }
}
