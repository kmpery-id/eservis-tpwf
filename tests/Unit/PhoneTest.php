<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public function test_normalize_converts_indonesian_formats_and_strips_non_digits(): void
    {
        $this->assertSame('6281234567890', Phone::normalize('0812-3456-7890'));
        $this->assertSame('6281234567890', Phone::normalize('+62 812 3456 7890'));
        $this->assertSame('6281234567890', Phone::normalize('6281234567890'));
        $this->assertSame('81234567890', Phone::normalize('81234567890'));
        $this->assertSame('', Phone::normalize(''));
        $this->assertSame('', Phone::normalize('   --- ()  '));
        $this->assertSame('628123456', Phone::normalize('HP: 0812-abc-3456'));
    }

    public function test_is_valid_indonesian_enforces_prefix_and_length_bounds(): void
    {
        // Batas bawah: 10 digit setelah normalisasi (diawali 62)
        $this->assertFalse(Phone::isValidIndonesian('08123456'));     // 628123456 -> 9 digit
        $this->assertTrue(Phone::isValidIndonesian('081234567'));     // 6281234567 -> 10 digit
        $this->assertTrue(Phone::isValidIndonesian('+62 812-3456-7890')); // 13 digit

        // Batas atas: 15 digit setelah normalisasi
        $this->assertTrue(Phone::isValidIndonesian('628123456789012'));   // 15 digit
        $this->assertFalse(Phone::isValidIndonesian('6281234567890123')); // 16 digit

        // Tanpa awalan 0 / 62 atau kosong
        $this->assertFalse(Phone::isValidIndonesian('81234567890'));
        $this->assertFalse(Phone::isValidIndonesian('123456789012'));
        $this->assertFalse(Phone::isValidIndonesian(''));
        $this->assertFalse(Phone::isValidIndonesian('abcdefghij'));
    }
}
