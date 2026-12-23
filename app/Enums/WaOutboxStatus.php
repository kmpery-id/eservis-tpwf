<?php

namespace App\Enums;

enum WaOutboxStatus: string
{
    case PENDING = 'PENDING';
    case SENDING = 'SENDING';
    case SENT = 'SENT';
    case FAILED = 'FAILED';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Antre',
            self::SENDING => 'Mengirim',
            self::SENT => 'Terkirim',
            self::FAILED => 'Gagal',
        };
    }
}
