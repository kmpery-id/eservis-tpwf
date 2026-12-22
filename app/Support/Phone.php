<?php

namespace App\Support;

final class Phone
{
    public static function normalize(string $input): string
    {
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '62')) {
            return $digits;
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        return $digits;
    }

    public static function isValidIndonesian(string $input): bool
    {
        $normalized = self::normalize($input);
        $length = strlen($normalized);

        return $length >= 10 && $length <= 15 && str_starts_with($normalized, '62');
    }
}
