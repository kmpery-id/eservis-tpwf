<?php

namespace App\Enums;

enum Role: string
{
    case KEPALA_TOKO = 'KEPALA_TOKO';
    case ADMIN_SERVICE = 'ADMIN_SERVICE';
    case TEKNISI = 'TEKNISI';

    public function label(): string
    {
        return match ($this) {
            self::KEPALA_TOKO => 'Kepala Toko',
            self::ADMIN_SERVICE => 'Admin Service',
            self::TEKNISI => 'Teknisi',
        };
    }
}
