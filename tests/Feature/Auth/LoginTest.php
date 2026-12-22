<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\SessionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_login_page_shows_business_name_without_app_navigation_and_displays_ended_notices(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee(config('business.name'));
        $response->assertSee('Masuk');
        $response->assertDontSee('Tiket Servis');
        $response->assertDontSee('Profil Saya');

        $this->get('/login?ended=replaced')
            ->assertOk()
            ->assertSee('Anda otomatis keluar karena akun ini login di perangkat atau browser lain.');

        $this->get('/login?ended=inactive')
            ->assertOk()
            ->assertSee('Akun Anda dinonaktifkan. Hubungi Admin Service.');

        $this->get('/login?ended=none')
            ->assertOk()
            ->assertSee('Sesi Anda telah berakhir. Silakan login kembali.');
    }

    public function test_login_succeeds_via_json_and_updates_session_columns(): void
    {
        $this->travelTo(now()->startOfSecond());

        $user = User::factory()->adminService()->create([
            'username' => 'admin_json',
            'password' => Hash::make('rahasia123'),
            'session_version' => 0,
        ]);

        $response = $this->postJson('/login', [
            'username' => 'admin_json',
            'password' => 'rahasia123',
        ]);

        $response->assertOk()
            ->assertJson(['redirect' => route('dashboard')]);

        $user->refresh();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, $user->session_version);
        $this->assertSame(1, session(SessionManager::SESSION_VERSION_KEY));
        $this->assertNotNull($user->last_login_at);
        $this->assertNotNull($user->session_last_seen_at);
        $this->assertNotNull($user->session_expires_at);
        $this->assertEqualsWithDelta(
            now()->addHours(10)->getTimestamp(),
            $user->session_expires_at->getTimestamp(),
            5,
        );
    }

    public function test_login_succeeds_via_standard_form_submission(): void
    {
        $user = User::factory()->teknisi()->create([
            'username' => 'teknisi_form',
            'password' => Hash::make('rahasia123'),
            'session_version' => 2,
        ]);

        $response = $this->post('/login', [
            'username' => 'teknisi_form',
            'password' => 'rahasia123',
        ]);

        $response->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(3, $user->session_version);
        $this->assertNotNull($user->last_login_at);
        $this->assertNotNull($user->session_expires_at);
    }

    public function test_wrong_password_unknown_username_and_inactive_user_return_identical_401_message(): void
    {
        User::factory()->adminService()->create([
            'username' => 'aktif1',
            'password' => Hash::make('benar12345'),
            'is_active' => true,
        ]);

        User::factory()->adminService()->inactive()->create([
            'username' => 'nonaktif1',
            'password' => Hash::make('benar12345'),
        ]);

        $this->postJson('/login', [
            'username' => 'aktif1',
            'password' => 'salah12345',
        ])->assertStatus(401)
            ->assertExactJson(['error' => 'Username atau password salah.']);

        $this->postJson('/login', [
            'username' => 'tidak_ada',
            'password' => 'apa_saja',
        ])->assertStatus(401)
            ->assertExactJson(['error' => 'Username atau password salah.']);

        $this->postJson('/login', [
            'username' => 'nonaktif1',
            'password' => 'benar12345',
        ])->assertStatus(401)
            ->assertExactJson(['error' => 'Username atau password salah.']);

        $this->assertGuest();
    }

    public function test_rate_limiter_locks_after_five_failures_per_ip_and_username(): void
    {
        User::factory()->adminService()->create([
            'username' => 'ratelimit_user',
            'password' => Hash::make('benar12345'),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.10'])
                ->postJson('/login', [
                    'username' => 'RateLimit_User',
                    'password' => 'salah',
                ])
                ->assertStatus(401);
        }

        // Percobaan ke-6 ditolak 429 bahkan dengan kata sandi benar.
        $locked = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.10'])
            ->postJson('/login', [
                'username' => 'ratelimit_user',
                'password' => 'benar12345',
            ]);

        $locked->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJson([
                'error' => 'Terlalu banyak percobaan login gagal. Coba lagi dalam 15 menit.',
            ]);

        $this->assertGuest();
    }

    public function test_rate_limiter_resets_client_counter_after_successful_login(): void
    {
        User::factory()->adminService()->create([
            'username' => 'reset_user',
            'password' => Hash::make('benar12345'),
        ]);

        for ($i = 0; $i < 4; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.20'])
                ->postJson('/login', [
                    'username' => 'reset_user',
                    'password' => 'salah',
                ])
                ->assertStatus(401);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.20'])
            ->postJson('/login', [
                'username' => 'reset_user',
                'password' => 'benar12345',
            ])
            ->assertOk();

        $this->post('/logout');

        // Setelah sukses, hitungan gagal IP+username kembali dari 0 (gagal ke-1..4 masih 401, bukan 429).
        for ($i = 0; $i < 4; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.20'])
                ->postJson('/login', [
                    'username' => 'reset_user',
                    'password' => 'salah',
                ])
                ->assertStatus(401);
        }
    }

    public function test_rate_limiter_locks_username_after_twenty_failures_across_ips(): void
    {
        User::factory()->adminService()->create([
            'username' => 'distributed_target',
            'password' => Hash::make('benar12345'),
        ]);

        for ($i = 1; $i <= 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.1.0.{$i}"])
                ->postJson('/login', [
                    'username' => 'distributed_target',
                    'password' => 'salah',
                ])
                ->assertStatus(401);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.99'])
            ->postJson('/login', [
                'username' => 'distributed_target',
                'password' => 'benar12345',
            ])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJson([
                'error' => 'Terlalu banyak percobaan login gagal. Coba lagi dalam 15 menit.',
            ]);
    }

    public function test_takeover_requires_confirmation_and_invalidates_old_session_on_force(): void
    {
        $lastSeen = now()->subMinutes(3)->startOfSecond();

        $user = User::factory()->adminService()->create([
            'username' => 'takeover_user',
            'password' => Hash::make('benar12345'),
            'session_version' => 4,
            'session_expires_at' => now()->addHours(9),
            'session_last_seen_at' => $lastSeen,
        ]);

        // Klien lain mencoba login tanpa force -> 409 SESSION_ACTIVE_ELSEWHERE + lastSeenAt.
        $conflict = $this->postJson('/login', [
            'username' => 'takeover_user',
            'password' => 'benar12345',
        ]);

        $conflict->assertStatus(409)
            ->assertJson([
                'code' => 'SESSION_ACTIVE_ELSEWHERE',
                'error' => 'Akun ini sedang login di perangkat atau browser lain.',
                'lastSeenAt' => $lastSeen->toIso8601String(),
            ]);

        $this->assertGuest();

        // Klien baru mengonfirmasi ambil alih (force=true).
        $forced = $this->postJson('/login', [
            'username' => 'takeover_user',
            'password' => 'benar12345',
            'force' => true,
        ]);

        $forced->assertOk()
            ->assertJson(['redirect' => route('dashboard')]);

        $user->refresh();
        $this->assertSame(5, $user->session_version);

        // Request berikut dari sesi lama (sv = 4) diarahkan ke /login?ended=replaced.
        $oldDeviceResponse = $this->actingAs($user)
            ->withSession([SessionManager::SESSION_VERSION_KEY => 4])
            ->get('/dashboard');

        $oldDeviceResponse->assertRedirect('/login?ended=replaced');
        $this->assertGuest();
    }
}
