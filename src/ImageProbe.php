<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss;

use Amp\ByteStream\ReadableStream;
use Amp\Cancellation;
use Amp\Future;
use Aspose\Imaging\Foss\Internal\AsyncInput;
use Aspose\Imaging\Foss\Internal\Dicom;
use Aspose\Imaging\Foss\Internal\DjVu;
use Aspose\Imaging\Foss\Internal\FixedHeaders;
use Aspose\Imaging\Foss\Internal\Gif;
use Aspose\Imaging\Foss\Internal\Heif;
use Aspose\Imaging\Foss\Internal\Jpeg;
use Aspose\Imaging\Foss\Internal\Png;
use Aspose\Imaging\Foss\Internal\ProbeInput;
use Aspose\Imaging\Foss\Internal\Tiff;
use Aspose\Imaging\Foss\Internal\WebP;

use function Amp\async;
use function Amp\File\openFile;

final class ImageProbe
{
    public static function detectFormat(string $bytes): ImageFormat
    {
        $header = substr($bytes, 0, ProbeInput::SIGNATURE_LENGTH);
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
        return self::probeInput(ProbeInput::fromBytes($bytes));
    }

    /** @param resource $stream */
    public static function detectFormatStream($stream): ImageFormat
    {
        ProbeInput::prepare($stream);
        return self::detectFormat(ProbeInput::readFully($stream, ProbeInput::SIGNATURE_LENGTH));
    }

    public static function detectFormatFile(string $path): ImageFormat
    {
        $stream = self::openFile($path);
        try {
            return self::detectFormatStream($stream);
        } finally {
            fclose($stream);
        }
    }

    public static function probeFile(string $path): ImageInfo
    {
        $stream = self::openFile($path);
        try {
            return self::probeStream($stream);
        } finally {
            fclose($stream);
        }
    }

    /** @param resource $stream */
    public static function probeStream($stream): ImageInfo
    {
        $seekable = ProbeInput::prepare($stream);
        $header = ProbeInput::readFully($stream, ProbeInput::SIGNATURE_LENGTH);
        if (strlen($header) < ProbeInput::SIGNATURE_LENGTH) {
            return self::probe($header);
        }
        if ($seekable) {
            return self::probeInput(ProbeInput::fromStream($stream, $header));
        }

        // A forward-only source may contain offsets pointing back to earlier data.
        $copy = fopen('php://temp', 'w+b');
        if ($copy === false) {
            throw new \RuntimeException('Could not create temporary image stream.');
        }
        try {
            $chunk = $header;
            do {
                if (fwrite($copy, $chunk) !== strlen($chunk)) {
                    throw new \RuntimeException('Could not buffer image stream.');
                }
                $chunk = ProbeInput::readFully($stream, 65536);
            } while ($chunk !== '');
            return self::probeInput(ProbeInput::fromStream($copy, $header));
        } finally {
            fclose($copy);
        }
    }

    /** @return Future<ImageInfo> */
    public static function probeAsync(ReadableStream $stream, ?Cancellation $cancellation = null): Future
    {
        return async(AsyncInput::probe(...), $stream, $cancellation, self::probeInput(...));
    }

    /** @return Future<ImageInfo> */
    public static function probeFileAsync(string $path, ?Cancellation $cancellation = null): Future
    {
        return async(static function () use ($path, $cancellation): ImageInfo {
            $cancellation?->throwIfRequested();
            $file = openFile($path, 'r');
            try {
                $info = AsyncInput::probe($file, $cancellation, self::probeInput(...));
            } finally {
                $file->close();
            }
            $cancellation?->throwIfRequested();
            return $info;
        });
    }

    /** @return resource */
    private static function openFile(string $path)
    {
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            throw new \RuntimeException("Could not open image file: $path");
        }
        return $stream;
    }

    private static function probeInput(ProbeInput $input): ImageInfo
    {
        $header = $input->read(0, ProbeInput::SIGNATURE_LENGTH);
        $format = self::detectFormat($header);
        return match ($format) {
            ImageFormat::Avif, ImageFormat::Heic => Heif::probe($input, $format),
            ImageFormat::Jpeg => Jpeg::probe($input),
            ImageFormat::Png => Png::probe($input),
            ImageFormat::Gif => Gif::probe($input),
            ImageFormat::WebP => WebP::probe($input),
            ImageFormat::Tiff => Tiff::probe($input),
            ImageFormat::Dicom => Dicom::probe($input),
            ImageFormat::DjVu => DjVu::probe($input),
            ImageFormat::Bmp => FixedHeaders::bmp($header),
            ImageFormat::Ico => FixedHeaders::ico($header),
            ImageFormat::Psd => FixedHeaders::psd($header),
            ImageFormat::Emf => FixedHeaders::emf($header),
            ImageFormat::Wmf => FixedHeaders::wmf($header),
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
