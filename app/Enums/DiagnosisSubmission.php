<?php

namespace App\Enums;

enum DiagnosisSubmission: string
{
    case DRAFT = 'DRAFT';
    case SUBMITTED = 'SUBMITTED';
    case REVIEWED = 'REVIEWED';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Belum Diajukan',
            self::SUBMITTED => 'Menunggu Admin',
            self::REVIEWED => 'Diterima Admin',
        };
    }
}
