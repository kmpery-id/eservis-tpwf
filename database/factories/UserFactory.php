<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake('id_ID')->name(),
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => Role::ADMIN_SERVICE,
            'is_active' => true,
            'session_version' => 0,
            'last_login_at' => null,
            'session_expires_at' => null,
            'session_last_seen_at' => null,
            'remember_token' => Str::random(10),
        ];
    }

    public function kepalaToko(): static
    {
        return $this->state(fn () => [
            'role' => Role::KEPALA_TOKO,
        ]);
    }

    public function adminService(): static
    {
        return $this->state(fn () => [
            'role' => Role::ADMIN_SERVICE,
        ]);
    }

    public function technician(): static
    {
        return $this->state(fn () => [
            'role' => Role::TEKNISI,
        ]);
    }

    public function teknisi(): static
    {
        return $this->technician();
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'is_active' => false,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => [
            'email_verified_at' => null,
        ]);
    }
}
