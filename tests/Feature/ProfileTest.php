<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SessionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_profile_page_displays_user_information(): void
    {
        $user = User::factory()->adminService()->create([
            'name' => 'Siti Rahmawati',
            'username' => 'admin1',
        ]);

        $response = $this->actingAsActiveUser($user)->get('/profile');

        $response->assertOk()
            ->assertSee('Informasi User')
            ->assertSee('Ubah Kata Sandi')
            ->assertSee('Siti Rahmawati')
            ->assertSee('admin1')
            ->assertSee('Admin Service');
    }

    public function test_change_password_rejects_wrong_current_password(): void
    {
        $user = User::factory()->adminService()->create([
            'password' => Hash::make('sandi_lama_123'),
        ]);

        $response = $this->actingAsActiveUser($user)
            ->from('/profile')
            ->post('/profile/password', [
                'current_password' => 'salah_banget',
                'new_password' => 'sandi_baru_123',
                'new_password_confirmation' => 'sandi_baru_123',
            ]);

        $response->assertRedirect('/profile')
            ->assertSessionHasErrors([
                'current_password' => 'Kata sandi saat ini tidak sesuai.',
            ]);

        $this->assertTrue(Hash::check('sandi_lama_123', $user->fresh()->password));
    }

    public function test_change_password_rejects_short_password_and_mismatched_confirmation(): void
    {
        $user = User::factory()->adminService()->create([
            'password' => Hash::make('sandi_lama_123'),
        ]);

        $this->actingAsActiveUser($user)
            ->from('/profile')
            ->post('/profile/password', [
                'current_password' => 'sandi_lama_123',
                'new_password' => 'pendek',
                'new_password_confirmation' => 'pendek',
            ])
            ->assertRedirect('/profile')
            ->assertSessionHasErrors([
                'new_password' => 'Kata sandi baru minimal 8 karakter.',
            ]);

        $this->from('/profile')
            ->post('/profile/password', [
                'current_password' => 'sandi_lama_123',
                'new_password' => 'sandi_baru_123',
                'new_password_confirmation' => 'sandi_beda_123',
            ])
            ->assertRedirect('/profile')
            ->assertSessionHasErrors([
                'new_password' => 'Konfirmasi kata sandi baru tidak cocok.',
            ]);
    }

    public function test_change_password_succeeds_keeps_current_device_logged_in_and_ends_other_sessions(): void
    {
        $user = User::factory()->adminService()->create([
            'password' => Hash::make('sandi_lama_123'),
            'session_version' => 1,
        ]);

        $this->actingAsActiveUser($user);
        $oldVersion = $user->session_version;

        $response = $this->post('/profile/password', [
            'current_password' => 'sandi_lama_123',
            'new_password' => 'sandi_baru_123',
            'new_password_confirmation' => 'sandi_baru_123',
        ]);

        $response->assertRedirect('/profile')
            ->assertSessionHas('status', 'Kata sandi berhasil diperbarui. Perangkat lain otomatis keluar.');

        $user->refresh();
        $this->assertTrue(Hash::check('sandi_baru_123', $user->password));
        $this->assertSame($oldVersion + 1, $user->session_version);

        // Perangkat saat ini tetap login dan bisa membuka /profile.
        $this->get('/profile')
            ->assertOk()
            ->assertSee('Kata sandi berhasil diperbarui. Perangkat lain otomatis keluar.');

        // Perangkat lain dengan session_version lama dikeluarkan.
        $this->actingAs($user)
            ->withSession([SessionManager::SESSION_VERSION_KEY => $oldVersion])
            ->get('/dashboard')
            ->assertRedirect('/login?ended=replaced');
    }
}
