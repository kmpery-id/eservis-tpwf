<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/services')->assertRedirect('/login');
        $this->get('/profile')->assertRedirect('/login');
        $this->get('/customers')->assertRedirect('/login');
        $this->get('/users')->assertRedirect('/login');
    }

    public function test_teknisi_is_redirected_from_office_and_kepala_routes(): void
    {
        $teknisi = User::factory()->teknisi()->create();
        $this->actingAsActiveUser($teknisi);

        $this->get('/dashboard')->assertOk();
        $this->get('/services')->assertOk();
        $this->get('/profile')->assertOk();

        $this->get('/customers')->assertRedirect('/dashboard');
        $this->get('/devices')->assertRedirect('/dashboard');
        $this->get('/services/new')->assertRedirect('/dashboard');
        $this->get('/users')->assertRedirect('/dashboard');
        $this->get('/reports')->assertRedirect('/dashboard');
        $this->get('/settings')->assertRedirect('/dashboard');
    }

    public function test_admin_service_can_access_office_routes_but_not_kepala_routes(): void
    {
        $admin = User::factory()->adminService()->create();
        $this->actingAsActiveUser($admin);

        $this->get('/dashboard')->assertOk();
        $this->get('/services')->assertOk();
        $this->get('/services/new')->assertOk();
        $this->get('/customers')->assertOk();
        $this->get('/devices')->assertOk();
        $this->get('/profile')->assertOk();

        $this->get('/users')->assertRedirect('/dashboard');
        $this->get('/reports')->assertRedirect('/dashboard');
        $this->get('/settings')->assertRedirect('/dashboard');
    }

    public function test_kepala_toko_can_access_all_routes_and_navigation_shows_settings(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $this->actingAsActiveUser($kepala);

        $dashboard = $this->get('/dashboard');
        $dashboard->assertOk()
            ->assertSee('Pengguna')
            ->assertSee('Laporan')
            ->assertSee('Pengaturan')
            ->assertSee('/settings');

        $this->get('/services')->assertOk();
        $this->get('/services/new')->assertOk();
        $this->get('/customers')->assertOk();
        $this->get('/devices')->assertOk();
        $this->get('/users')->assertOk();
        $this->get('/reports')->assertOk();
        $this->get('/settings')->assertOk();
        $this->get('/profile')->assertOk();
    }
}
