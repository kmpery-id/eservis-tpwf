<?php

namespace App\Enums;

enum WaEventType: string
{
    case INTAKE = 'INTAKE';
    case READY_FOR_PICKUP = 'READY_FOR_PICKUP';
    case PICKUP = 'PICKUP';
    case TEST = 'TEST';
    case CONTACT = 'CONTACT';

    public function label(): string
    {
        return match ($this) {
            self::INTAKE => 'Terima tiket',
            self::READY_FOR_PICKUP => 'Siap diambil',
            self::PICKUP => 'Serah terima + ulasan',
            self::TEST => 'Pesan uji',
            self::CONTACT => 'Pesan konfirmasi (opsional)',
        };
    }

    public function isTicketEvent(): bool
    {
        return in_array($this, [
            self::INTAKE,
            self::READY_FOR_PICKUP,
            self::PICKUP,
        ], true);
    }

    /**
     * @return list<self>
     */
    public static function ticketEvents(): array
    {
        return [
            self::INTAKE,
            self::READY_FOR_PICKUP,
            self::PICKUP,
        ];
    }
}
