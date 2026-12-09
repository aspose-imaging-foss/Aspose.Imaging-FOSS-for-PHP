<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal Readers receive bytes that already matched the corresponding signature. */
final class FixedHeaders
{
    public static function bmp(string $bytes): ImageInfo
    {
        if (ord($bytes[14]) === 12) {
            if (strlen($bytes) < 26) {
                return new ImageInfo(ImageFormat::Bmp);
            }
            $fields = unpack('vwidth/vheight/x2/vdepth', $bytes, 18);
            $width = $fields['width'];
            $height = $fields['height'];
        } else {
            if (strlen($bytes) < 30) {
                return new ImageInfo(ImageFormat::Bmp);
            }
            $fields = unpack('Vwidth/Vheight/x2/vdepth', $bytes, 18);
            $width = self::signed32($fields['width']);
            $height = abs(self::signed32($fields['height']));
        }

        return new ImageInfo(ImageFormat::Bmp, self::positive($width), self::positive($height),
            self::positive($fields['depth']), 1);
    }

    public static function ico(string $bytes): ImageInfo
    {
        if (strlen($bytes) < 14) {
            return new ImageInfo(ImageFormat::Ico);
        }
        $fields = unpack('vcount/Cwidth/Cheight/x4/vdepth', $bytes, 4);
        if ($fields['count'] === 0) {
            return new ImageInfo(ImageFormat::Ico);
        }

        return new ImageInfo(ImageFormat::Ico, $fields['width'] ?: 256, $fields['height'] ?: 256,
            self::positive($fields['depth']), $fields['count']);
    }

    public static function psd(string $bytes): ImageInfo
    {
        if (strlen($bytes) < 24) {
            return new ImageInfo(ImageFormat::Psd);
        }
        $fields = unpack('Nheight/Nwidth/ndepth', $bytes, 14);
        return new ImageInfo(ImageFormat::Psd, self::positive($fields['width']), self::positive($fields['height']),
            self::positive($fields['depth']), 1);
    }

    public static function emf(string $bytes): ImageInfo
    {
        $bounds = unpack('Vleft/Vtop/Vright/Vbottom', $bytes, 8);
        // Device bounds include the pixels at both endpoints.
        $width = self::signed32($bounds['right']) - self::signed32($bounds['left']) + 1;
        $height = self::signed32($bounds['bottom']) - self::signed32($bounds['top']) + 1;
        return new ImageInfo(ImageFormat::Emf, self::positive($width), self::positive($height), frameCount: 1);
    }

    public static function wmf(string $bytes): ImageInfo
    {
        if (strlen($bytes) < 16 || !str_starts_with($bytes, "\x9a\xc6\xcd\xd7")) {
            return new ImageInfo(ImageFormat::Wmf);
        }
        $bounds = unpack('vleft/vtop/vright/vbottom/vinch', $bytes, 6);
        if ($bounds['inch'] === 0) {
            return new ImageInfo(ImageFormat::Wmf);
        }

        $width = abs(self::signed16($bounds['right']) - self::signed16($bounds['left']));
        $height = abs(self::signed16($bounds['bottom']) - self::signed16($bounds['top']));
        return new ImageInfo(ImageFormat::Wmf,
            self::positive(intdiv($width * 96, $bounds['inch'])),
            self::positive(intdiv($height * 96, $bounds['inch'])),
            frameCount: 1);
    }

    private static function signed16(int $value): int
    {
        return $value > 0x7fff ? $value - 0x10000 : $value;
    }

    private static function signed32(int $value): int
    {
        // On a 32-bit PHP build unpack() already represents the upper half as negative.
        return $value > 0x7fffffff ? $value - 0x100000000 : $value;
    }

    private static function positive(int|float $value): ?int
    {
        // On 32-bit PHP a difference of two coordinates can overflow into a float.
        return $value > 0 && $value <= 0x7fffffff ? (int) $value : null;
    }
}
