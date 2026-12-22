<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_seeder_creates_five_demo_users_with_expected_roles(): void
    {
        $this->seed(UserSeeder::class);

        $this->assertDatabaseCount('users', 5);

        $expected = [
            'kepala' => Role::KEPALA_TOKO,
            'admin1' => Role::ADMIN_SERVICE,
            'admin2' => Role::ADMIN_SERVICE,
            'teknisi1' => Role::TEKNISI,
            'teknisi2' => Role::TEKNISI,
        ];

        foreach ($expected as $username => $role) {
            $user = User::query()->where('username', $username)->first();
            $this->assertNotNull($user, "User {$username} tidak ditemukan.");
            $this->assertSame($role, $user->role);
            $this->assertTrue($user->is_active);
            $this->assertTrue(Hash::check('password', $user->password));
        }
    }

    public function test_user_seeder_refuses_to_run_in_production_without_flag(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        putenv('SEED_DEMO_USERS');
        unset($_ENV['SEED_DEMO_USERS'], $_SERVER['SEED_DEMO_USERS']);

        $this->expectException(RuntimeException::class);

        $this->artisan('db:seed', [
            '--class' => UserSeeder::class,
            '--force' => true,
        ]);
    }

    public function test_user_seeder_runs_in_production_when_seed_demo_users_flag_is_true(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        putenv('SEED_DEMO_USERS=true');
        $_ENV['SEED_DEMO_USERS'] = 'true';
        $_SERVER['SEED_DEMO_USERS'] = 'true';

        try {
            $this->artisan('db:seed', [
                '--class' => UserSeeder::class,
                '--force' => true,
            ])->assertSuccessful();

            $this->assertDatabaseCount('users', 5);
        } finally {
            putenv('SEED_DEMO_USERS');
            unset($_ENV['SEED_DEMO_USERS'], $_SERVER['SEED_DEMO_USERS']);
        }
    }

    public function test_user_factory_states_cover_all_roles_and_inactive(): void
    {
        $kepala = User::factory()->kepalaToko()->make();
        $admin = User::factory()->adminService()->make();
        $teknisi = User::factory()->teknisi()->make();
        $inactive = User::factory()->inactive()->make();

        $this->assertSame(Role::KEPALA_TOKO, $kepala->role);
        $this->assertSame(Role::ADMIN_SERVICE, $admin->role);
        $this->assertSame(Role::TEKNISI, $teknisi->role);
        $this->assertFalse($inactive->is_active);
    }
}
