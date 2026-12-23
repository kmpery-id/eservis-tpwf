<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class UiShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_shell_for_kepala_toko_shows_full_navigation_including_settings(): void
    {
        $this->withoutVite();
        $kepala = User::factory()->kepalaToko()->create();
        $this->actingAsActiveUser($kepala);

        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Dashboard');
        $response->assertSee('Tiket Servis');
        $response->assertSee('Manajemen');
        $response->assertSee('Pengguna');
        $response->assertSee('Laporan');
        $response->assertSee('Pengaturan');
        $response->assertSee('Kepala Toko');
        $response->assertSee('TPWF - Sistem Informasi E-Service');
        $response->assertSee('Profil Saya');
        $response->assertSee('Keluar');
    }

    public function test_shell_for_admin_service_hides_management_navigation(): void
    {
        $this->withoutVite();
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Dashboard');
        $response->assertSee('Tiket Servis');
        $response->assertSee('Admin Service');
        $response->assertDontSee('Manajemen');
        $response->assertDontSee('Pengguna');
        $response->assertDontSee('Laporan');
        $response->assertDontSee('Pengaturan');
    }

    public function test_shell_for_teknisi_hides_management_navigation(): void
    {
        $this->withoutVite();
        $teknisi = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($teknisi);

        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Dashboard');
        $response->assertSee('Tiket Servis');
        $response->assertSee('Teknisi');
        $response->assertDontSee('Manajemen');
        $response->assertDontSee('Pengguna');
        $response->assertDontSee('Laporan');
        $response->assertDontSee('Pengaturan');
    }

    public function test_dev_ui_route_is_removed(): void
    {
        $this->withoutVite();

        $this->get('/dev/ui')->assertNotFound();
    }

    public function test_guest_layout_renders_with_indonesian_locale_and_login_wrapper(): void
    {
        $this->withoutVite();

        $html = Blade::render(<<<'BLADE'
            @extends('layouts.guest')
            @section('title', 'Masuk')
            @section('content')
                <div class="login-card">Konten tamu</div>
            @endsection
        BLADE);

        $this->assertStringContainsString('<html lang="id">', $html);
        $this->assertStringContainsString('class="login-page"', $html);
        $this->assertStringContainsString('Konten tamu', $html);
        $this->assertStringContainsString('meta name="csrf-token"', $html);
    }
}
