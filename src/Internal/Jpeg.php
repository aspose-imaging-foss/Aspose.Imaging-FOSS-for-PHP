<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class Jpeg
{
    public static function probe(ProbeInput $input): ImageInfo
    {
        $size = $input->length();
        $offset = 2; // The SOI marker was already recognized.
        while ($offset < $size) {
            if ($input->read($offset, 1) !== "\xff") {
                $chunk = $input->read($offset, min(8192, $size - $offset));
                $prefix = strpos($chunk, "\xff");
                $offset += $prefix === false ? strlen($chunk) : $prefix;
                continue;
            }
            do {
                ++$offset;
            } while ($offset < $size && $input->read($offset, 1) === "\xff");
            if ($offset === $size) {
                break;
            }
            $marker = ord($input->read($offset++, 1));
            if ($marker === 0x01 || ($marker >= 0xd0 && $marker <= 0xd9)) {
                continue;
            }
            if ($size - $offset < 2 || $marker === 0xda) {
                break;
            }
            $length = unpack('nlength', $input->read($offset, 2))['length'];
            if ($length < 2) {
                break;
            }
            if ($marker >= 0xc0 && $marker <= 0xcf && !in_array($marker, [0xc4, 0xc8, 0xcc], true)) {
                // The reference needs only the precision and dimensions from the first SOF.
                if ($size - $offset < 7) {
                    break;
                }
                $fields = unpack('Cprecision/nheight/nwidth', $input->read($offset + 2, 5));
                return new ImageInfo(ImageFormat::Jpeg, $fields['width'] ?: null,
                    $fields['height'] ?: null, $fields['precision'] ?: null, 1);
            }
            if ($length > $size - $offset) {
                break;
            }
            $offset += $length; // The length includes its own two bytes.
        }
        return new ImageInfo(ImageFormat::Jpeg);
    }
}
