<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;
use Throwable;

final class Format
{
    /** @var array<int, string> */
    private const array MONTHS = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    /** @var array<int, string> */
    private const array FULL_MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    private const string DATE_ONLY_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

    private const string PERIOD_PATTERN = '/^(\d{4})-(\d{2})$/';

    public static function dateText(DateTimeInterface|string|null $value): string
    {
        if ($value === null) {
            return '-';
        }

        $timezone = self::timezone();

        if ($value instanceof DateTimeInterface) {
            return self::formatDateTime(Carbon::instance($value)->timezone($timezone));
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return '-';
        }

        if (preg_match(self::DATE_ONLY_PATTERN, $trimmed) === 1) {
            $parsed = Carbon::createFromFormat('!Y-m-d', $trimmed, $timezone);
            if ($parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
                return $value;
            }

            return self::formatDateOnly($parsed);
        }

        try {
            $parsed = Carbon::parse($trimmed, $timezone)->timezone($timezone);
        } catch (Throwable) {
            return $value;
        }

        return self::formatDateTime($parsed);
    }

    public static function rupiah(int $amount): string
    {
        $prefix = $amount < 0 ? '-Rp ' : 'Rp ';

        return $prefix.number_format(abs($amount), 0, ',', '.');
    }

    public static function shortDateText(DateTimeInterface|string|null $value): string
    {
        return (string) preg_replace('/ \d{4},/', ',', self::dateText($value));
    }

    public static function durationText(?int $totalMinutes): string
    {
        if ($totalMinutes === null || $totalMinutes <= 0) {
            return '';
        }

        if ($totalMinutes % 1440 === 0) {
            return intdiv($totalMinutes, 1440).' hari';
        }

        if ($totalMinutes % 60 === 0) {
            return intdiv($totalMinutes, 60).' jam';
        }

        if ($totalMinutes > 60) {
            $hours = intdiv($totalMinutes, 60);
            $minutes = $totalMinutes % 60;

            return "{$hours} jam {$minutes} menit";
        }

        return "{$totalMinutes} menit";
    }

    public static function monthLabel(?string $period): string
    {
        if ($period === null || trim($period) === '') {
            return 'Bulan ini';
        }

        if (preg_match(self::PERIOD_PATTERN, trim($period), $matches) !== 1) {
            return 'Bulan ini';
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $monthName = self::FULL_MONTHS[$month] ?? null;

        if ($monthName === null) {
            return 'Bulan ini';
        }

        return "{$monthName} {$year}";
    }

    public static function longDateText(?string $value): string
    {
        if ($value === null) {
            return '-';
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return '-';
        }

        if (preg_match(self::DATE_ONLY_PATTERN, $trimmed) !== 1) {
            return $value;
        }

        $parsed = Carbon::createFromFormat('!Y-m-d', $trimmed, self::timezone());
        if ($parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
            return $value;
        }

        $monthName = self::FULL_MONTHS[$parsed->month] ?? $parsed->format('F');

        return "{$parsed->day} {$monthName} {$parsed->year}";
    }

    public static function waitingText(?int $minutes): string
    {
        if ($minutes === null) {
            return '-';
        }

        $value = max(0, $minutes);

        if ($value < 60) {
            return "{$value} menit";
        }

        if ($value < 1440) {
            return intdiv($value, 60).' jam';
        }

        return intdiv($value, 1440).' hari';
    }

    private static function timezone(): string
    {
        if (function_exists('app') && app()->bound('config')) {
            return (string) config('app.timezone', 'Asia/Makassar');
        }

        return 'Asia/Makassar';
    }

    private static function formatDateOnly(Carbon $date): string
    {
        $month = self::MONTHS[$date->month] ?? $date->format('M');

        return "{$date->day} {$month} {$date->year}";
    }

    private static function formatDateTime(Carbon $date): string
    {
        return self::formatDateOnly($date).', '.$date->format('H.i');
    }
}
