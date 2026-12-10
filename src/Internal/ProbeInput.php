<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

use Amp\Cancellation;
use Amp\File\File;
use Amp\File\Whence;
use InvalidArgumentException;
use RuntimeException;
use function Amp\delay;

/** @internal Random access to a byte string or a seekable stream with a cached signature. */
final class ProbeInput
{
    public const SIGNATURE_LENGTH = 132;

    private int $readCount = 0;

    private function __construct(
        private readonly string $prefix,
        private ?int $size,
        private readonly mixed $stream = null,
        private readonly ?Cancellation $cancellation = null,
    ) {
    }

    public static function fromBytes(string $bytes, ?Cancellation $cancellation = null): self
    {
        return new self($bytes, strlen($bytes), cancellation: $cancellation);
    }

    public static function fromStream($stream, string $prefix, ?Cancellation $cancellation = null): self
    {
        return new self($prefix, null, $stream, $cancellation);
    }

    public function length(): int
    {
        if ($this->size === null) {
            if ($this->stream instanceof File) {
                $this->cancellation?->throwIfRequested();
                $length = $this->stream->seek(0, Whence::End);
            } elseif (fseek($this->stream, 0, SEEK_END) === 0) {
                $length = ftell($this->stream);
            } else {
                // Some wrappers support absolute seeks and supply their length through stream_stat.
                $stat = fstat($this->stream);
                $length = $stat['size'] ?? false;
            }
            if (!is_int($length) || $length < strlen($this->prefix)) {
                throw new RuntimeException('Could not determine image stream length.');
            }
            $this->size = $length;
        }
        return $this->size;
    }

    /** Start a new operation. A forward-only stream starts at its current position. */
    public static function prepare($stream): bool
    {
        if (!is_resource($stream) || get_resource_type($stream) !== 'stream') {
            throw new InvalidArgumentException('Expected an open PHP stream resource.');
        }
        $meta = stream_get_meta_data($stream);
        if (!str_contains($meta['mode'], 'r') && !str_contains($meta['mode'], '+')) {
            throw new InvalidArgumentException('Expected a readable image stream.');
        }
        // PHP reports user-space wrappers as seekable even when they omit stream_seek.
        $seekable = $meta['seekable'] && (($meta['wrapper_type'] ?? null) !== 'user-space'
            || is_callable([$meta['wrapper_data'], 'stream_seek']));
        if ($seekable && fseek($stream, 0) !== 0) {
            throw new RuntimeException('Could not rewind image stream.');
        }
        return $seekable;
    }

    public static function readFully($stream, int $length): string
    {
        $bytes = '';
        while (strlen($bytes) < $length) {
            $chunk = fread($stream, $length - strlen($bytes));
            if ($chunk === false) {
                throw new RuntimeException('Could not read image stream.');
            }
            if ($chunk === '') {
                if (!feof($stream) || (stream_get_meta_data($stream)['timed_out'] ?? false)) {
                    throw new RuntimeException('Image stream stopped before EOF.');
                }
                break;
            }
            $bytes .= $chunk;
        }
        return $bytes;
    }

    public function read(int $offset, int $length): string
    {
        if ($this->cancellation !== null) {
            $this->cancellation->throwIfRequested();
            if (++$this->readCount % 256 === 0) {
                delay(0, cancellation: $this->cancellation);
            }
        }
        if ($this->stream === null || $length <= strlen($this->prefix) - $offset) {
            return substr($this->prefix, $offset, $length);
        }
        $length = min($length, $this->length() - $offset);
        if ($length <= 0) {
            return '';
        }
        if ($this->stream instanceof File) {
            if ($this->stream->tell() !== $offset) {
                $this->stream->seek($offset);
            }
            $bytes = AsyncInput::readFully($this->stream, $length, $this->cancellation);
        } else {
            if (ftell($this->stream) !== $offset && fseek($this->stream, $offset) !== 0) {
                throw new RuntimeException('Could not seek to image metadata.');
            }
            $bytes = self::readFully($this->stream, $length);
        }
        if (strlen($bytes) !== $length) {
            throw new RuntimeException('Image stream ended before its reported length.');
        }
        return $bytes;
    }
}
