<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class DjVu
{
    public static function probe(string $bytes): ImageInfo
    {
        $length = strlen($bytes);
        if ($length < 16) {
            return new ImageInfo(ImageFormat::DjVu);
        }
        $end = 12 + self::size($bytes, 8);
        $type = substr($bytes, 12, 4);
        if ($type === 'DJVU') {
            [$width, $height] = self::dimensions($bytes, 16, $end);
            return new ImageInfo(ImageFormat::DjVu, $width, $height, frameCount: 1);
        }
        if ($type !== 'DJVM') {
            return new ImageInfo(ImageFormat::DjVu);
        }

        $bundled = false;
        $pages = 0;
        $width = $height = null;
        foreach (self::chunks($bytes, 16, $end) as [$id, $start, $size]) {
            if ($id === 'DIRM') {
                $bundled = $size > 0 && $start < $length && (ord($bytes[$start]) & 0x80) !== 0;
            } elseif ($id === 'FORM' && substr($bytes, $start, 4) === 'DJVU') {
                ++$pages;
                if ($width === null) {
                    [$width, $height] = self::dimensions($bytes, $start + 4, $start + $size);
                }
            }
        }
        $count = $bundled && $end <= $length && $pages > 0 ? $pages : null;
        return new ImageInfo(ImageFormat::DjVu, $width, $height, frameCount: $count);
    }

    private static function dimensions(string $bytes, int $offset, int|float $end): array
    {
        foreach (self::chunks($bytes, $offset, $end) as [$id, $start, $size]) {
            if ($id === 'INFO' && $size >= 4 && $start <= strlen($bytes) - 4) {
                $dimensions = unpack('nwidth/nheight', $bytes, $start);
                return [HeaderValues::positive($dimensions['width']), HeaderValues::positive($dimensions['height'])];
            }
        }
        return [null, null];
    }

    private static function chunks(string $bytes, int $offset, int|float $end): \Generator
    {
        $limit = min(strlen($bytes), $end);
        while ($offset <= $limit - 8) {
            $size = self::size($bytes, $offset + 4);
            $start = $offset + 8;
            yield [substr($bytes, $offset, 4), $start, $size];
            if ($size === 0 || $size >= $limit - $start) {
                break;
            }
            $offset = $start + $size + ($size % 2);
        }
    }

    private static function size(string $bytes, int $offset): int|float
    {
        $size = unpack('N', $bytes, $offset)[1];
        return $size < 0 ? $size + 4294967296 : $size;
    }
}
