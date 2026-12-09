<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class DjVu
{
    public static function probe(ProbeInput $input): ImageInfo
    {
        $length = $input->length();
        if ($length < 16) {
            return new ImageInfo(ImageFormat::DjVu);
        }
        $end = 12 + self::size($input, 8);
        $type = $input->read(12, 4);
        if ($type === 'DJVU') {
            [$width, $height] = self::dimensions($input, 16, $end);
            return new ImageInfo(ImageFormat::DjVu, $width, $height, frameCount: 1);
        }
        if ($type !== 'DJVM') {
            return new ImageInfo(ImageFormat::DjVu);
        }

        $bundled = false;
        $pages = 0;
        $width = $height = null;
        foreach (self::chunks($input, 16, $end) as [$id, $start, $size]) {
            if ($id === 'DIRM') {
                $bundled = $size > 0 && $start < $length && (ord($input->read($start, 1)) & 0x80) !== 0;
            } elseif ($id === 'FORM' && $input->read($start, 4) === 'DJVU') {
                ++$pages;
                if ($width === null) {
                    [$width, $height] = self::dimensions($input, $start + 4, $start + $size);
                }
            }
        }
        $count = $bundled && $end <= $length && $pages > 0 ? $pages : null;
        return new ImageInfo(ImageFormat::DjVu, $width, $height, frameCount: $count);
    }

    private static function dimensions(ProbeInput $input, int $offset, int|float $end): array
    {
        foreach (self::chunks($input, $offset, $end) as [$id, $start, $size]) {
            if ($id === 'INFO' && $size >= 4 && $start <= $input->length() - 4) {
                $dimensions = unpack('nwidth/nheight', $input->read($start, 4));
                return [HeaderValues::positive($dimensions['width']), HeaderValues::positive($dimensions['height'])];
            }
        }
        return [null, null];
    }

    private static function chunks(ProbeInput $input, int $offset, int|float $end): \Generator
    {
        $limit = min($input->length(), $end);
        while ($offset <= $limit - 8) {
            $size = self::size($input, $offset + 4);
            $start = $offset + 8;
            yield [$input->read($offset, 4), $start, $size];
            if ($size === 0 || $size >= $limit - $start) {
                break;
            }
            $offset = $start + $size + ($size % 2);
        }
    }

    private static function size(ProbeInput $input, int $offset): int|float
    {
        $size = unpack('N', $input->read($offset, 4))[1];
        return $size < 0 ? $size + 4294967296 : $size;
    }
}
