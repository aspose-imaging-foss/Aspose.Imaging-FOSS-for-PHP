<?php

declare(strict_types=1);

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;
use Aspose\Imaging\Foss\ImageProbe;

require __DIR__ . '/probe_assertions.php';

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function expectError(callable $operation, string $class): Throwable
{
    try {
        $operation();
    } catch (Throwable $error) {
        if ($error instanceof $class) {
            return $error;
        }
        throw $error;
    }
    throw new RuntimeException("Expected $class.");
}

// PHP user-space wrappers can return short reads and throw their own exceptions.
class ShortInput
{
    public $context;
    public string $bytes = '';
    public int $maxRead = 3;
    public int $position = 0;
    private bool $started = false;
    public ?Throwable $error = null;
    public ?int $failAt = null;

    public function stream_open($path, $mode, $options, &$openedPath): bool
    {
        return true;
    }

    public function stream_read(int $count): string
    {
        $this->started = true;
        if ($this->failAt !== null && $this->position >= $this->failAt) {
            if ($this->error !== null) {
                throw $this->error;
            }
            return '';
        }
        $data = substr($this->bytes, $this->position, min($this->maxRead, $count));
        $this->position += strlen($data);
        return $data;
    }

    public function stream_eof(): bool
    {
        return $this->started && $this->position >= strlen($this->bytes);
    }
}

class SparseInput extends ShortInput
{
    public int $tailOffset = 0;
    public string $tail = '';
    public bool $failSeek = false;
    public bool $supportsSeekEnd = true;
    public bool $prematureEof = false;

    public int $bytesRead = 0;

    public function stream_stat(): array
    {
        return ['size' => $this->tailOffset + strlen($this->tail)];
    }

    public function stream_seek(int $offset, int $whence): bool
    {
        if ($whence === SEEK_END && !$this->supportsSeekEnd) {
            return false;
        }
        $target = match ($whence) {
            SEEK_CUR => $this->position + $offset,
            SEEK_END => $this->tailOffset + strlen($this->tail) + $offset,
            default => $offset,
        };
        if ($target < 0 || ($this->failSeek && $target >= $this->tailOffset && $whence !== SEEK_END)) {
            return false;
        }
        $this->position = $target;
        return true;
    }

    public function stream_tell(): int
    {
        return $this->position;
    }

    public function stream_read(int $count): string
    {
        if ($this->position < strlen($this->bytes)) {
            $data = parent::stream_read($count);
        } else {
            check($this->position >= $this->tailOffset, 'Read inside skipped PNG payload.');
            if ($this->error !== null) {
                throw $this->error;
            }
            if ($this->prematureEof) {
                return '';
            }
            $data = substr($this->tail, $this->position - $this->tailOffset, min($this->maxRead, $count));
            $this->position += strlen($data);
        }
        $this->bytesRead += strlen($data);
        return $data;
    }

    public function stream_eof(): bool
    {
        return ($this->prematureEof && $this->position >= $this->tailOffset)
            || $this->position >= $this->tailOffset + strlen($this->tail);
    }
}

