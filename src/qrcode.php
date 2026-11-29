<?php
declare(strict_types=1);

/**
 * A small QR code encoder written for this project (ARCHITECTURE.md section 2, assumption C7).
 * It makes the QR code on the server, so the address never leaves the machine.
 *
 * Supported: byte mode, error correction level L, versions 1 to 10 (up to 271 bytes of text).
 * Usage: $svg = QrCode::svg('http://192.168.0.10/visitor-photo-slideshow/public/index.php');
 */
final class QrCode
{
    /** version => [error correction codewords per block, [[block count, data codewords per block], ...]] */
    private const BLOCKS = [
        1 => [7, [[1, 19]]],
        2 => [10, [[1, 34]]],
        3 => [15, [[1, 55]]],
        4 => [20, [[1, 80]]],
        5 => [26, [[1, 108]]],
        6 => [18, [[2, 68]]],
        7 => [20, [[2, 78]]],
        8 => [24, [[2, 97]]],
        9 => [30, [[2, 116]]],
        10 => [18, [[2, 68], [2, 69]]],
    ];

    /** version => centre positions of the alignment patterns */
    private const ALIGNMENT = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    /**
     * Returns the QR code as a square matrix of booleans (true = dark module).
     */
    public static function matrix(string $text): array
    {
        $bytes = $text === '' ? [] : array_values(unpack('C*', $text));
        $length = count($bytes);

        $version = null;
        $dataCodewords = 0;
        foreach (self::BLOCKS as $candidate => $info) {
            $codewords = self::dataCodewordCount($info);
            $lengthBits = $candidate < 10 ? 8 : 16;
            if (4 + $lengthBits + 8 * $length <= $codewords * 8) {
                $version = $candidate;
                $dataCodewords = $codewords;
                break;
            }
        }
        if ($version === null) {
            throw new RuntimeException('The text is too long for the QR code.');
        }

        $bits = [];
        self::appendBits($bits, 0b0100, 4);
        self::appendBits($bits, $length, $version < 10 ? 8 : 16);
        foreach ($bytes as $byte) {
            self::appendBits($bits, $byte, 8);
        }

        $capacityBits = $dataCodewords * 8;
        self::appendBits($bits, 0, min(4, $capacityBits - count($bits)));
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }
        $padBytes = [0xEC, 0x11];
        for ($i = 0; count($bits) < $capacityBits; $i++) {
            self::appendBits($bits, $padBytes[$i % 2], 8);
        }

