<?php

namespace App\Enums;

enum ServiceStatus: string
{
    case MASUK = 'MASUK';
    case DICEK = 'DICEK';
    case MENUNGGU_REVIEW_ADMIN = 'MENUNGGU_REVIEW_ADMIN';
    case MENUNGGU_PERSETUJUAN = 'MENUNGGU_PERSETUJUAN';
    case PROSES = 'PROSES';
    case MENUNGGU_SPAREPART = 'MENUNGGU_SPAREPART';
    case SELESAI = 'SELESAI';
    case MENUNGGU_DIAMBIL = 'MENUNGGU_DIAMBIL';
    case DIAMBIL = 'DIAMBIL';
    case DITOLAK_PELANGGAN = 'DITOLAK_PELANGGAN';
    case DIBATALKAN = 'DIBATALKAN';
    case CLAIM_GARANSI = 'CLAIM_GARANSI';

    public function label(): string
    {
        return match ($this) {
            self::MASUK => 'Masuk',
            self::DICEK => 'Sedang Diperiksa',
            self::MENUNGGU_REVIEW_ADMIN => 'Menunggu Review Admin',
            self::MENUNGGU_PERSETUJUAN => 'Menunggu Persetujuan',
            self::PROSES => 'Dalam Proses',
            self::MENUNGGU_SPAREPART => 'Menunggu Komponen',
            self::SELESAI => 'Selesai',
            self::MENUNGGU_DIAMBIL => 'Menunggu Diambil',
            self::DIAMBIL => 'Diambil',
            self::DITOLAK_PELANGGAN => 'Ditolak Pelanggan',
            self::DIBATALKAN => 'Dibatalkan',
            self::CLAIM_GARANSI => 'Claim Garansi',
        };
    }
}
