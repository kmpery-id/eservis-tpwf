<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;

final class ActorLabel
{
    /**
     * Label pelaku mengikuti `actorNameSql`/`actorRoleSql` pada aplikasi asli:
     * bila Kepala Toko melanjutkan tiket milik Admin Service lain, tampil sebagai
     * "<Admin pemilik> (dilanjutkan Kepala Toko: <nama>)" dengan peran milik pemilik.
     *
     * @return array{name: string, role: ?Role}
     */
    public static function format(?User $actor, ?User $owner): array
    {
        if ($actor === null) {
            return [
                'name' => '',
                'role' => null,
            ];
        }

        if (
            $actor->role === Role::KEPALA_TOKO
            && $owner !== null
            && $owner->id !== $actor->id
            && $owner->role === Role::ADMIN_SERVICE
        ) {
            return [
                'name' => "{$owner->name} (dilanjutkan Kepala Toko: {$actor->name})",
                'role' => $owner->role,
            ];
        }

        return [
            'name' => $actor->name,
            'role' => $actor->role,
        ];
    }

    public static function name(?User $actor, ?User $owner): string
    {
        return self::format($actor, $owner)['name'];
    }

    public static function role(?User $actor, ?User $owner): ?Role
    {
        return self::format($actor, $owner)['role'];
    }

    public static function roleLabel(Role|string|null $role): string
    {
        $value = $role instanceof Role ? $role->value : $role;

        return match ($value) {
            Role::KEPALA_TOKO->value => 'Kepala Toko',
            Role::ADMIN_SERVICE->value => 'Admin Service',
            Role::TEKNISI->value => 'Teknisi',
            'SUPER_ADMIN' => 'Super Admin',
            null, '' => 'Sistem',
            default => StatusLabel::text($value),
        };
    }

    public static function shortRoleLabel(Role|string|null $role): string
    {
        $value = $role instanceof Role ? $role->value : $role;

        return match ($value) {
            Role::KEPALA_TOKO->value => 'Kepala Toko',
            Role::ADMIN_SERVICE->value => 'Admin',
            Role::TEKNISI->value => 'Teknisi',
            default => self::roleLabel($role),
        };
    }

    public static function timelineActor(?User $actor, ?User $owner): string
    {
        $resolved = self::format($actor, $owner);
        $parts = array_filter([
            self::shortRoleLabel($resolved['role']),
            $resolved['name'],
        ], static fn (string $part): bool => $part !== '');

        return implode(' · ', $parts);
    }
}
