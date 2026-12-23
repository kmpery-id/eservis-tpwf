<?php

namespace Tests\Unit;

use App\Support\QrCodeSvg;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class QrCodeSvgTest extends TestCase
{
    public function test_renders_valid_deterministic_svg_for_tracking_url(): void
    {
        $url = 'https://eservice-tpwf.example/tracking/SRV-2026-0042?token=AbCdEfGhIjKlMnOpQr';

        $svg1 = QrCodeSvg::render($url, 200);
        $svg2 = QrCodeSvg::render($url, 200);

        $this->assertSame($svg1, $svg2);
        $this->assertStringStartsWith('<svg ', $svg1);
        $this->assertStringEndsWith('</svg>', $svg1);
        $this->assertStringContainsString('<path fill="#111111" d="', $svg1);

        $xml = simplexml_load_string($svg1);
        $this->assertNotFalse($xml);
        $this->assertSame('svg', $xml->getName());
    }

    public function test_matrix_contains_valid_finder_patterns_at_three_corners(): void
    {
        $matrix = QrCodeSvg::matrix('https://eservice-tpwf.example/tracking/SRV-2026-0001?token=1234567890abcdefgh');
        $size = count($matrix);

        $this->assertGreaterThanOrEqual(21, $size);
        $this->assertSame(0, ($size - 17) % 4);

        $corners = [
            [0, 0],
            [$size - 7, 0],
            [0, $size - 7],
        ];

        foreach ($corners as [$ox, $oy]) {
            for ($y = 0; $y < 7; $y++) {
                for ($x = 0; $x < 7; $x++) {
                    $border = $x === 0 || $x === 6 || $y === 0 || $y === 6;
                    $center = $x >= 2 && $x <= 4 && $y >= 2 && $y <= 4;
                    $expectedDark = $border || $center;
                    $this->assertSame($expectedDark, $matrix[$oy + $y][$ox + $x]);
                }
            }
        }
    }

    public function test_rejects_payload_exceeding_maximum_capacity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        QrCodeSvg::matrix(str_repeat('A', 214));
    }
}
