<?php

namespace App\Support;

use BackedEnum;

final class StatusLabel
{
    /** @var array<string, string> */
    public const array LABELS = [
        'MASUK' => 'Masuk',
        'DICEK' => 'Sedang Diperiksa',
        'MENUNGGU_REVIEW_ADMIN' => 'Menunggu Review Admin',
        'MENUNGGU_PERSETUJUAN' => 'Menunggu Persetujuan',
        'PROSES' => 'Dalam Proses',
        'MENUNGGU_SPAREPART' => 'Menunggu Komponen',
        'SELESAI' => 'Selesai',
        'MENUNGGU_DIAMBIL' => 'Menunggu Diambil',
        'DIAMBIL' => 'Diambil',
        'DITOLAK_PELANGGAN' => 'Ditolak Pelanggan',
        'DIBATALKAN' => 'Dibatalkan',
        'CLAIM_GARANSI' => 'Claim Garansi',
        'DRAFT' => 'Belum Diajukan',
        'SUBMITTED' => 'Menunggu Admin',
        'REVIEWED' => 'Diterima Admin',
        'APPROVED' => 'Disetujui',
        'REJECTED' => 'Ditolak',
        'REVISION_REQUESTED' => 'Perlu Revisi',
        'PENDING' => 'Menunggu',
        'BELUM_BAYAR' => 'Belum Bayar',
        'SEBAGIAN' => 'Sebagian',
        'LUNAS' => 'Lunas',
        'TANPA_BIAYA' => 'Tanpa Biaya',
    ];

    public static function text(string|BackedEnum $status): string
    {
        $key = $status instanceof BackedEnum ? (string) $status->value : $status;

        return self::LABELS[$key] ?? str_replace('_', ' ', $key);
    }

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return self::LABELS;
    }
}
