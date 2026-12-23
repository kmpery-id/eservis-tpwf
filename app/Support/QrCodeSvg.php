<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Generator QR Code SVG mandiri (ISO/IEC 18004, byte mode, ECC Level M, versi 1–14)
 * tanpa paket eksternal. Mendukung teks/URL hingga 362 byte.
 */
final class QrCodeSvg
{
    /**
     * Konfigurasi ECC Level M per versi:
     * [maxBytes, ecPerBlock, [[blockCount, dataCodewordsPerBlock], ...], alignmentPositions]
     *
     * @var array<int, array{0: int, 1: int, 2: list<array{0: int, 1: int}>, 3: list<int>}>
     */
    private const array VERSIONS_M = [
        1 => [14, 10, [[1, 16]], []],
        2 => [26, 16, [[1, 28]], [6, 18]],
        3 => [42, 26, [[1, 44]], [6, 22]],
        4 => [62, 18, [[2, 32]], [6, 26]],
        5 => [84, 24, [[2, 43]], [6, 30]],
        6 => [106, 16, [[4, 27]], [6, 34]],
        7 => [122, 18, [[4, 31]], [6, 22, 38]],
        8 => [152, 22, [[2, 38], [2, 39]], [6, 24, 42]],
        9 => [180, 22, [[3, 36], [2, 37]], [6, 26, 46]],
        10 => [213, 26, [[4, 43], [1, 44]], [6, 28, 50]],
        11 => [251, 30, [[1, 50], [4, 51]], [6, 30, 54]],
        12 => [287, 22, [[6, 36], [2, 37]], [6, 32, 58]],
        13 => [331, 22, [[8, 37], [1, 38]], [6, 34, 62]],
        14 => [362, 24, [[4, 40], [5, 41]], [6, 26, 46, 66]],
    ];

    /**
     * Hasilkan matriks boolean QR Code (true = modul gelap).
     *
     * @return list<list<bool>>
     */
    public static function matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $length = count($bytes);

        $version = self::pickVersion($length);
        [$size, $modules, $isFunction] = self::initMatrix($version);

