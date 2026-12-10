<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Amp\ByteStream\ReadableStream;
use Amp\Cancellation;
use Amp\File\File;
use Aspose\Imaging\Foss\ImageInfo;
use Closure;
use function Amp\delay;
use function Amp\File\createDirectory;
use function Amp\File\deleteDirectory;
use function Amp\File\deleteFile;
use function Amp\File\openFile;

/** @internal */
final class AsyncInput
{
    private const MEMORY_LIMIT = 2 * 1024 * 1024;

    /** @param Closure(ProbeInput): ImageInfo $parse */
    public static function probe(ReadableStream $stream, ?Cancellation $cancellation, Closure $parse): ImageInfo
    {
        $cancellation?->throwIfRequested();
        if ($stream instanceof File && $stream->isSeekable()) {
            $input = self::fileInput($stream, $cancellation);
            $info = $parse($input);
        } else {
            $info = self::probeForward($stream, $cancellation, $parse);
        }
        $cancellation?->throwIfRequested();
        return $info;
    }

    private static function fileInput(File $file, ?Cancellation $cancellation): ProbeInput
    {
        $cancellation?->throwIfRequested();
        $file->seek(0);
        $header = self::readFully($file, ProbeInput::SIGNATURE_LENGTH, $cancellation);
        if (strlen($header) < ProbeInput::SIGNATURE_LENGTH) {
            return ProbeInput::fromBytes($header, $cancellation);
        }
        return ProbeInput::fromStream($file, $header, $cancellation);
    }

    public static function readFully(File $file, int $length, ?Cancellation $cancellation): string
    {
        $bytes = '';
        while (strlen($bytes) < $length) {
            $cancellation?->throwIfRequested();
            $chunk = $file->read($cancellation, $length - strlen($bytes));
            $cancellation?->throwIfRequested();
            if ($chunk === null) {
                break;
            }
            if ($chunk === '') {
                delay(0, cancellation: $cancellation);
            }
            $bytes .= $chunk;
        }
        return $bytes;
    }

    private static function probeForward(ReadableStream $stream, ?Cancellation $cancellation, Closure $parse): ImageInfo
    {
        $bytes = '';
        $copy = null;
        $directory = null;
        $chunks = 0;
        try {
            while (($chunk = $stream->read($cancellation)) !== null) {
                $cancellation?->throwIfRequested();
                // Streams backed by memory may produce many chunks without yielding.
                if (++$chunks % 256 === 0 || $chunk === '') {
                    delay(0, cancellation: $cancellation);
                }
                if ($copy === null && strlen($chunk) <= self::MEMORY_LIMIT - strlen($bytes)) {
                    $bytes .= $chunk;
                    continue;
                }
                if ($copy === null) {
                    $path = sys_get_temp_dir() . '/imaging-' . bin2hex(random_bytes(16));
                    createDirectory($path, 0700);
                    $directory = $path;
                    $copy = openFile($directory . '/input', 'x+b');
                    if ($bytes !== '') {
                        $copy->write($bytes);
                        $bytes = '';
                    }
                }
                // Bound the size of individual requests to the filesystem worker.
                for ($offset = 0; $offset < strlen($chunk); $offset += 65536) {
                    $cancellation?->throwIfRequested();
                    $copy->write(substr($chunk, $offset, 65536));
                }
            }
            $cancellation?->throwIfRequested();
            $input = $copy === null ? ProbeInput::fromBytes($bytes, $cancellation) : self::fileInput($copy, $cancellation);
            return $parse($input);
        } finally {
            if ($directory !== null) {
                try {
                    if ($copy !== null) {
                        try {
                            $copy->close();
                        } finally {
                            deleteFile($directory . '/input');
                        }
                    }
                } finally {
                    deleteDirectory($directory);
                }
            }
        }
    }
}
