<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SessionManager
{
    public const SESSION_TTL_HOURS = 10;

    public const LAST_SEEN_INTERVAL_SECONDS = 60;

    public const SESSION_VERSION_KEY = 'sv';

    public const REASON_NONE = 'none';

    public const REASON_REPLACED = 'replaced';

    public const REASON_INACTIVE = 'inactive';

    /**
     * Evaluasi apakah sesi request saat ini masih sah terhadap database.
     *
     * @return array{active: bool, user: ?User, reason: ?string}
     */
    public function evaluate(Request $request, bool $touchLastSeen = true): array
    {
        $userId = Auth::id();
        if ($userId === null) {
            return ['active' => false, 'user' => null, 'reason' => self::REASON_NONE];
        }

        $user = User::query()->find($userId);
        if ($user === null) {
            return ['active' => false, 'user' => null, 'reason' => self::REASON_NONE];
        }

        if (! $user->is_active) {
            return ['active' => false, 'user' => null, 'reason' => self::REASON_INACTIVE];
        }

        $sessionVersion = $request->session()->get(self::SESSION_VERSION_KEY);
        if ($sessionVersion === null) {
            return ['active' => false, 'user' => null, 'reason' => self::REASON_NONE];
        }

        if ((int) $sessionVersion !== $user->session_version) {
            return ['active' => false, 'user' => null, 'reason' => self::REASON_REPLACED];
        }

        if ($user->session_expires_at === null || ! $user->session_expires_at->isFuture()) {
            return ['active' => false, 'user' => null, 'reason' => self::REASON_NONE];
        }

        if ($touchLastSeen) {
            $now = now();
            if ($user->session_last_seen_at === null || $user->session_last_seen_at->lte($now->copy()->subSeconds(self::LAST_SEEN_INTERVAL_SECONDS))) {
                User::query()
                    ->whereKey($user->id)
                    ->where('session_version', $user->session_version)
                    ->update(['session_last_seen_at' => $now]);

                $user->session_last_seen_at = $now;
            }
        }

        Auth::setUser($user);

        return ['active' => true, 'user' => $user, 'reason' => null];
    }

    /**
     * Cek apakah akun sedang memiliki sesi aktif di perangkat/browser lain.
     *
     * @return array{lastSeenAt: string}|null
     */
    public function findActiveSessionElsewhere(Request $request, User $user): ?array
    {
        if ($user->session_expires_at === null || ! $user->session_expires_at->isFuture()) {
            return null;
        }

        $ownState = $this->evaluate($request, touchLastSeen: false);
        if ($ownState['user'] !== null && $ownState['user']->id === $user->id) {
            return null;
        }

        $lastSeenAt = $user->session_last_seen_at
            ?? $user->session_expires_at->copy()->subHours(self::SESSION_TTL_HOURS);

        return [
            'lastSeenAt' => $lastSeenAt->toIso8601String(),
        ];
    }

    /**
     * Mulai sesi eksklusif baru untuk user ini dan akhiri sesi di perangkat lain.
     */
    public function startExclusiveSession(Request $request, User $user): void
    {
        $now = now();
        $expiresAt = $now->copy()->addHours(self::SESSION_TTL_HOURS);

        DB::transaction(function () use ($user, $now, $expiresAt): void {
            User::query()->whereKey($user->id)->update([
                'session_version' => DB::raw('session_version + 1'),
                'session_expires_at' => $expiresAt,
                'session_last_seen_at' => $now,
                'last_login_at' => $now,
            ]);
        });

        $user->refresh();

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_VERSION_KEY, $user->session_version);
    }

    /**
     * Akhiri semua sesi aktif user di server (logout / reset password).
     */
    public function revokeUserSessions(User $user): void
    {
        User::query()->whereKey($user->id)->update([
            'session_version' => DB::raw('session_version + 1'),
            'session_expires_at' => null,
            'session_last_seen_at' => null,
        ]);

        $user->refresh();
    }

    public function clearBrowserSession(Request $request): void
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public static function messageForEndedParam(?string $ended): ?string
    {
        if ($ended === null || trim($ended) === '') {
            return null;
        }

        return match ($ended) {
            self::REASON_REPLACED => 'Anda otomatis keluar karena akun ini login di perangkat atau browser lain.',
            self::REASON_INACTIVE => 'Akun Anda dinonaktifkan. Hubungi Admin Service.',
            default => 'Sesi Anda telah berakhir. Silakan login kembali.',
        };
    }
}
