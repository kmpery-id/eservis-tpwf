<?php

namespace Tests\Unit;

use App\Services\ServiceCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceCodeGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_generates_sequential_codes_with_four_digit_padding(): void
    {
        $generator = new ServiceCodeGenerator;

        $this->assertSame('SRV-2026-0001', $generator->next(2026));
        $this->assertSame('SRV-2026-0002', $generator->next(2026));
        $this->assertSame('SRV-2026-0003', $generator->next(2026));
    }

    public function test_resets_sequence_for_different_year(): void
    {
        $generator = new ServiceCodeGenerator;

        $this->assertSame('SRV-2025-0001', $generator->next(2025));
        $this->assertSame('SRV-2025-0002', $generator->next(2025));
        $this->assertSame('SRV-2026-0001', $generator->next(2026));
        $this->assertSame('SRV-2025-0003', $generator->next(2025));
    }

    public function test_uses_current_year_when_year_is_null(): void
    {
        $generator = new ServiceCodeGenerator;
        $expectedYear = (int) now()->year;

        $code = $generator->next();

        $this->assertSame("SRV-{$expectedYear}-0001", $code);
        $this->assertMatchesRegularExpression('/^SRV-\d{4}-\d{4}$/', $code);
    }
}