        $data = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $value = 0;
            for ($j = 0; $j < 8; $j++) {
                $value = ($value << 1) | $bits[$i + $j];
            }
            $data[] = $value;
        }

        $codewords = self::interleave($version, $data);
        $size = 17 + 4 * $version;

        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $trial = self::build($version, $size, $codewords, $mask, true);
            $penalty = self::penalty($trial, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
            }
        }

        return self::build($version, $size, $codewords, $bestMask, false);
    }

    /**
     * Returns the QR code as an SVG image string.
     */
    public static function svg(string $text, int $quietZone = 4): string
    {
        $matrix = self::matrix($text);
        $size = count($matrix);
        $total = $size + 2 * $quietZone;

        $path = '';
        foreach ($matrix as $row => $cells) {
            foreach ($cells as $col => $dark) {
                if ($dark) {
                    $path .= 'M' . ($col + $quietZone) . ' ' . ($row + $quietZone) . 'h1v1h-1z';
                }
            }
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges">'
            . '<rect width="' . $total . '" height="' . $total . '" fill="#ffffff"/>'
            . '<path d="' . $path . '" fill="#000000"/>'
            . '</svg>';
    }

    private static function dataCodewordCount(array $info): int
    {
        $total = 0;
        foreach ($info[1] as [$count, $perBlock]) {
            $total += $count * $perBlock;
        }
        return $total;
    }

    private static function appendBits(array &$bits, int $value, int $count): void
    {
        for ($i = $count - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    // ---------------------------------------------------------------- Reed-Solomon

    private static function gfMultiply(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    private static function divisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMultiply($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMultiply($root, 0x02);
        }
        return $result;
    }

    private static function remainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coefficient) {
                $result[$i] ^= self::gfMultiply($coefficient, $factor);
            }
        }
        return $result;
    }

    private static function interleave(int $version, array $data): array
    {
        [$ecPerBlock, $groups] = self::BLOCKS[$version];

        $blocks = [];
        $offset = 0;
        foreach ($groups as [$count, $perBlock]) {
            for ($n = 0; $n < $count; $n++) {
                $blocks[] = array_slice($data, $offset, $perBlock);
                $offset += $perBlock;
            }
        }

        $divisor = self::divisor($ecPerBlock);
        $ecBlocks = [];
        foreach ($blocks as $block) {
            $ecBlocks[] = self::remainder($block, $divisor);
        }

        $result = [];
        $longest = max(array_map('count', $blocks));
        for ($i = 0; $i < $longest; $i++) {
            foreach ($blocks as $block) {
                if ($i < count($block)) {
                    $result[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $ecBlock) {
                $result[] = $ecBlock[$i];
            }
        }

        return $result;
    }

    // ---------------------------------------------------------------- Matrix

    private static function bchDigit(int $value): int
    {
        $digit = 0;
        while ($value !== 0) {
            $digit++;
            $value >>= 1;
        }
        return $digit;
    }

    private static function bchTypeInfo(int $data): int
    {
        $generator = 0b10100110111;
        $mask = 0b101010000010010;
        $d = $data << 10;
        while (self::bchDigit($d) - self::bchDigit($generator) >= 0) {
            $d ^= ($generator << (self::bchDigit($d) - self::bchDigit($generator)));
        }
        return (($data << 10) | $d) ^ $mask;
    }

    private static function bchVersion(int $data): int
    {
        $generator = 0b1111100100101;
        $d = $data << 12;
        while (self::bchDigit($d) - self::bchDigit($generator) >= 0) {
            $d ^= ($generator << (self::bchDigit($d) - self::bchDigit($generator)));
        }
        return ($data << 12) | $d;
    }

    private static function masked(int $mask, int $row, int $col): bool
    {
        switch ($mask) {
            case 0:
                return ($row + $col) % 2 === 0;
            case 1:
                return $row % 2 === 0;
            case 2:
                return $col % 3 === 0;
            case 3:
                return ($row + $col) % 3 === 0;
            case 4:
                return (intdiv($row, 2) + intdiv($col, 3)) % 2 === 0;
            case 5:
                return ($row * $col) % 2 + ($row * $col) % 3 === 0;
            case 6:
                return ((($row * $col) % 2) + (($row * $col) % 3)) % 2 === 0;
            default:
                return ((($row * $col) % 3) + (($row + $col) % 2)) % 2 === 0;
        }
    }

    private static function probePattern(array &$modules, int $size, int $row, int $col): void
    {
        for ($r = -1; $r <= 7; $r++) {
            if ($row + $r <= -1 || $size <= $row + $r) {
                continue;
            }
            for ($c = -1; $c <= 7; $c++) {
                if ($col + $c <= -1 || $size <= $col + $c) {
                    continue;
                }
                $modules[$row + $r][$col + $c] =
                    (0 <= $r && $r <= 6 && ($c === 0 || $c === 6))
                    || (0 <= $c && $c <= 6 && ($r === 0 || $r === 6))
                    || (2 <= $r && $r <= 4 && 2 <= $c && $c <= 4);
            }
        }
    }

    private static function build(int $version, int $size, array $codewords, int $mask, bool $test): array
    {
        $modules = array_fill(0, $size, array_fill(0, $size, null));

        self::probePattern($modules, $size, 0, 0);
        self::probePattern($modules, $size, $size - 7, 0);
        self::probePattern($modules, $size, 0, $size - 7);

        $positions = self::ALIGNMENT[$version];
        foreach ($positions as $row) {
            foreach ($positions as $col) {
                if ($modules[$row][$col] !== null) {
                    continue;
                }
                for ($r = -2; $r <= 2; $r++) {
                    for ($c = -2; $c <= 2; $c++) {
                        $modules[$row + $r][$col + $c] = ($r === -2 || $r === 2 || $c === -2 || $c === 2 || ($r === 0 && $c === 0));
                    }
                }
            }
        }

        for ($i = 8; $i < $size - 8; $i++) {
            if ($modules[$i][6] === null) {
                $modules[$i][6] = ($i % 2 === 0);
            }
            if ($modules[6][$i] === null) {
                $modules[6][$i] = ($i % 2 === 0);
            }
        }

        $formatBits = self::bchTypeInfo((1 << 3) | $mask);
        for ($i = 0; $i < 15; $i++) {
            $dark = !$test && ((($formatBits >> $i) & 1) === 1);
            if ($i < 6) {
                $modules[$i][8] = $dark;
            } elseif ($i < 8) {
                $modules[$i + 1][8] = $dark;
            } else {
                $modules[$size - 15 + $i][8] = $dark;
            }
        }
        for ($i = 0; $i < 15; $i++) {
            $dark = !$test && ((($formatBits >> $i) & 1) === 1);
            if ($i < 8) {
                $modules[8][$size - $i - 1] = $dark;
            } elseif ($i < 9) {
                $modules[8][15 - $i - 1 + 1] = $dark;
            } else {
                $modules[8][15 - $i - 1] = $dark;
            }
        }
        $modules[$size - 8][8] = !$test;

        if ($version >= 7) {
            $versionBits = self::bchVersion($version);
            for ($i = 0; $i < 18; $i++) {
                $dark = !$test && ((($versionBits >> $i) & 1) === 1);
                $modules[intdiv($i, 3)][$i % 3 + $size - 8 - 3] = $dark;
                $modules[$i % 3 + $size - 8 - 3][intdiv($i, 3)] = $dark;
            }
        }

        $step = -1;
        $row = $size - 1;
        $bitIndex = 7;
        $byteIndex = 0;
        $count = count($codewords);
        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            while (true) {
                for ($c = 0; $c < 2; $c++) {
                    if ($modules[$row][$col - $c] === null) {
                        $dark = false;
                        if ($byteIndex < $count) {
                            $dark = ((($codewords[$byteIndex] >> $bitIndex) & 1) === 1);
                        }
                        if (self::masked($mask, $row, $col - $c)) {
                            $dark = !$dark;
                        }
                        $modules[$row][$col - $c] = $dark;
                        $bitIndex--;
                        if ($bitIndex === -1) {
                            $byteIndex++;
                            $bitIndex = 7;
                        }
                    }
                }
                $row += $step;
                if ($row < 0 || $size <= $row) {
                    $row -= $step;
                    $step = -$step;
                    break;
                }
            }
        }

        return $modules;
    }

    /**
     * The standard mask penalty score. The mask with the lowest score is used.
     */
    private static function penalty(array $m, int $size): int
    {
        $lost = 0;

        for ($row = 0; $row < $size; $row++) {
            for ($col = 0; $col < $size; $col++) {
                $same = 0;
                $dark = $m[$row][$col];
                for ($r = -1; $r <= 1; $r++) {
                    if ($row + $r < 0 || $size <= $row + $r) {
                        continue;
                    }
                    for ($c = -1; $c <= 1; $c++) {
                        if ($col + $c < 0 || $size <= $col + $c || ($r === 0 && $c === 0)) {
                            continue;
                        }
                        if ($dark === $m[$row + $r][$col + $c]) {
                            $same++;
                        }
                    }
                }
                if ($same > 5) {
                    $lost += 3 + $same - 5;
                }
            }
        }

        for ($row = 0; $row < $size - 1; $row++) {
            for ($col = 0; $col < $size - 1; $col++) {
                $count = 0;
                if ($m[$row][$col]) {
                    $count++;
                }
                if ($m[$row + 1][$col]) {
                    $count++;
                }
                if ($m[$row][$col + 1]) {
                    $count++;
                }
                if ($m[$row + 1][$col + 1]) {
                    $count++;
                }
                if ($count === 0 || $count === 4) {
                    $lost += 3;
                }
            }
        }

        for ($row = 0; $row < $size; $row++) {
            for ($col = 0; $col < $size - 6; $col++) {
                if ($m[$row][$col] && !$m[$row][$col + 1] && $m[$row][$col + 2] && $m[$row][$col + 3]
                    && $m[$row][$col + 4] && !$m[$row][$col + 5] && $m[$row][$col + 6]) {
                    $lost += 40;
                }
            }
        }
        for ($col = 0; $col < $size; $col++) {
            for ($row = 0; $row < $size - 6; $row++) {
                if ($m[$row][$col] && !$m[$row + 1][$col] && $m[$row + 2][$col] && $m[$row + 3][$col]
                    && $m[$row + 4][$col] && !$m[$row + 5][$col] && $m[$row + 6][$col]) {
                    $lost += 40;
                }
            }
        }

        $darkCount = 0;
        for ($col = 0; $col < $size; $col++) {
            for ($row = 0; $row < $size; $row++) {
                if ($m[$row][$col]) {
                    $darkCount++;
                }
            }
        }
        $ratio = abs(100 * $darkCount / $size / $size - 50) / 5;
        $lost += (int) ($ratio * 10);

        return $lost;
    }
}
