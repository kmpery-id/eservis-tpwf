<?php

namespace App\Support;

use InvalidArgumentException;

final class PublicToken
{
    private const string ALPHABET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    public static function generate(int $length = 18): string
    {
        if ($length < 1) {
            throw new InvalidArgumentException('Panjang token harus minimal 1 karakter.');
        }

        $maxIndex = strlen(self::ALPHABET) - 1;
        $token = '';

        for ($i = 0; $i < $length; $i++) {
            $token .= self::ALPHABET[random_int(0, $maxIndex)];
        }

        return $token;
    }

    public static function generatePhotoToken(): string
    {
        return bin2hex(random_bytes(24));
    }
}
