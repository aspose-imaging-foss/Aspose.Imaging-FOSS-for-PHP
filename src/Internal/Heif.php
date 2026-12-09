<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class Heif
{
    public static function probe(ProbeInput $input, ImageFormat $format): ImageInfo
    {
        $meta = self::child($input, 0, $input->length(), 'meta');
        if ($meta === null || $meta[1] - $meta[0] < 4) {
            return new ImageInfo($format);
        }
        // Skip the meta FullBox version and flags.
        $iprp = self::child($input, $meta[0] + 4, $meta[1], 'iprp');
        if ($iprp === null) {
            return new ImageInfo($format);
        }
        $ipco = self::child($input, $iprp[0], $iprp[1], 'ipco');
        if ($ipco === null) {
            return new ImageInfo($format);
        }

        // Every property occupies an index, including unknown and incomplete properties.
        $properties = [];
        foreach (self::boxes($input, $ipco[0], $ipco[1]) as $index => [$type, $start, $end]) {
            if ($index > 0x7fff) {
                break;
            }
            if ($type === 'ispe' && $end - $start >= 12 && $end - $start <= 64) {
                $properties[$index] = $start + 4;
            }
        }
        if ($properties === []) {
            return new ImageInfo($format);
        }

        $offset = null;
        $primary = self::primaryItem($input, $meta[0] + 4, $meta[1]);
        if ($primary !== null) {
            foreach (self::boxes($input, $iprp[0], $iprp[1]) as [$type, $start, $end]) {
                if ($type === 'ipma' && $end - $start <= 1048576) {
                    $offset = self::associatedSize($input->read($start, $end - $start), $primary, $properties);
                    if ($offset !== null) {
                        break;
                    }
                }
            }
        }
        $offset ??= self::largestSize($input, $properties);
        $size = unpack('Nwidth/Nheight', $input->read($offset, 8));
        return new ImageInfo($format, HeaderValues::positive($size['width']), HeaderValues::positive($size['height']));
    }

    private static function primaryItem(ProbeInput $input, int $start, int $end): ?int
    {
        $box = self::child($input, $start, $end, 'pitm');
        if ($box === null) {
            return null;
        }
        [$start, $end] = $box;
        $length = $end - $start;
        if ($length < 6 || $length > 64) {
            return null;
        }
        if ($input->read($start, 1) === "\0") {
            return unpack('n', $input->read($start + 4, 2))[1];
        }
        return $length >= 8 ? unpack('N', $input->read($start + 4, 4))[1] : null;
    }

    private static function associatedSize(string $bytes, int $item, array $properties): ?int
    {
        $end = strlen($bytes);
        if ($end < 8) {
            return null;
        }
        $idSize = $bytes[0] === "\0" ? 2 : 4;
        $wide = (ord($bytes[3]) & 1) !== 0;
        $count = unpack('N', $bytes, 4)[1];
        // A uint32 with its high bit set can unpack as negative on 32-bit PHP.
        $count = $count < 0 ? PHP_INT_MAX : $count;
        $pos = 8;
        for ($i = 0; $i < $count && $end - $pos >= $idSize + 1; ++$i) {
            $id = unpack($idSize === 2 ? 'n' : 'N', $bytes, $pos)[1];
            $pos += $idSize;
            $associations = ord($bytes[$pos++]);
            $length = $associations * ($wide ? 2 : 1);
            if ($length > $end - $pos) {
                return null;
            }
            if ($id !== $item) {
                $pos += $length;
                continue;
            }
            for ($j = 0; $j < $associations; ++$j) {
                $index = $wide ? unpack('n', $bytes, $pos)[1] & 0x7fff : ord($bytes[$pos]) & 0x7f;
                if (isset($properties[$index])) {
                    return $properties[$index];
                }
                $pos += $wide ? 2 : 1;
            }
            return null;
        }
        return null;
    }

    private static function largestSize(ProbeInput $input, array $properties): int
    {
        $selected = reset($properties);
        $largest = [0, 0];
        foreach ($properties as $offset) {
            // Multiply 16-bit limbs. Both parts of the unsigned 64-bit area
            // stay exactly representable even when PHP promotes arithmetic to float.
            [1 => $widthHigh, 2 => $widthLow, 3 => $heightHigh, 4 => $heightLow] = unpack('n4', $input->read($offset, 8));
            $low = $widthLow * $heightLow;
            $high = $widthHigh * $heightHigh * 65536 + $widthHigh * $heightLow + $widthLow * $heightHigh + floor($low / 65536);
            $area = [$high, fmod($low, 65536)];
            if ($area >= $largest) {
                $largest = $area;
                $selected = $offset;
            }
        }
        return $selected;
    }

    private static function child(ProbeInput $input, int $start, int $end, string $name): ?array
    {
        foreach (self::boxes($input, $start, $end) as [$type, $payload, $boxEnd]) {
            if ($type === $name) {
                return [$payload, $boxEnd];
            }
        }
        return null;
    }

    private static function boxes(ProbeInput $input, int $pos, int $end): \Generator
    {
        $index = 1;
        while (($remaining = $end - $pos) >= 8) {
            $size = unpack('N', $input->read($pos, 4))[1];
            $header = 8;
            if ($size === 1) {
                $header = 16;
                if ($remaining < $header) {
                    return;
                }
                // Compare unsigned big-endian bytes before converting to a native offset.
                $extended = $input->read($pos + 8, 8);
                if (strcmp($extended, pack('NN', $remaining >> 32, $remaining)) > 0) {
                    $size = $remaining;
                } else {
                    $words = unpack('Nhigh/Nlow', $extended);
                    $size = ($words['high'] << 32) | $words['low'];
                }
            } elseif ($size === 0 || $size < 0 || $size > $remaining) {
                $size = $remaining;
            }
            if ($size < $header) {
                return;
            }
            yield $index++ => [$input->read($pos + 4, 4), $pos + $header, $pos + $size];
            $pos += $size;
        }
    }
}
