<?php

namespace App\Enums;

enum ReviewResolution: string
{
    case RESOLVED = 'RESOLVED';
    case PARTIAL = 'PARTIAL';
    case UNRESOLVED = 'UNRESOLVED';

    public function label(): string
    {
        return match ($this) {
            self::RESOLVED => 'Terselesaikan',
            self::PARTIAL => 'Sebagian',
            self::UNRESOLVED => 'Belum Selesai',
        };
    }
}
