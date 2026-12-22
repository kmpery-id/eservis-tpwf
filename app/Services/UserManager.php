<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use App\Support\SessionManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserManager
{
    public const PER_PAGE = 20;

    public function __construct(private readonly SessionManager $sessions) {}

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return User::query()
            ->orderByDesc('is_active')
            ->orderBy('role')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function findForEdit(int $userId): ?User
    {
        return User::query()->find($userId);
    }

    /**
     * @param  array{name: string, username: string, role: Role|string, password: string, is_active?: bool|int|string}  $data
     */
    public function create(array $data): User
    {
        $name = trim((string) $data['name']);
        $username = trim((string) $data['username']);
        $role = $data['role'] instanceof Role ? $data['role'] : Role::from((string) $data['role']);
        $password = trim((string) $data['password']);
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;

        return DB::transaction(function () use ($name, $username, $role, $password, $isActive): User {
            if (User::query()->where('username', $username)->exists()) {
                throw ValidationException::withMessages([
                    'username' => 'Username sudah digunakan.',
                ]);
            }

            return User::query()->create([
                'name' => $name,
                'username' => $username,
                'email' => null,
                'password' => Hash::make($password),
                'role' => $role,
                'is_active' => $isActive,
            ]);
        });
    }

    /**
     * @param  array{name: string, username: string, role: Role|string, is_active: bool|int|string, password?: ?string}  $data
     */
    public function update(User $target, array $data, User $actor): User
    {
        $name = trim((string) $data['name']);
        $username = trim((string) $data['username']);
        $role = $data['role'] instanceof Role ? $data['role'] : Role::from((string) $data['role']);
        $isActive = (bool) $data['is_active'];
        $password = isset($data['password']) && is_string($data['password']) ? trim($data['password']) : '';

        return DB::transaction(function () use ($target, $actor, $name, $username, $role, $isActive, $password): User {
            /** @var User $lockedTarget */
            $lockedTarget = User::query()->lockForUpdate()->findOrFail($target->id);

            $this->ensureKepalaTokoRemains($lockedTarget, $actor, $isActive, $role);

            $duplicate = User::query()
                ->where('username', $username)
                ->whereKeyNot($lockedTarget->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'username' => 'Username sudah digunakan.',
                ]);
            }

            $attributes = [
                'name' => $name,
                'username' => $username,
                'role' => $role,
                'is_active' => $isActive,
            ];

            if ($password !== '') {
                $attributes['password'] = Hash::make($password);
            }

            $lockedTarget->forceFill($attributes)->save();

            if ($password !== '' && $lockedTarget->id !== $actor->id) {
                $this->sessions->revokeUserSessions($lockedTarget);
            }

            return $lockedTarget->refresh();
        });
    }

    public function deactivate(User $target, User $actor): User
    {
        return DB::transaction(function () use ($target, $actor): User {
            /** @var User $lockedTarget */
            $lockedTarget = User::query()->lockForUpdate()->findOrFail($target->id);

            $this->ensureKepalaTokoRemains($lockedTarget, $actor, false);

            $lockedTarget->forceFill([
                'is_active' => false,
            ])->save();

            return $lockedTarget->refresh();
        });
    }

    /**
     * Jaga agar selalu ada minimal satu Kepala Toko aktif, dan akun sendiri tidak dinonaktifkan/diubah perannya.
     */
    public function ensureKepalaTokoRemains(User $target, User $actor, bool $nextActive, ?Role $nextRole = null): void
    {
        if ($target->id === $actor->id && ! $nextActive) {
            throw ValidationException::withMessages([
                'is_active' => 'Tidak dapat menonaktifkan akun yang sedang digunakan.',
            ]);
        }

        if ($target->id === $actor->id && $nextRole !== null && $nextRole !== $target->role) {
            throw ValidationException::withMessages([
                'role' => 'Tidak dapat mengubah role akun yang sedang digunakan.',
            ]);
        }

        $losesKepalaToko = $target->role === Role::KEPALA_TOKO
            && $target->is_active
            && (! $nextActive || ($nextRole !== null && $nextRole !== Role::KEPALA_TOKO));

        if ($losesKepalaToko) {
            $activeKepalaToko = User::query()
                ->where('role', Role::KEPALA_TOKO->value)
                ->where('is_active', true)
                ->lockForUpdate()
                ->count();

            if ($activeKepalaToko <= 1) {
                $field = ! $nextActive ? 'is_active' : 'role';

                throw ValidationException::withMessages([
                    $field => 'Harus ada minimal satu Kepala Toko aktif.',
                ]);
            }
        }
    }
}
