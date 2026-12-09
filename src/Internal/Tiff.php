<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class Tiff
{
    private const MAX_DIRECTORIES = 65536;

    public static function probe(string $bytes): ImageInfo
    {
        $littleEndian = $bytes[0] === 'I';
        $short = $littleEndian ? 'v' : 'n';
        $long = $littleEndian ? 'V' : 'N';
        $offset = unpack($long, str_pad(substr($bytes, 4, 4), 4, "\0"))[1];
        $length = strlen($bytes);
        $visited = [];
        $pages = 0;
        $fields = [256 => null, 257 => null, 258 => null];

        while ($offset > 0 && $offset <= $length - 2 && !isset($visited[$offset]) && $pages < self::MAX_DIRECTORIES) {
            $visited[$offset] = true;
            ++$pages;
            $entries = unpack($short, $bytes, $offset)[1];
            $start = $offset + 2;
            if ($pages === 1) {
                $entry = $start;
                for ($i = 0; $i < $entries && $entry <= $length - 12; ++$i, $entry += 12) {
                    $tag = unpack($short, $bytes, $entry)[1];
                    if (array_key_exists($tag, $fields)) {
                        $fields[$tag] = self::firstValue($bytes, $entry, $short, $long);
                    }
                }
            }
            // Later directories contribute only to the page count.
            $tableSize = $entries * 12;
            if ($tableSize > $length - $start - 4) {
                break;
            }
            $offset = unpack($long, $bytes, $start + $tableSize)[1];
        }
        return new ImageInfo(ImageFormat::Tiff, $fields[256], $fields[257], $fields[258], HeaderValues::positive($pages));
    }

    private static function firstValue(string $bytes, int $entry, string $short, string $long): ?int
    {
        $type = unpack($short, $bytes, $entry + 2)[1];
        $count = unpack($long, $bytes, $entry + 4)[1];
        if (($type !== 3 && $type !== 4) || $count === 0) {
            return null;
        }

        $size = $type === 3 ? 2 : 4;
        $value = $entry + 8;
        // On 32-bit PHP a negative unpacked count represents a large unsigned count.
        if ($count < 0 || $count > intdiv(4, $size)) {
            $value = unpack($long, $bytes, $value)[1];
            if ($value < 0 || $value > strlen($bytes) - $size) {
                return null;
            }
        }
        return HeaderValues::positive(unpack($type === 3 ? $short : $long, $bytes, $value)[1]);
    }
}
