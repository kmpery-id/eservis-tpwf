<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\SessionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SessionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_expired_session_redirects_to_login_with_ended_none(): void
    {
        $user = User::factory()->adminService()->create([
            'session_version' => 2,
            'session_expires_at' => now()->subMinute(),
            'session_last_seen_at' => now()->subHours(11),
        ]);

        $response = $this->actingAs($user)
            ->withSession([SessionManager::SESSION_VERSION_KEY => 2])
            ->get('/dashboard');

        $response->assertRedirect('/login?ended=none');
        $this->assertGuest();
    }

    public function test_deactivated_user_mid_session_redirects_to_login_with_ended_inactive(): void
    {
        $user = User::factory()->adminService()->create([
            'is_active' => true,
        ]);

        $this->actingAsActiveUser($user);

        $user->forceFill(['is_active' => false])->save();

        $response = $this->get('/dashboard');

        $response->assertRedirect('/login?ended=inactive');
        $this->assertGuest();
    }

    public function test_last_seen_is_throttled_to_sixty_seconds(): void
    {
        $start = now()->startOfSecond();
        $this->travelTo($start);

        $user = User::factory()->adminService()->create();
        $this->actingAsActiveUser($user);

        // 30 detik kemudian -> belum diperbarui.
        $this->travel(30)->seconds();
        $this->get('/dashboard')->assertOk();
        $this->assertSame($start->getTimestamp(), $user->fresh()->session_last_seen_at->getTimestamp());

        // 35 detik kemudian (total 65 detik) -> diperbarui.
        $this->travel(35)->seconds();
        $expectedUpdatedAt = now()->getTimestamp();
        $this->get('/dashboard')->assertOk();
        $this->assertSame($expectedUpdatedAt, $user->fresh()->session_last_seen_at->getTimestamp());
    }

    public function test_session_status_reports_active_and_end_reasons(): void
    {
        // Tamu
        $this->getJson('/session/status')
            ->assertOk()
            ->assertExactJson(['active' => false, 'reason' => 'none']);

        // User aktif
        $user = User::factory()->adminService()->create();
        $this->actingAsActiveUser($user);

        $this->getJson('/session/status')
            ->assertOk()
            ->assertExactJson(['active' => true, 'reason' => null]);

        // Digantikan perangkat lain
        $user->forceFill(['session_version' => $user->session_version + 1])->save();

        $this->getJson('/session/status')
            ->assertOk()
            ->assertExactJson(['active' => false, 'reason' => 'replaced']);
        $this->assertGuest();

        // Dinonaktifkan
        $this->actingAsActiveUser($user);
        $user->forceFill(['is_active' => false])->save();

        $this->getJson('/session/status')
            ->assertOk()
            ->assertExactJson(['active' => false, 'reason' => 'inactive']);
        $this->assertGuest();
    }

    public function test_logout_revokes_session_and_increments_session_version(): void
    {
        $user = User::factory()->adminService()->create([
            'username' => 'logout_user',
            'password' => Hash::make('rahasia123'),
            'session_version' => 0,
        ]);

        $this->postJson('/login', [
            'username' => 'logout_user',
            'password' => 'rahasia123',
        ])->assertOk();

        $this->assertSame(1, $user->fresh()->session_version);

        $response = $this->post('/logout');

        $response->assertRedirect('/login');
        $this->assertGuest();

        $user->refresh();
        $this->assertSame(2, $user->session_version);
        $this->assertNull($user->session_expires_at);
        $this->assertNull($user->session_last_seen_at);

        // Login berikutnya tidak memicu konfirmasi ambil alih.
        $this->postJson('/login', [
            'username' => 'logout_user',
            'password' => 'rahasia123',
        ])->assertOk();
    }
}
