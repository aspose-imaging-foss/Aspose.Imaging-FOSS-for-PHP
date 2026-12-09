<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class Gif
{
    public static function probe(ProbeInput $input): ImageInfo
    {
        if ($input->length() < 13) {
            return new ImageInfo(ImageFormat::Gif);
        }
        $screen = unpack('vwidth/vheight/Cflags', $input->read(6, 5));
        $offset = 13 + self::paletteSize($screen['flags']);
        return new ImageInfo(ImageFormat::Gif, $screen['width'] ?: null, $screen['height'] ?: null,
            frameCount: self::frameCount($input, $offset));
    }

    private static function paletteSize(int $flags): int
    {
        return ($flags & 0x80) === 0 ? 0 : 6 << ($flags & 7);
    }

    private static function frameCount(ProbeInput $input, int $offset): ?int
    {
        $end = $input->length();
        $frames = 0;
        while ($offset < $end) {
            $type = $input->read($offset++, 1);
            if ($type === "\x21" && $offset < $end) {
                ++$offset; // Extension label.
            } elseif ($type === "\x2c" && $end - $offset >= 9) {
                ++$frames; // A complete descriptor counts even with truncated image data.
                $skip = 9 + self::paletteSize(ord($input->read($offset + 8, 1))) + 1; // Includes LZW code size.
                if ($skip > $end - $offset) {
                    break;
                }
                $offset += $skip;
            } else {
                break;
            }

            // Extension and image data both use size-prefixed sub-blocks terminated by zero.
            while ($offset < $end) {
                $length = ord($input->read($offset++, 1));
                if ($length === 0) {
                    break;
                }
                if ($length > $end - $offset) {
                    return $frames ?: null;
                }
                $offset += $length;
            }
        }
        return $frames ?: null;
    }
}
