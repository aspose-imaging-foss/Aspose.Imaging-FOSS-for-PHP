<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class Tiff
{
    private const MAX_DIRECTORIES = 65536;

    public static function probe(ProbeInput $input): ImageInfo
    {
        $littleEndian = $input->read(0, 1) === 'I';
        $short = $littleEndian ? 'v' : 'n';
        $long = $littleEndian ? 'V' : 'N';
        $offset = unpack($long, str_pad($input->read(4, 4), 4, "\0"))[1];
        $length = $input->length();
        $visited = [];
        $pages = 0;
        $fields = [256 => null, 257 => null, 258 => null];

        while ($offset > 0 && $offset <= $length - 2 && !isset($visited[$offset]) && $pages < self::MAX_DIRECTORIES) {
            $visited[$offset] = true;
            ++$pages;
            $entries = unpack($short, $input->read($offset, 2))[1];
            $start = $offset + 2;
            if ($pages === 1) {
                $entry = $start;
                for ($i = 0; $i < $entries && $entry <= $length - 12; ++$i, $entry += 12) {
                    $tag = unpack($short, $input->read($entry, 2))[1];
                    if (array_key_exists($tag, $fields)) {
                        $fields[$tag] = self::firstValue($input, $entry, $short, $long);
                    }
                }
            }
            // Later directories contribute only to the page count.
            $tableSize = $entries * 12;
            if ($tableSize > $length - $start - 4) {
                break;
            }
            $offset = unpack($long, $input->read($start + $tableSize, 4))[1];
        }
        return new ImageInfo(ImageFormat::Tiff, $fields[256], $fields[257], $fields[258], HeaderValues::positive($pages));
    }

    private static function firstValue(ProbeInput $input, int $entry, string $short, string $long): ?int
    {
        $type = unpack($short, $input->read($entry + 2, 2))[1];
        $count = unpack($long, $input->read($entry + 4, 4))[1];
        if (($type !== 3 && $type !== 4) || $count === 0) {
            return null;
        }

        $size = $type === 3 ? 2 : 4;
        $value = $entry + 8;
        // On 32-bit PHP a negative unpacked count represents a large unsigned count.
        if ($count < 0 || $count > intdiv(4, $size)) {
            $value = unpack($long, $input->read($value, 4))[1];
            if ($value < 0 || $value > $input->length() - $size) {
                return null;
            }
        }
        return HeaderValues::positive(unpack($type === 3 ? $short : $long, $input->read($value, $size))[1]);
    }
}
