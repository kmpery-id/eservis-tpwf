<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Services\UserManager;
use App\Support\SessionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guest_is_redirected_to_login_from_user_management_routes(): void
    {
        $target = User::factory()->teknisi()->create();

        $this->get('/users')->assertRedirect('/login');
        $this->post('/users', [])->assertRedirect('/login');
        $this->put("/users/{$target->id}", [])->assertRedirect('/login');
        $this->delete("/users/{$target->id}")->assertRedirect('/login');
    }

    public function test_admin_service_and_teknisi_are_redirected_to_dashboard(): void
    {
        $target = User::factory()->teknisi()->create();

        foreach ([User::factory()->adminService()->create(), User::factory()->teknisi()->create()] as $actor) {
            $this->actingAsActiveUser($actor);

            $this->get('/users')->assertRedirect('/dashboard');
            $this->post('/users', [
                'name' => 'Pengguna Baru',
                'username' => 'pengguna_baru',
                'role' => Role::TEKNISI->value,
                'password' => 'rahasia123',
            ])->assertRedirect('/dashboard');

            $this->put("/users/{$target->id}", [
                'name' => 'Diubah Paksa',
                'username' => $target->username,
                'role' => Role::ADMIN_SERVICE->value,
                'is_active' => 1,
            ])->assertRedirect('/dashboard');

            $this->delete("/users/{$target->id}")->assertRedirect('/dashboard');
        }

        $this->assertDatabaseMissing('users', ['username' => 'pengguna_baru']);
        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_users_list_is_ordered_by_active_then_role_then_name(): void
    {
        $kepala = User::factory()->kepalaToko()->create([
            'name' => 'Kepala Satu',
            'username' => 'kepala_satu',
        ]);
        $adminB = User::factory()->adminService()->create([
            'name' => 'Budi Admin',
            'username' => 'budi_admin',
        ]);
        $adminA = User::factory()->adminService()->create([
            'name' => 'Ani Admin',
            'username' => 'ani_admin',
        ]);
        $teknisiA = User::factory()->teknisi()->create([
            'name' => 'Agus Teknisi',
            'username' => 'agus_teknisi',
        ]);
        $inactiveAdmin = User::factory()->adminService()->inactive()->create([
            'name' => 'AAA Nonaktif',
            'username' => 'aaa_nonaktif',
        ]);

        $this->actingAsActiveUser($kepala);

        $response = $this->get('/users');

        $response->assertOk();
        $response->assertSeeInOrder([
            $adminA->username,
            $adminB->username,
            $kepala->username,
            $teknisiA->username,
            $inactiveAdmin->username,
        ]);
    }

    public function test_users_list_paginates_twenty_per_page(): void
    {
        $kepala = User::factory()->kepalaToko()->create([
            'name' => 'Kepala Utama',
            'username' => 'kepala_utama',
        ]);

        User::factory()->teknisi()->count(25)->create();

        $this->actingAsActiveUser($kepala);

        $page1 = $this->get('/users');
        $page1->assertOk()
            ->assertSee('Menampilkan 1-20 dari 26 data')
            ->assertViewHas('users', fn ($paginator): bool => $paginator->count() === 20 && $paginator->total() === 26);

        $page2 = $this->get('/users?page=2');
        $page2->assertOk()
            ->assertSee('Menampilkan 21-26 dari 26 data')
            ->assertViewHas('users', fn ($paginator): bool => $paginator->count() === 6 && $paginator->total() === 26);
    }

    public function test_edit_query_parameter_populates_edit_form(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $target = User::factory()->adminService()->create([
            'name' => 'Siti Rahmawati',
            'username' => 'siti_rahma',
        ]);

        $this->actingAsActiveUser($kepala);

        $this->get("/users?edit={$target->id}")
            ->assertOk()
            ->assertSee('Edit Pengguna')
            ->assertSee('Simpan Perubahan')
            ->assertSee('Password baru optional')
            ->assertSee('Batal')
            ->assertSee('value="Siti Rahmawati"', false)
            ->assertSee('value="siti_rahma"', false)
            ->assertSee('action="'.route('users.update', $target).'"', false);

        // Parameter edit tidak valid tetap aman dan menampilkan form tambah.
        $this->get('/users?edit=999999')
            ->assertOk()
            ->assertSee('Tambah Pengguna')
            ->assertSee('Simpan Pengguna');
    }

    public function test_create_user_hashes_password_and_ignores_email(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $this->actingAsActiveUser($kepala);

        $response = $this->post('/users', [
            'name' => 'Dewi Teknisi',
            'username' => 'dewi_tek',
            'role' => Role::TEKNISI->value,
            'password' => 'rahasia123',
        ]);

        $response->assertRedirect('/users')
            ->assertSessionHas('status', 'Pengguna berhasil ditambahkan.');

        $created = User::query()->where('username', 'dewi_tek')->first();

        $this->assertNotNull($created);
        $this->assertSame('Dewi Teknisi', $created->name);
        $this->assertSame(Role::TEKNISI, $created->role);
        $this->assertTrue($created->is_active);
        $this->assertNull($created->email);
        $this->assertNotSame('rahasia123', $created->password);
        $this->assertTrue(Hash::check('rahasia123', $created->password));
    }

    public function test_create_user_validation_rejects_duplicate_and_invalid_inputs(): void
    {
        $kepala = User::factory()->kepalaToko()->create([
            'username' => 'kepala_existing',
        ]);
        $this->actingAsActiveUser($kepala);

        // Username duplikat
        $this->from('/users')->post('/users', [
            'name' => 'Nama Valid',
            'username' => 'kepala_existing',
            'role' => Role::TEKNISI->value,
            'password' => 'rahasia123',
        ])->assertRedirect('/users')
            ->assertSessionHasErrors(['username' => 'Username sudah digunakan.']);

        // Nama < 2 karakter
        $this->from('/users')->post('/users', [
            'name' => 'A',
            'username' => 'user_valid',
            'role' => Role::TEKNISI->value,
            'password' => 'rahasia123',
        ])->assertSessionHasErrors(['name' => 'Nama minimal 2 karakter.']);

        // Username < 3 karakter
        $this->from('/users')->post('/users', [
            'name' => 'Nama Valid',
            'username' => 'ab',
            'role' => Role::TEKNISI->value,
            'password' => 'rahasia123',
        ])->assertSessionHasErrors(['username' => 'Username minimal 3 karakter.']);

        // Password < 8 karakter
        $this->from('/users')->post('/users', [
            'name' => 'Nama Valid',
            'username' => 'user_valid',
            'role' => Role::TEKNISI->value,
            'password' => '1234567',
        ])->assertSessionHasErrors(['password' => 'Password minimal 8 karakter.']);

        // Role tidak valid
        $this->from('/users')->post('/users', [
            'name' => 'Nama Valid',
            'username' => 'user_valid',
            'role' => 'SUPERADMIN',
            'password' => 'rahasia123',
        ])->assertSessionHasErrors(['role' => 'Role tidak valid.']);
    }

    public function test_update_user_without_password_keeps_hash_and_checks_username_uniqueness(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $other = User::factory()->adminService()->create(['username' => 'admin_lain']);
        $target = User::factory()->teknisi()->create([
            'name' => 'Teknisi Lama',
            'username' => 'teknisi_lama',
            'password' => Hash::make('passwordlama'),
        ]);
        $originalHash = $target->password;

        $this->actingAsActiveUser($kepala);

        // Username milik orang lain ditolak
        $this->from("/users?edit={$target->id}")
            ->put("/users/{$target->id}", [
                'name' => 'Teknisi Baru',
                'username' => $other->username,
                'role' => Role::TEKNISI->value,
                'is_active' => 1,
                'password' => '',
            ])->assertSessionHasErrors(['username' => 'Username sudah digunakan.']);

        // Password diisi tetapi < 8 karakter ditolak
        $this->from("/users?edit={$target->id}")
            ->put("/users/{$target->id}", [
                'name' => 'Teknisi Baru',
                'username' => 'teknisi_lama',
                'role' => Role::TEKNISI->value,
                'is_active' => 1,
                'password' => 'pendek',
            ])->assertSessionHasErrors(['password' => 'Password minimal 8 karakter.']);

        // Simpan tanpa password + username sendiri diperbolehkan; hash tidak berubah
        $this->put("/users/{$target->id}", [
            'name' => 'Teknisi Diperbarui',
            'username' => 'teknisi_lama',
            'role' => Role::ADMIN_SERVICE->value,
            'is_active' => 1,
            'password' => '',
        ])->assertRedirect('/users')
            ->assertSessionHas('status', 'Perubahan pengguna berhasil disimpan.');

        $target->refresh();
        $this->assertSame('Teknisi Diperbarui', $target->name);
        $this->assertSame(Role::ADMIN_SERVICE, $target->role);
        $this->assertSame($originalHash, $target->password);
    }

    public function test_guards_prevent_self_deactivation_self_role_change_and_zero_kepala_toko(): void
    {
        $kepala = User::factory()->kepalaToko()->create([
            'name' => 'Kepala Tunggal',
            'username' => 'kepala_tunggal',
        ]);
        $otherActor = User::factory()->adminService()->create();

        $this->actingAsActiveUser($kepala);

        // Tidak boleh menonaktifkan diri sendiri (via PUT)
        $this->from("/users?edit={$kepala->id}")
            ->put("/users/{$kepala->id}", [
                'name' => $kepala->name,
                'username' => $kepala->username,
                'role' => Role::KEPALA_TOKO->value,
                'is_active' => 0,
            ])->assertSessionHasErrors([
                'is_active' => 'Tidak dapat menonaktifkan akun yang sedang digunakan.',
            ]);
        $this->assertTrue($kepala->fresh()->is_active);

        // Tidak boleh menonaktifkan diri sendiri (via DELETE)
        $this->from('/users')
            ->delete("/users/{$kepala->id}")
            ->assertSessionHasErrors([
                'is_active' => 'Tidak dapat menonaktifkan akun yang sedang digunakan.',
            ]);
        $this->assertTrue($kepala->fresh()->is_active);

        // Tidak boleh mengubah role diri sendiri
        $this->from("/users?edit={$kepala->id}")
            ->put("/users/{$kepala->id}", [
                'name' => $kepala->name,
                'username' => $kepala->username,
                'role' => Role::ADMIN_SERVICE->value,
                'is_active' => 1,
            ])->assertSessionHasErrors([
                'role' => 'Tidak dapat mengubah role akun yang sedang digunakan.',
            ]);
        $this->assertSame(Role::KEPALA_TOKO, $kepala->fresh()->role);

        // Penjaga minimal satu Kepala Toko aktif saat mencoba menonaktifkan Kepala Toko terakhir
        $manager = app(UserManager::class);
        try {
            $manager->deactivate($kepala, $otherActor);
            $this->fail('Seharusnya menolak penonaktifan Kepala Toko terakhir.');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Harus ada minimal satu Kepala Toko aktif.',
                $e->validator->errors()->first()
            );
        }

        // Penjaga minimal satu Kepala Toko aktif saat mencoba mengubah role Kepala Toko terakhir
        try {
            $manager->update($kepala, [
                'name' => $kepala->name,
                'username' => $kepala->username,
                'role' => Role::ADMIN_SERVICE->value,
                'is_active' => true,
            ], $otherActor);
            $this->fail('Seharusnya menolak perubahan role Kepala Toko terakhir.');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Harus ada minimal satu Kepala Toko aktif.',
                $e->validator->errors()->first()
            );
        }

        // Jika ada dua Kepala Toko aktif, salah satunya boleh diubah role atau dinonaktifkan
        $kepalaDua = User::factory()->kepalaToko()->create([
            'name' => 'Kepala Kedua',
            'username' => 'kepala_kedua',
        ]);

        $this->put("/users/{$kepalaDua->id}", [
            'name' => $kepalaDua->name,
            'username' => $kepalaDua->username,
            'role' => Role::ADMIN_SERVICE->value,
            'is_active' => 1,
        ])->assertRedirect('/users')
            ->assertSessionHasNoErrors();
        $this->assertSame(Role::ADMIN_SERVICE, $kepalaDua->fresh()->role);

        // Kembalikan menjadi Kepala Toko lalu nonaktifkan lewat DELETE
        $kepalaDua->forceFill(['role' => Role::KEPALA_TOKO])->save();

        $this->delete("/users/{$kepalaDua->id}")
            ->assertRedirect('/users')
            ->assertSessionHasNoErrors();
        $this->assertFalse($kepalaDua->fresh()->is_active);
    }

    public function test_resetting_other_user_password_revokes_their_session_but_self_reset_does_not(): void
    {
        $kepala = User::factory()->kepalaToko()->create([
            'username' => 'kepala_reset',
        ]);
        $target = User::factory()->teknisi()->create([
            'username' => 'teknisi_reset',
            'session_version' => 3,
            'session_expires_at' => now()->addHours(5),
            'session_last_seen_at' => now(),
        ]);

        $this->actingAsActiveUser($kepala);
        $kepalaVersionBefore = $kepala->fresh()->session_version;

        // Reset password user lain
        $this->put("/users/{$target->id}", [
            'name' => $target->name,
            'username' => $target->username,
            'role' => Role::TEKNISI->value,
            'is_active' => 1,
            'password' => 'passwordbaru123',
        ])->assertRedirect('/users');

        $target->refresh();
        $this->assertTrue(Hash::check('passwordbaru123', $target->password));
        $this->assertSame(4, $target->session_version);
        $this->assertNull($target->session_expires_at);
        $this->assertNull($target->session_last_seen_at);

        // Reset password diri sendiri lewat halaman ini TIDAK mencabut sesi sendiri
        $this->put("/users/{$kepala->id}", [
            'name' => $kepala->name,
            'username' => $kepala->username,
            'role' => Role::KEPALA_TOKO->value,
            'is_active' => 1,
            'password' => 'sandikepala123',
        ])->assertRedirect('/users');

        $kepala->refresh();
        $this->assertTrue(Hash::check('sandikepala123', $kepala->password));
        $this->assertSame($kepalaVersionBefore, $kepala->session_version);
        $this->assertNotNull($kepala->session_expires_at);
        $this->get('/users')->assertOk();

        // Request berikutnya dari sesi lama milik target -> ?ended=replaced
        $this->actingAs($target)
            ->withSession([SessionManager::SESSION_VERSION_KEY => 3])
            ->get('/dashboard')
            ->assertRedirect('/login?ended=replaced');
    }

    public function test_deactivate_user_keeps_row_blocks_login_and_ends_active_session(): void
    {
        $kepala = User::factory()->kepalaToko()->create();
        $target = User::factory()->adminService()->create([
            'username' => 'admin_nonaktif',
            'password' => Hash::make('rahasia123'),
            'session_version' => 2,
            'session_expires_at' => now()->addHours(5),
            'session_last_seen_at' => now(),
        ]);

        $this->actingAsActiveUser($kepala);

        $this->delete("/users/{$target->id}")
            ->assertRedirect('/users')
            ->assertSessionHas('status', 'Pengguna berhasil dinonaktifkan.');

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'username' => 'admin_nonaktif',
            'is_active' => 0,
        ]);

        // Sesi aktif user tersebut langsung berakhir dengan ?ended=inactive
        $this->actingAs($target->fresh())
            ->withSession([SessionManager::SESSION_VERSION_KEY => 2])
            ->get('/dashboard')
            ->assertRedirect('/login?ended=inactive');

        // User nonaktif tidak dapat login kembali
        $this->postJson('/login', [
            'username' => 'admin_nonaktif',
            'password' => 'rahasia123',
        ])->assertStatus(401)
            ->assertJson(['error' => 'Username atau password salah.']);
    }

    public function test_users_view_renders_aktif_nonaktif_badges_and_hides_delete_for_inactive_users(): void
    {
        $kepala = User::factory()->kepalaToko()->create([
            'name' => 'Kepala UI',
            'username' => 'kepala_ui',
        ]);
        $activeUser = User::factory()->teknisi()->create([
            'name' => 'Teknisi Aktif',
            'username' => 'teknisi_aktif',
        ]);
        $inactiveUser = User::factory()->teknisi()->inactive()->create([
            'name' => 'Teknisi Nonaktif',
            'username' => 'teknisi_nonaktif',
        ]);

        $this->actingAsActiveUser($kepala);

        $response = $this->get('/users');

        $response->assertOk()
            ->assertSee('Tambah Pengguna')
            ->assertSee('Password di-hash dan tidak pernah ditampilkan kembali.')
            ->assertSee('<span class="status-badge status-approved">Aktif</span>', false)
            ->assertSee('<span class="status-badge status-rejected">Nonaktif</span>', false)
            ->assertDontSee('Disetujui')
            ->assertDontSee('Ditolak')
            ->assertSee('action="'.route('users.destroy', $activeUser).'"', false)
            ->assertDontSee('action="'.route('users.destroy', $inactiveUser).'"', false);
    }
}
