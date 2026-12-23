<?php

namespace Tests\Unit;

use App\Support\Format;
use Carbon\Carbon;
use Tests\TestCase;

class FormatTest extends TestCase
{
    public function test_date_text_returns_dash_for_empty_values(): void
    {
        $this->assertSame('-', Format::dateText(null));
        $this->assertSame('-', Format::dateText(''));
        $this->assertSame('-', Format::dateText('   '));
    }

    public function test_date_text_formats_date_only_strings_in_indonesian_medium_format(): void
    {
        $this->assertSame('23 Des 2026', Format::dateText('2026-12-23'));
        $this->assertSame('5 Jan 2026', Format::dateText('2026-01-05'));
        $this->assertSame('1 Mei 2026', Format::dateText('2026-05-01'));
        $this->assertSame('17 Agu 2026', Format::dateText('2026-08-17'));
        $this->assertSame('10 Okt 2026', Format::dateText('2026-10-10'));
    }

    public function test_date_text_formats_datetimes_and_carbon_instances_in_app_timezone(): void
    {
        config(['app.timezone' => 'Asia/Makassar']);

        $this->assertSame('23 Des 2026, 00.59', Format::dateText('2026-12-23 00:59:00'));
        $this->assertSame('23 Des 2026, 00.59', Format::dateText('2026-12-22T16:59:00Z'));

        $carbon = Carbon::create(2026, 12, 23, 0, 59, 0, 'Asia/Makassar');
        $this->assertSame('23 Des 2026, 00.59', Format::dateText($carbon));
    }

    public function test_date_text_returns_original_value_when_unparseable(): void
    {
        $this->assertSame('bukan-tanggal', Format::dateText('bukan-tanggal'));
        $this->assertSame('2026-02-31', Format::dateText('2026-02-31'));
    }

    public function test_rupiah_formats_integer_amounts_without_decimals(): void
    {
        $this->assertSame('Rp 0', Format::rupiah(0));
        $this->assertSame('Rp 1.234.567', Format::rupiah(1234567));
        $this->assertSame('-Rp 50.000', Format::rupiah(-50000));
    }

    public function test_month_label_formats_indonesian_month_and_year(): void
    {
        $this->assertSame('Desember 2026', Format::monthLabel('2026-12'));
        $this->assertSame('Januari 2026', Format::monthLabel('2026-01'));
        $this->assertSame('Agustus 2025', Format::monthLabel('2025-08'));
        $this->assertSame('Bulan ini', Format::monthLabel(null));
        $this->assertSame('Bulan ini', Format::monthLabel(''));
        $this->assertSame('Bulan ini', Format::monthLabel('2026-13'));
        $this->assertSame('Bulan ini', Format::monthLabel('invalid'));
    }

    public function test_waiting_text_formats_minutes_hours_and_days(): void
    {
        $this->assertSame('-', Format::waitingText(null));
        $this->assertSame('0 menit', Format::waitingText(-10));
        $this->assertSame('0 menit', Format::waitingText(0));
        $this->assertSame('45 menit', Format::waitingText(45));
        $this->assertSame('1 jam', Format::waitingText(60));
        $this->assertSame('23 jam', Format::waitingText(1439));
        $this->assertSame('1 hari', Format::waitingText(1440));
        $this->assertSame('2 hari', Format::waitingText(2880));
        $this->assertSame('5 hari', Format::waitingText(7500));
    }
}
