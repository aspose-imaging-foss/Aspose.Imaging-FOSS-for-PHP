<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

/** @internal */
final class Dicom
{
    private const IMPLICIT_LITTLE_ENDIAN = '1.2.840.10008.1.2';
    private const EXPLICIT_BIG_ENDIAN = '1.2.840.10008.1.2.2';
    private const LONG_VRS = ['OB', 'OW', 'OF', 'OD', 'OL', 'SQ', 'UC', 'UR', 'UT', 'UN'];
    private const MAX_ELEMENTS = 100000;

    public static function probe(ProbeInput $input): ImageInfo
    {
        $length = $input->length();
        $offset = 132;
        $syntax = null;

        // Group 0002 always uses Explicit VR Little Endian.
        while ($offset <= $length - 4 && $input->read($offset, 2) === "\x02\x00") {
            $element = unpack('v', $input->read($offset + 2, 2))[1];
            $offset += 4;
            $size = self::valueLength($input, $offset, false, false);
            if ($size === null) {
                return new ImageInfo(ImageFormat::Dicom);
            }
            if ($element === 0x0010) {
                if ($size > 64) {
                    return new ImageInfo(ImageFormat::Dicom);
                }
                $syntax = rtrim($input->read($offset, $size), "\0 ");
            }
            $offset += $size;
        }

        $implicit = $syntax === self::IMPLICIT_LITTLE_ENDIAN;
        $bigEndian = $syntax === self::EXPLICIT_BIG_ENDIAN;
        $short = $bigEndian ? 'n' : 'v';
        $rows = $columns = $bits = null;
        for ($i = 0; $i < self::MAX_ELEMENTS && $offset <= $length - 4; ++$i) {
            [1 => $group, 2 => $element] = unpack($short . '2', $input->read($offset, 4));
            if ($group === 0x7fe0 && $element === 0x0010) {
                break;
            }
            $offset += 4;
            $size = self::valueLength($input, $offset, $implicit, $bigEndian);
            if ($size === null) {
                break;
            }
            if ($group === 0x0028 && $size === 2) {
                switch ($element) {
                    case 0x0010:
                        $rows = unpack($short, $input->read($offset, 2))[1];
                        break;
                    case 0x0011:
                        $columns = unpack($short, $input->read($offset, 2))[1];
                        break;
                    case 0x0100:
                        $bits = unpack($short, $input->read($offset, 2))[1];
                        break;
                }
                if ($rows !== null && $columns !== null && $bits !== null) {
                    break;
                }
            }
            $offset += $size;
        }
        return new ImageInfo(ImageFormat::Dicom, HeaderValues::positive($columns ?? 0),
            HeaderValues::positive($rows ?? 0), HeaderValues::positive($bits ?? 0));
    }

    // Consume the VR and length fields. Only defined, fully available values can be skipped or read.
    private static function valueLength(ProbeInput $input, int &$offset, bool $implicit, bool $bigEndian): ?int
    {
        $length = $input->length();
        if ($offset > $length - 4) {
            return null;
        }
        if ($implicit) {
            $size = unpack($bigEndian ? 'N' : 'V', $input->read($offset, 4))[1];
            $offset += 4;
        } elseif (in_array($input->read($offset, 2), self::LONG_VRS, true)) {
            if ($offset > $length - 8) {
                return null;
            }
            $size = unpack($bigEndian ? 'N' : 'V', $input->read($offset + 4, 4))[1];
            $offset += 8;
        } else {
            $size = unpack($bigEndian ? 'n' : 'v', $input->read($offset + 2, 2))[1];
            $offset += 4;
        }
        return $size >= 0 && $size !== 0xffffffff && $size <= $length - $offset ? $size : null;
    }
}
