<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class WebP
{
    public static function probe(string $bytes): ImageInfo
    {
        $size = strlen($bytes);
        $frames = 1;
        switch (substr($bytes, 12, 4)) {
            case 'VP8 ':
                if ($size < 30 || substr($bytes, 23, 3) !== "\x9d\x01\x2a") {
                    return new ImageInfo(ImageFormat::WebP);
                }
                $fields = unpack('vwidth/vheight', $bytes, 26);
                $width = $fields['width'] & 0x3fff;
                $height = $fields['height'] & 0x3fff;
                break;
            case 'VP8L':
                if ($size < 25 || $bytes[20] !== "\x2f") {
                    return new ImageInfo(ImageFormat::WebP);
                }
                $packed = unpack('Vdimensions', $bytes, 21)['dimensions'];
                $width = 1 + ($packed & 0x3fff);
                $height = 1 + (($packed >> 14) & 0x3fff);
                break;
            case 'VP8X':
                if ($size < 30) {
                    return new ImageInfo(ImageFormat::WebP);
                }
                $width = 1 + self::uint24($bytes, 24);
                $height = 1 + self::uint24($bytes, 27);
                if ((ord($bytes[20]) & 2) !== 0) {
                    $frames = self::animationFrames($bytes);
                }
                break;
            default:
                return new ImageInfo(ImageFormat::WebP);
        }
        return new ImageInfo(ImageFormat::WebP, $width ?: null, $height ?: null, frameCount: $frames);
    }

    private static function uint24(string $bytes, int $offset): int
    {
        return ord($bytes[$offset]) | (ord($bytes[$offset + 1]) << 8) | (ord($bytes[$offset + 2]) << 16);
    }

    private static function animationFrames(string $bytes): ?int
    {
        $riffSize = unpack('Vlength', $bytes, 4)['length'];
        if ($riffSize < 0 || $riffSize > strlen($bytes) - 8) {
            return null;
        }
        $end = 8 + $riffSize;
        $extendedSize = unpack('Vlength', $bytes, 16)['length'];
        if ($extendedSize < 10 || $extendedSize > $end - 20 - ($extendedSize & 1)) {
            return null;
        }
        $offset = 20 + $extendedSize + ($extendedSize & 1);
        $hasAnim = false;
        $frames = 0;
        while ($offset < $end) {
            if ($end - $offset < 8) {
                return null;
            }
            $type = substr($bytes, $offset, 4);
            $length = unpack('Vlength', $bytes, $offset + 4)['length'];
            // Check payload and RIFF padding against the declared boundary before advancing.
            if ($length < 0 || $length > $end - $offset - 8 - ($length & 1)) {
                return null;
            }
            if ($type === 'ANIM') {
                if ($hasAnim || $length !== 6) {
                    return null;
                }
                $hasAnim = true;
            } elseif ($type === 'ANMF') {
                if (!$hasAnim || $length < 24) {
                    return null;
                }
                ++$frames;
            }
            $offset += 8 + $length + ($length & 1);
        }
        return $frames ?: null;
    }
}
