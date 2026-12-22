<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class LoginLimiter
{
    public const MAX_PER_CLIENT = 5;

    public const MAX_PER_USERNAME = 20;

    public const WINDOW_SECONDS = 900;

    public const LOCK_SECONDS = 900;

    /**
     * Kembalikan sisa detik penguncian, atau 0 jika tidak sedang dikunci.
     */
    public function retryAfter(Request $request, string $username): int
    {
        $now = now()->getTimestamp();
        $keys = $this->keysFor($request, $username);

        $clientEntry = $this->current($keys['client'], $now);
        $userEntry = $this->current($keys['user'], $now);

        $lockedUntil = max(
            $clientEntry['locked_until'] ?? 0,
            $userEntry['locked_until'] ?? 0,
        );

        if ($lockedUntil <= $now) {
            return 0;
        }

        return max(1, $lockedUntil - $now);
    }

    public function lockedMessage(int $retryAfterSeconds): string
    {
        $minutes = max(1, (int) ceil($retryAfterSeconds / 60));

        return "Terlalu banyak percobaan login gagal. Coba lagi dalam {$minutes} menit.";
    }

    public function recordFailure(Request $request, string $username): void
    {
        $now = now()->getTimestamp();
        $keys = $this->keysFor($request, $username);

        $this->register($keys['client'], self::MAX_PER_CLIENT, $now);
        $this->register($keys['user'], self::MAX_PER_USERNAME, $now);
    }

    public function recordSuccess(Request $request, string $username): void
    {
        Cache::forget($this->keysFor($request, $username)['client']);
    }

    /**
     * @return array{client: string, user: string}
     */
    private function keysFor(Request $request, string $username): array
    {
        $normalized = mb_strtolower(trim($username));
        $ip = (string) ($request->ip() ?? 'unknown');

        return [
            'client' => "login_limiter:c:{$ip}|{$normalized}",
            'user' => "login_limiter:u:{$normalized}",
        ];
    }

    /**
     * @return array{failures: int, first_failure_at: int, locked_until: int}|null
     */
    private function current(string $key, int $now): ?array
    {
        /** @var array{failures: int, first_failure_at: int, locked_until: int}|null $entry */
        $entry = Cache::get($key);

        if (! is_array($entry)) {
            return null;
        }

        $lockedUntil = (int) ($entry['locked_until'] ?? 0);
        $firstFailureAt = (int) ($entry['first_failure_at'] ?? 0);

        if ($lockedUntil <= $now && ($now - $firstFailureAt) >= self::WINDOW_SECONDS) {
            Cache::forget($key);

            return null;
        }

        return [
            'failures' => (int) ($entry['failures'] ?? 0),
            'first_failure_at' => $firstFailureAt,
            'locked_until' => $lockedUntil,
        ];
    }

    private function register(string $key, int $maxAttempts, int $now): void
    {
        $entry = $this->current($key, $now) ?? [
            'failures' => 0,
            'first_failure_at' => $now,
            'locked_until' => 0,
        ];

        $entry['failures'] += 1;

        if ($entry['failures'] >= $maxAttempts) {
            $entry['locked_until'] = $now + self::LOCK_SECONDS;
        }

        Cache::put($key, $entry, now()->addSeconds(self::WINDOW_SECONDS + self::LOCK_SECONDS));
    }
}