        $codewords = self::encodeDataCodewords($version, $bytes);
        $interleaved = self::addErrorCorrectionAndInterleave($version, $codewords);
        self::placeDataBits($modules, $isFunction, $size, $interleaved);

        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestMatrix = $modules;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($modules, $isFunction, $size, $mask);
            self::drawFormatBits($candidate, $size, $mask);
            $penalty = self::penaltyScore($candidate, $size);

            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
                $bestMatrix = $candidate;
            }
        }

        // Pastikan format bit pada matriks terpilih konsisten.
        self::drawFormatBits($bestMatrix, $size, $bestMask);

        return $bestMatrix;
    }

    /**
     * Render QR Code menjadi markup SVG mandiri dengan quiet zone 4 modul.
     */
    public static function render(
        string $text,
        int $pixelSize = 200,
        int $quietZone = 4,
        string $ariaLabel = 'QR Code Tracking',
    ): string {
        $matrix = self::matrix($text);
        $size = count($matrix);
        $viewSize = $size + ($quietZone * 2);
        $pixelSize = max(64, $pixelSize);

        $paths = [];
        for ($y = 0; $y < $size; $y++) {
            $x = 0;
            while ($x < $size) {
                if (! $matrix[$y][$x]) {
                    $x++;

                    continue;
                }

                $runStart = $x;
                while ($x < $size && $matrix[$y][$x]) {
                    $x++;
                }

                $runLength = $x - $runStart;
                $px = $runStart + $quietZone;
                $py = $y + $quietZone;
                $paths[] = "M{$px},{$py}h{$runLength}v1h-{$runLength}z";
            }
        }

        $d = implode('', $paths);
        $escapedLabel = htmlspecialchars($ariaLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$viewSize.' '.$viewSize.'" width="'.$pixelSize.'" height="'.$pixelSize.'" role="img" aria-label="'.$escapedLabel.'" shape-rendering="crispEdges">'
            .'<rect width="100%" height="100%" fill="#ffffff"/>'
            .'<path fill="#111111" d="'.$d.'"/>'
            .'</svg>';
    }

    private static function pickVersion(int $byteLength): int
    {
        foreach (self::VERSIONS_M as $version => $spec) {
            if ($byteLength <= $spec[0]) {
                return $version;
            }
        }

        throw new InvalidArgumentException('Teks terlalu panjang untuk QR Code (maksimal 362 byte).');
    }

    /**
     * @param  list<int>  $bytes
     * @return list<int>
     */
    private static function encodeDataCodewords(int $version, array $bytes): array
    {
        $spec = self::VERSIONS_M[$version];
        $totalDataCodewords = 0;
        foreach ($spec[2] as [$count, $dataLen]) {
            $totalDataCodewords += $count * $dataLen;
        }
        $totalDataBits = $totalDataCodewords * 8;

        $bits = [];
        // Mode indicator: Byte mode = 0100
        self::appendBits($bits, 0b0100, 4);
        // Character count indicator: 8 bit (V1–9), 16 bit (V10+)
        $countBits = $version <= 9 ? 8 : 16;
        self::appendBits($bits, count($bytes), $countBits);

        foreach ($bytes as $byte) {
            self::appendBits($bits, $byte, 8);
        }

        // Terminator (up to 4 zero bits)
        $terminatorLen = min(4, $totalDataBits - count($bits));
        self::appendBits($bits, 0, $terminatorLen);

        // Pad to byte boundary
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        $bitCount = count($bits);
        for ($i = 0; $i < $bitCount; $i += 8) {
            $val = 0;
            for ($b = 0; $b < 8; $b++) {
                $val = ($val << 1) | $bits[$i + $b];
            }
            $codewords[] = $val;
        }

        // Pad codewords alternating 0xEC and 0x11
        $padBytes = [0xEC, 0x11];
        $padIndex = 0;
        while (count($codewords) < $totalDataCodewords) {
            $codewords[] = $padBytes[$padIndex % 2];
            $padIndex++;
        }

        return $codewords;
    }

    /**
     * @param  list<int>  $bits
     */
    private static function appendBits(array &$bits, int $value, int $length): void
    {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    /**
     * @param  list<int>  $dataCodewords
     * @return list<int>
     */
    private static function addErrorCorrectionAndInterleave(int $version, array $dataCodewords): array
    {
        [, $ecPerBlock, $groups] = self::VERSIONS_M[$version];
        $generator = self::rsGenerator($ecPerBlock);

        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        $maxDataLen = 0;

        foreach ($groups as [$blockCount, $dataLen]) {
            $maxDataLen = max($maxDataLen, $dataLen);
            for ($b = 0; $b < $blockCount; $b++) {
                $block = array_slice($dataCodewords, $offset, $dataLen);
                $offset += $dataLen;
                $dataBlocks[] = $block;
                $ecBlocks[] = self::rsRemainder($block, $generator);
            }
        }

        $result = [];
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $block) {
                if ($i < count($block)) {
                    $result[] = $block[$i];
                }
            }
        }

        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $ec) {
                $result[] = $ec[$i];
            }
        }

        return $result;
    }

    /**
     * @return list<int>
     */
    private static function rsGenerator(int $degree): array
    {
        $poly = [1];
        $root = 1;

        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            foreach ($poly as $j => $coeff) {
                $next[$j] ^= $coeff;
                $next[$j + 1] ^= self::gfMultiply($coeff, $root);
            }
            $poly = $next;
            $root = self::gfMultiply($root, 2);
        }

        return $poly;
    }

    /**
     * @param  list<int>  $data
     * @param  list<int>  $generator
     * @return list<int>
     */
    private static function rsRemainder(array $data, array $generator): array
    {
        $ecLen = count($generator) - 1;
        $remainder = array_fill(0, $ecLen, 0);

        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($remainder);
            $remainder[] = 0;
            for ($i = 0; $i < $ecLen; $i++) {
                $remainder[$i] ^= self::gfMultiply($generator[$i + 1], $factor);
            }
        }

        return $remainder;
    }

    private static function gfMultiply(int $a, int $b): int
    {
        $result = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $result ^= $a;
            }
            $hiBit = ($a & 0x80) !== 0;
            $a = ($a << 1) & 0xFF;
            if ($hiBit) {
                $a ^= 0x1D;
            }
            $b >>= 1;
        }

        return $result;
    }

    /**
     * @return array{0: int, 1: list<list<bool>>, 2: list<list<bool>>}
     */
    private static function initMatrix(int $version): array
    {
        $size = ($version * 4) + 17;
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));

        // Timing patterns
        for ($i = 0; $i < $size; $i++) {
            self::setFunction($modules, $isFunction, $i, 6, $i % 2 === 0);
            self::setFunction($modules, $isFunction, 6, $i, $i % 2 === 0);
        }

        // Finder patterns + separators (top-left, top-right, bottom-left)
        self::drawFinder($modules, $isFunction, $size, 3, 3);
        self::drawFinder($modules, $isFunction, $size, $size - 4, 3);
        self::drawFinder($modules, $isFunction, $size, 3, $size - 4);

        // Alignment patterns
        $align = self::VERSIONS_M[$version][3];
        $alignCount = count($align);
        for ($i = 0; $i < $alignCount; $i++) {
            for ($j = 0; $j < $alignCount; $j++) {
                if (
                    ($i === 0 && $j === 0)
                    || ($i === 0 && $j === $alignCount - 1)
                    || ($i === $alignCount - 1 && $j === 0)
                ) {
                    continue;
                }
                self::drawAlignment($modules, $isFunction, $align[$i], $align[$j]);
            }
        }

        // Reserve format info areas + dark module
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                self::setFunction($modules, $isFunction, 8, $i, false);
                self::setFunction($modules, $isFunction, $i, 8, false);
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            self::setFunction($modules, $isFunction, 8, $i, false);
            self::setFunction($modules, $isFunction, $i, 8, false);
        }
        self::setFunction($modules, $isFunction, 8, $size - 8, true);

        // Version info for version >= 7
        if ($version >= 7) {
            self::drawVersionBits($modules, $isFunction, $size, $version);
        }

        return [$size, $modules, $isFunction];
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     */
    private static function setFunction(array &$modules, array &$isFunction, int $x, int $y, bool $dark): void
    {
        $modules[$y][$x] = $dark;
        $isFunction[$y][$x] = true;
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     */
    private static function drawFinder(array &$modules, array &$isFunction, int $size, int $cx, int $cy): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $xx = $cx + $dx;
                $yy = $cy + $dy;
                if ($xx < 0 || $xx >= $size || $yy < 0 || $yy >= $size) {
                    continue;
                }
                $dist = max(abs($dx), abs($dy));
                $dark = $dist !== 2 && $dist !== 4;
                self::setFunction($modules, $isFunction, $xx, $yy, $dark);
            }
        }
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     */
    private static function drawAlignment(array &$modules, array &$isFunction, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $dist = max(abs($dx), abs($dy));
                self::setFunction($modules, $isFunction, $cx + $dx, $cy + $dy, $dist !== 1);
            }
        }
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     */
    private static function drawVersionBits(array &$modules, array &$isFunction, int $size, int $version): void
    {
        $rem = $version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 11) & 1) * 0x1F25);
        }
        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) !== 0;
            $a = $size - 11 + ($i % 3);
            $b = intdiv($i, 3);
            self::setFunction($modules, $isFunction, $a, $b, $dark);
            self::setFunction($modules, $isFunction, $b, $a, $dark);
        }
    }

    /**
     * @param  list<list<bool>>  $modules
     */
    private static function drawFormatBits(array &$modules, int $size, int $mask): void
    {
        // ECC Level M format indicator = 00
        $data = (0b00 << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 9) & 1) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // First copy (around top-left finder)
        for ($i = 0; $i <= 5; $i++) {
            $modules[$i][8] = (($bits >> $i) & 1) !== 0;
        }
        $modules[7][8] = (($bits >> 6) & 1) !== 0;
        $modules[8][8] = (($bits >> 7) & 1) !== 0;
        $modules[8][7] = (($bits >> 8) & 1) !== 0;
        for ($i = 9; $i < 15; $i++) {
            $modules[8][14 - $i] = (($bits >> $i) & 1) !== 0;
        }

        // Second copy (top-right and bottom-left)
        for ($i = 0; $i < 8; $i++) {
            $modules[8][$size - 1 - $i] = (($bits >> $i) & 1) !== 0;
        }
        for ($i = 8; $i < 15; $i++) {
            $modules[$size - 15 + $i][8] = (($bits >> $i) & 1) !== 0;
        }
        $modules[$size - 8][8] = true;
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     * @param  list<int>  $codewords
     */
    private static function placeDataBits(array &$modules, array $isFunction, int $size, array $codewords): void
    {
        $bitIndex = 0;
        $totalBits = count($codewords) * 8;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            $upward = ((($right + 1) & 2) === 0);

            for ($vert = 0; $vert < $size; $vert++) {
                $y = $upward ? ($size - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    if ($isFunction[$y][$x]) {
                        continue;
                    }
                    $dark = false;
                    if ($bitIndex < $totalBits) {
                        $byte = $codewords[intdiv($bitIndex, 8)];
                        $dark = (($byte >> (7 - ($bitIndex % 8))) & 1) !== 0;
                        $bitIndex++;
                    }
                    $modules[$y][$x] = $dark;
                }
            }
        }
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     * @return list<list<bool>>
     */
    private static function applyMask(array $modules, array $isFunction, int $size, int $mask): array
    {
        $out = $modules;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($isFunction[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => (($x * $y) % 2) + (($x * $y) % 3) === 0,
                    6 => ((($x * $y) % 2) + (($x * $y) % 3)) % 2 === 0,
                    7 => ((($x + $y) % 2) + (($x * $y) % 3)) % 2 === 0,
                    default => false,
                };
                if ($invert) {
                    $out[$y][$x] = ! $out[$y][$x];
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<list<bool>>  $modules
     */
    private static function penaltyScore(array $modules, int $size): int
    {
        $penalty = 0;

        // Rule 1: adjacent modules in row/col with same color
        for ($y = 0; $y < $size; $y++) {
            $runColor = $modules[$y][0];
            $runLen = 1;
            for ($x = 1; $x < $size; $x++) {
                if ($modules[$y][$x] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) {
                        $penalty += 3;
                    } elseif ($runLen > 5) {
                        $penalty += 1;
                    }
                } else {
                    $runColor = $modules[$y][$x];
                    $runLen = 1;
                }
            }
        }

        for ($x = 0; $x < $size; $x++) {
            $runColor = $modules[0][$x];
            $runLen = 1;
            for ($y = 1; $y < $size; $y++) {
                if ($modules[$y][$x] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) {
                        $penalty += 3;
                    } elseif ($runLen > 5) {
                        $penalty += 1;
                    }
                } else {
                    $runColor = $modules[$y][$x];
                    $runLen = 1;
                }
            }
        }

        // Rule 2: 2x2 blocks of same color
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $modules[$y][$x];
                if ($c === $modules[$y][$x + 1] && $c === $modules[$y + 1][$x] && $c === $modules[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }

        // Rule 4: balance of dark vs light modules
        $darkCount = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($modules[$y][$x]) {
                    $darkCount++;
                }
            }
        }
        $total = $size * $size;
        $k = (int) floor(abs(($darkCount * 20) - ($total * 10)) / $total);
        $penalty += $k * 10;

        return $penalty;
    }
}
