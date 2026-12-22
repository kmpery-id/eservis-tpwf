<?php

namespace App\Support;

final class BackUrl
{
    public const string DEFAULT_SERVICES_PATH = '/services';

    /**
     * Sanitasi parameter `back`: hanya izinkan path internal yang diawali `/services`.
     * Menolak URL eksternal, protocol-relative (`//`), backslash, control char, dan traversal (`..`).
     */
    public static function sanitize(?string $back, string $default = self::DEFAULT_SERVICES_PATH): string
    {
        if ($back === null) {
            return $default;
        }

        $trimmed = trim($back);
        if ($trimmed === '') {
            return $default;
        }

        // Tolak control character, backslash, atau protocol-relative URL.
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $trimmed) === 1 || str_starts_with($trimmed, '//')) {
            return $default;
        }

        $parts = parse_url($trimmed);
        if ($parts === false) {
            return $default;
        }

        if (
            isset($parts['scheme'])
            || isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
        ) {
            return $default;
        }

        $path = $parts['path'] ?? '';
        if ($path !== self::DEFAULT_SERVICES_PATH && ! str_starts_with($path, self::DEFAULT_SERVICES_PATH.'/')) {
            return $default;
        }

        // Tolak path traversal (mis. /services/../users atau segmen kosong ganda).
        $segments = explode('/', ltrim($path, '/'));
        foreach ($segments as $segment) {
            if ($segment === '..' || $segment === '.') {
                return $default;
            }
        }

        $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';

        return $path.$query;
    }
}
