<?php

namespace App\Enums;

enum ApprovalSource: string
{
    case ADMIN = 'ADMIN';
    case CUSTOMER_TRACKING = 'CUSTOMER_TRACKING';

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'Admin',
            self::CUSTOMER_TRACKING => 'Halaman Tracking',
        };
    }
}
