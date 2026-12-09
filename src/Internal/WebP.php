<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class WebP
{
    public static function probe(ProbeInput $input): ImageInfo
    {
        $size = $input->length();
        $frames = 1;
        switch ($input->read(12, 4)) {
            case 'VP8 ':
                if ($size < 30 || $input->read(23, 3) !== "\x9d\x01\x2a") {
                    return new ImageInfo(ImageFormat::WebP);
                }
                $fields = unpack('vwidth/vheight', $input->read(26, 4));
                $width = $fields['width'] & 0x3fff;
                $height = $fields['height'] & 0x3fff;
                break;
            case 'VP8L':
                if ($size < 25 || $input->read(20, 1) !== "\x2f") {
                    return new ImageInfo(ImageFormat::WebP);
                }
                $packed = unpack('Vdimensions', $input->read(21, 4))['dimensions'];
                $width = 1 + ($packed & 0x3fff);
                $height = 1 + (($packed >> 14) & 0x3fff);
                break;
            case 'VP8X':
                if ($size < 30) {
                    return new ImageInfo(ImageFormat::WebP);
                }
                $width = 1 + self::uint24($input, 24);
                $height = 1 + self::uint24($input, 27);
                if ((ord($input->read(20, 1)) & 2) !== 0) {
                    $frames = self::animationFrames($input);
                }
                break;
            default:
                return new ImageInfo(ImageFormat::WebP);
        }
        return new ImageInfo(ImageFormat::WebP, $width ?: null, $height ?: null, frameCount: $frames);
    }

    private static function uint24(ProbeInput $input, int $offset): int
    {
        $bytes = $input->read($offset, 3);
        return ord($bytes[0]) | (ord($bytes[1]) << 8) | (ord($bytes[2]) << 16);
    }

    private static function animationFrames(ProbeInput $input): ?int
    {
        $riffSize = unpack('Vlength', $input->read(4, 4))['length'];
        if ($riffSize < 0 || $riffSize > $input->length() - 8) {
            return null;
        }
        $end = 8 + $riffSize;
        $extendedSize = unpack('Vlength', $input->read(16, 4))['length'];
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
            $type = $input->read($offset, 4);
            $length = unpack('Vlength', $input->read($offset + 4, 4))['length'];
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
