<?php

namespace App\Enums;

enum AdminServiceRating: string
{
    case GOOD = 'GOOD';
    case FAIR = 'FAIR';
    case POOR = 'POOR';

    public function label(): string
    {
        return match ($this) {
            self::GOOD => 'Baik',
            self::FAIR => 'Cukup',
            self::POOR => 'Kurang',
        };
    }
}