stream_wrapper_register('shortimage', ShortInput::class);
stream_wrapper_register('sparseimage', SparseInput::class);
$png = str_pad("\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NNC', 20, 15, 8), 33, "\0");
$tail = pack('N', 8) . 'acTL' . pack('NNN', 3, 0, 0);
$expected = new ImageInfo(ImageFormat::Png, 20, 15, 8, 3);
$data = $png . pack('N', 150) . 'tEXt' . str_repeat('x', 154) . $tail;
foreach (['detectFormatStream', 'probeStream'] as $method) {
    $stream = fopen('shortimage://input', 'rb');
    $wrapper = stream_get_meta_data($stream)['wrapper_data'];
    $wrapper->bytes = 'abc' . $data;
    check(fread($stream, 3) === 'abc', 'Could not advance test stream.');
    $result = ImageProbe::$method($stream);
    if ($method === 'detectFormatStream') {
        check($result === ImageFormat::Png, 'Forward-only detection failed.');
        check(fread($stream, 1) === $data[132], 'Detection consumed past the signature.');
    } else {
        check($result == $expected && feof($stream), 'Forward-only probe failed.');
    }
    fclose($stream);
}

// Exceed the in-memory threshold of php://temp and resolve a TIFF offset near EOF.
$stream = fopen('shortimage://input', 'rb');
$wrapper = stream_get_meta_data($stream)['wrapper_data'];
$directory = 3 * 1024 * 1024;
$wrapper->maxRead = 8192;
$wrapper->bytes = str_pad("II*\0" . pack('V', $directory), $directory, "\0")
    . pack('vvvVVV', 1, 256, 4, 1, 1024, 0);
check(ImageProbe::probeStream($stream) == new ImageInfo(ImageFormat::Tiff, 1024, frameCount: 1),
    'Forward-only TIFF with a distant directory failed.');
fclose($stream);

$stream = fopen('shortimage://input', 'rb');
$wrapper = stream_get_meta_data($stream)['wrapper_data'];
$wrapper->bytes = $data;
$wrapper->failAt = 150;
$wrapper->error = new RuntimeException('Original copy failure.');
check(expectError(fn() => ImageProbe::probeStream($stream), RuntimeException::class) === $wrapper->error,
    'Forward-only read exception was replaced.');
fclose($stream);

$stream = fopen('shortimage://input', 'rb');
$wrapper = stream_get_meta_data($stream)['wrapper_data'];
$wrapper->bytes = $data;
$wrapper->failAt = 0;
expectError(fn() => ImageProbe::detectFormatStream($stream), RuntimeException::class);
fclose($stream);
expectError(fn() => ImageProbe::probeStream($stream), InvalidArgumentException::class);
expectError(fn() => ImageProbe::probeStream($data), InvalidArgumentException::class);

$file = tmpfile();
try {
    $path = stream_get_meta_data($file)['uri'];
    fwrite($file, $data);
    fflush($file);
    check(ImageProbe::probeFile($path) == $expected, 'File probe failed.');
    check(ImageProbe::detectFormatFile($path) === ImageFormat::Png, 'File detection failed.');
    check(ImageProbe::probeStream($file) == $expected, 'Probe did not rewind the stream.');
    check(ImageProbe::detectFormatStream($file) === ImageFormat::Png && ftell($file) === 132,
        'Seekable detection did not finish at the signature boundary.');
} finally {
    fclose($file);
}
expectError(fn() => ImageProbe::probeFile($path), RuntimeException::class);

$stream = fopen('sparseimage://input', 'rb');
$wrapper = stream_get_meta_data($stream)['wrapper_data'];
// Use a virtual gap over 4 GiB on 64-bit PHP and a smaller gap on 32-bit PHP.
$gap = PHP_INT_SIZE >= 8 ? 0xffffffff : 100000000;
$wrapper->tailOffset = 45 + $gap;
$wrapper->bytes = str_pad($png . pack('N', $gap) . 'iTXt', 132, "\0");
$wrapper->tail = $tail;
fseek($stream, 17);
check(ImageProbe::probeStream($stream) == $expected, 'Sparse metadata mismatch.');
check($wrapper->bytesRead < 160, 'Sparse probe read too much.');
$wrapper->supportsSeekEnd = false;
check(ImageProbe::probeStream($stream) == $expected, 'Stream length from stat failed.');
$wrapper->supportsSeekEnd = true;
$wrapper->prematureEof = true;
expectError(fn() => ImageProbe::probeStream($stream), RuntimeException::class);
$wrapper->prematureEof = false;
$wrapper->failSeek = true;
expectError(fn() => ImageProbe::probeStream($stream), RuntimeException::class);
$wrapper->failSeek = false;
$wrapper->error = new RuntimeException('Original metadata read failure.');
check(expectError(fn() => ImageProbe::probeStream($stream), RuntimeException::class) === $wrapper->error,
    'Seekable read exception was replaced.');
fclose($stream);
echo "Synchronous file and stream tests passed.\n";
