<?php

namespace App\Enums;

enum ItemType: string
{
    case COMPONENT = 'COMPONENT';
    case SERVICE = 'SERVICE';

    public function label(): string
    {
        return match ($this) {
            self::COMPONENT => 'Komponen',
            self::SERVICE => 'Jasa',
        };
    }
}
