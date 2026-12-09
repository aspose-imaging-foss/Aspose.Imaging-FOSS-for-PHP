<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class Png
{
    public static function probe(ProbeInput $input): ImageInfo
    {
        if ($input->length() < 25 || $input->read(8, 8) !== "\0\0\0\x0dIHDR") {
            return new ImageInfo(ImageFormat::Png);
        }
        $fields = unpack('Nwidth/Nheight/Cdepth', $input->read(16, 9));
        return new ImageInfo(ImageFormat::Png, HeaderValues::positive($fields['width']),
            HeaderValues::positive($fields['height']), $fields['depth'] ?: null, self::frameCount($input));
    }

    private static function frameCount(ProbeInput $input): ?int
    {
        $size = $input->length();
        $offset = 33; // First chunk after IHDR and its CRC.
        while ($size - $offset >= 8) {
            $type = $input->read($offset + 4, 4);
            if ($type === 'IDAT') {
                return 1;
            }
            $length = unpack('Nlength', $input->read($offset, 4))['length'];
            // Check the payload and CRC before advancing. A high-bit length can be negative on 32-bit PHP.
            if ($type === 'IEND' || $length < 0 || $length > $size - $offset - 12) {
                return null;
            }
            if ($type === 'acTL') {
                if ($length !== 8) {
                    return null;
                }
                return HeaderValues::positive(unpack('Nframes', $input->read($offset + 8, 4))['frames']);
            }
            $offset += 12 + $length;
        }
        return null;
    }
}
