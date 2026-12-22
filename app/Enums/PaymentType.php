<?php

namespace App\Enums;

enum PaymentType: string
{
    case DP = 'DP';
    case PAYMENT = 'PAYMENT';
    case FINAL_PAYMENT = 'FINAL_PAYMENT';
    case REFUND = 'REFUND';

    public function label(): string
    {
        return match ($this) {
            self::DP => 'DP',
            self::PAYMENT => 'Pembayaran',
            self::FINAL_PAYMENT => 'Pelunasan',
            self::REFUND => 'Refund',
        };
    }
}
