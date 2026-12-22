<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $allowInProduction = filter_var(env('SEED_DEMO_USERS', false), FILTER_VALIDATE_BOOLEAN);

        if (app()->environment('production') && ! $allowInProduction) {
            throw new RuntimeException('UserSeeder menolak berjalan di production tanpa SEED_DEMO_USERS=true.');
        }

        $demoUsers = [
            [
                'name' => 'Budi Santoso',
                'username' => 'kepala',
                'role' => Role::KEPALA_TOKO,
            ],
            [
                'name' => 'Siti Rahmawati',
                'username' => 'admin1',
                'role' => Role::ADMIN_SERVICE,
            ],
            [
                'name' => 'Rina Kusuma',
                'username' => 'admin2',
                'role' => Role::ADMIN_SERVICE,
            ],
            [
                'name' => 'Andi Wijaya',
                'username' => 'teknisi1',
                'role' => Role::TEKNISI,
            ],
            [
                'name' => 'Dedi Pratama',
                'username' => 'teknisi2',
                'role' => Role::TEKNISI,
            ],
        ];

        $passwordHash = Hash::make('password');

        foreach ($demoUsers as $account) {
            User::query()->updateOrCreate(
                ['username' => $account['username']],
                [
                    'name' => $account['name'],
                    'email' => null,
                    'password' => $passwordHash,
                    'role' => $account['role'],
                    'is_active' => true,
                ],
            );
        }
    }
}
