<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class Gif
{
    public static function probe(string $bytes): ImageInfo
    {
        if (strlen($bytes) < 13) {
            return new ImageInfo(ImageFormat::Gif);
        }
        $screen = unpack('vwidth/vheight/Cflags', $bytes, 6);
        $offset = 13 + self::paletteSize($screen['flags']);
        return new ImageInfo(ImageFormat::Gif, $screen['width'] ?: null, $screen['height'] ?: null,
            frameCount: self::frameCount($bytes, $offset));
    }

    private static function paletteSize(int $flags): int
    {
        return ($flags & 0x80) === 0 ? 0 : 6 << ($flags & 7);
    }

    private static function frameCount(string $bytes, int $offset): ?int
    {
        $end = strlen($bytes);
        $frames = 0;
        while ($offset < $end) {
            $type = $bytes[$offset++];
            if ($type === "\x21" && $offset < $end) {
                ++$offset; // Extension label.
            } elseif ($type === "\x2c" && $end - $offset >= 9) {
                ++$frames; // A complete descriptor counts even with truncated image data.
                $skip = 9 + self::paletteSize(ord($bytes[$offset + 8])) + 1; // Includes LZW code size.
                if ($skip > $end - $offset) {
                    break;
                }
                $offset += $skip;
            } else {
                break;
            }

            // Extension and image data both use size-prefixed sub-blocks terminated by zero.
            while ($offset < $end) {
                $length = ord($bytes[$offset++]);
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
