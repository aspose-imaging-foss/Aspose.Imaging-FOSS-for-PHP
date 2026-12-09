<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss;

use Aspose\Imaging\Foss\Internal\Dicom;
use Aspose\Imaging\Foss\Internal\DjVu;
use Aspose\Imaging\Foss\Internal\FixedHeaders;
use Aspose\Imaging\Foss\Internal\Gif;
use Aspose\Imaging\Foss\Internal\Heif;
use Aspose\Imaging\Foss\Internal\Jpeg;
use Aspose\Imaging\Foss\Internal\Png;
use Aspose\Imaging\Foss\Internal\Tiff;
use Aspose\Imaging\Foss\Internal\WebP;

final class ImageProbe
{
    private const SIGNATURE_LENGTH = 132;

    public static function detectFormat(string $bytes): ImageFormat
    {
        $header = substr($bytes, 0, self::SIGNATURE_LENGTH);
        $length = strlen($header);

        // Keep the reference handler order for files that match more than one signature.
        if (str_starts_with($header, "\x89PNG\r\n\x1a\n")) {
            return ImageFormat::Png;
        }
        if (str_starts_with($header, "\xff\xd8\xff")) {
            return ImageFormat::Jpeg;
        }
        if (str_starts_with($header, 'GIF87a') || str_starts_with($header, 'GIF89a')) {
            return ImageFormat::Gif;
        }
        if ($length >= 18 && str_starts_with($header, 'BM')) {
            $dib = unpack('Vsize', $header, 14)['size'];
            if ($dib === 12 || ($dib >= 16 && $dib <= 64) || $dib === 108 || $dib === 124) {
                return ImageFormat::Bmp;
            }
        }
        if (str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WEBP') {
            return ImageFormat::WebP;
        }
        if (str_starts_with($header, "\0\0\x01\0")) {
            return ImageFormat::Ico;
        }
        if (str_starts_with($header, "II*\0") || str_starts_with($header, "MM\0*")) {
            return ImageFormat::Tiff;
        }
        if (str_starts_with($header, '8BPS')) {
            return ImageFormat::Psd;
        }
        if (str_starts_with($header, "\x01\0\0\0") && substr($header, 40, 4) === ' EMF') {
            return ImageFormat::Emf;
        }
        if ($length >= 6) {
            $standardWmf = ($header[0] === "\x01" || $header[0] === "\x02")
                && substr($header, 1, 4) === "\0\x09\0\0"
                && ($header[5] === "\x01" || $header[5] === "\x03");
            if ($standardWmf || str_starts_with($header, "\x9a\xc6\xcd\xd7")) {
                return ImageFormat::Wmf;
            }
        }
        if (substr($header, 128, 4) === 'DICM') {
            return ImageFormat::Dicom;
        }
        if (str_starts_with($header, 'AT&TFORM')) {
            return ImageFormat::DjVu;
        }
        return self::fileType($header);
    }

    public static function probe(string $bytes): ImageInfo
    {
        $format = self::detectFormat($bytes);
        return match ($format) {
            ImageFormat::Avif, ImageFormat::Heic => Heif::probe($bytes, $format),
            ImageFormat::Jpeg => Jpeg::probe($bytes),
            ImageFormat::Png => Png::probe($bytes),
            ImageFormat::Gif => Gif::probe($bytes),
            ImageFormat::WebP => WebP::probe($bytes),
            ImageFormat::Tiff => Tiff::probe($bytes),
            ImageFormat::Dicom => Dicom::probe($bytes),
            ImageFormat::DjVu => DjVu::probe($bytes),
            ImageFormat::Bmp => FixedHeaders::bmp($bytes),
            ImageFormat::Ico => FixedHeaders::ico($bytes),
            ImageFormat::Psd => FixedHeaders::psd($bytes),
            ImageFormat::Emf => FixedHeaders::emf($bytes),
            ImageFormat::Wmf => FixedHeaders::wmf($bytes),
            default => new ImageInfo($format),
        };
    }

    private static function fileType(string $header): ImageFormat
    {
        if (strlen($header) < 12 || substr($header, 4, 4) !== 'ftyp') {
            return ImageFormat::Unknown;
        }
        $major = substr($header, 8, 4);
        if (in_array($major, ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'hevm', 'hevs'], true)) {
            return ImageFormat::Heic;
        }
        if ($major === 'avif' || $major === 'avis') {
            return ImageFormat::Avif;
        }
        $end = strlen($header);
        $size = unpack('Nsize', $header)['size'];
        if ($size > 0 && $size < $end) {
            $end = $size;
        }
        for ($offset = 16; $offset + 4 <= $end; $offset += 4) {
            $brand = substr($header, $offset, 4);
            if ($brand === 'avif' || $brand === 'avis') {
                return ImageFormat::Avif;
            }
        }
        return ($major === 'mif1' || $major === 'mif2') ? ImageFormat::Heic : ImageFormat::Unknown;
    }
}
