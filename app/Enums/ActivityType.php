<?php

namespace App\Enums;

enum ActivityType: string
{
    case INTAKE = 'INTAKE';
    case WORK_PROGRESS = 'WORK_PROGRESS';
    case HANDOVER = 'HANDOVER';

    public function label(): string
    {
        return match ($this) {
            self::INTAKE => 'Penerimaan',
            self::WORK_PROGRESS => 'Progres Pengerjaan',
            self::HANDOVER => 'Serah Terima',
        };
    }
}
