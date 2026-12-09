<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class Png
{
    public static function probe(string $bytes): ImageInfo
    {
        if (strlen($bytes) < 25 || substr($bytes, 8, 8) !== "\0\0\0\x0dIHDR") {
            return new ImageInfo(ImageFormat::Png);
        }
        $fields = unpack('Nwidth/Nheight/Cdepth', $bytes, 16);
        return new ImageInfo(ImageFormat::Png, HeaderValues::positive($fields['width']),
            HeaderValues::positive($fields['height']), $fields['depth'] ?: null, self::frameCount($bytes));
    }

    private static function frameCount(string $bytes): ?int
    {
        $size = strlen($bytes);
        $offset = 33; // First chunk after IHDR and its CRC.
        while ($size - $offset >= 8) {
            $type = substr($bytes, $offset + 4, 4);
            if ($type === 'IDAT') {
                return 1;
            }
            $length = unpack('Nlength', $bytes, $offset)['length'];
            // Check the payload and CRC before advancing. A high-bit length can be negative on 32-bit PHP.
            if ($type === 'IEND' || $length < 0 || $length > $size - $offset - 12) {
                return null;
            }
            if ($type === 'acTL') {
                if ($length !== 8) {
                    return null;
                }
                return HeaderValues::positive(unpack('Nframes', $bytes, $offset + 8)['frames']);
            }
            $offset += 12 + $length;
        }
        return null;
    }
}
