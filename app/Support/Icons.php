<?php

namespace App\Support;

use InvalidArgumentException;

final class Icons
{
    /** @var array<string, array{regular: list<string>, filled: list<string>}>|null */
    private static ?array $icons = null;

    /**
     * @return array<string, array{regular: list<string>, filled: list<string>}>
     */
    public static function all(): array
    {
        if (self::$icons === null) {
            /** @var array<string, array{regular: list<string>, filled: list<string>}> $loaded */
            $loaded = require resource_path('icons.php');
            self::$icons = $loaded;
        }

        return self::$icons;
    }

    /**
     * @return array{regular: list<string>, filled: list<string>}
     */
    public static function get(string $name): array
    {
        $icons = self::all();

        if (! array_key_exists($name, $icons)) {
            throw new InvalidArgumentException("Ikon tidak dikenal: {$name}");
        }

        return $icons[$name];
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::all());
    }

    public static function slug(string $name): string
    {
        return strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $name));
    }
}
