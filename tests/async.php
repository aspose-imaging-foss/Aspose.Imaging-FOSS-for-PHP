<?php

declare(strict_types=1);

use Amp\ByteStream\ReadableBuffer;
use Amp\ByteStream\ReadableIterableStream;
use Amp\ByteStream\ReadableStreamIteratorAggregate;
use Amp\Cancellation;
use Amp\CancelledException;
use Amp\DeferredCancellation;
use Amp\DeferredFuture;
use Amp\File\File;
use Amp\File\Whence;
use Aspose\Imaging\Foss\ImageProbe;
use Revolt\EventLoop;
use function Amp\delay;
use function Amp\File\openFile;

require __DIR__ . '/probe_assertions.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function cancelled(Amp\Future $future, Throwable $reason): void
{
    try {
        $future->await();
    } catch (CancelledException $e) {
        check($e->getPrevious() === $reason, 'Cancellation reason was lost.');
        return;
    }
    throw new RuntimeException('Expected cancellation.');
}

// Reads suspend and expose their cancellation token. The default chunk length exercises short reads.
final class AsyncFileFixture implements File, IteratorAggregate
{
    use ReadableStreamIteratorAggregate;

    public int $position = 0;
    public int $bytesRead = 0;
    public bool $seekable = true;
    public int $maxRead = 7;
    public bool $closed = false;
    public ?Closure $beforeRead = null;

    public function __construct(private string $bytes) {}

    public function read(?Cancellation $cancellation = null, int $length = self::DEFAULT_READ_LENGTH): ?string
    {
        delay(0, cancellation: $cancellation);
        if ($this->beforeRead !== null) {
            ($this->beforeRead)($this->position, $cancellation);
        }
        $part = substr($this->bytes, $this->position, min($length, $this->maxRead));
        $this->position += strlen($part);
        $this->bytesRead += strlen($part);
        return $part === '' ? null : $part;
    }

    public function seek(int $position, Whence $whence = Whence::Start): int
    {
        return $this->position = match ($whence) {
            Whence::Start => $position,
            Whence::Current => $this->position + $position,
            Whence::End => strlen($this->bytes) + $position,
        };
    }

    public function tell(): int { return $this->position; }
    public function eof(): bool { return $this->position >= strlen($this->bytes); }
    public function isReadable(): bool { return !$this->closed; }
    public function isSeekable(): bool { return $this->seekable; }
    public function isWritable(): bool { return false; }
    public function isClosed(): bool { return $this->closed; }
    public function close(): void { $this->closed = true; }
    public function onClose(Closure $onClose): void { throw new LogicException('Unexpected onClose'); }
    public function write(string $bytes): void { throw new LogicException('Unexpected write'); }
    public function end(): void { throw new LogicException('Unexpected end'); }
    public function truncate(int $size): void { throw new LogicException('Unexpected truncate'); }
    public function getMode(): string { return 'r'; }
    public function getPath(): string { throw new LogicException('Unexpected reopen'); }
}

$png = str_pad("\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NNC', 20, 15, 8), 33, "\0");
$data = $png . pack('N', 4096) . 'tEXt' . str_repeat('x', 4100) . pack('N', 8) . 'acTL' . pack('NNN', 3, 0, 0);
$expected = ImageProbe::probe($data);
$file = new AsyncFileFixture($data);
$file->seek(19);
$source = new DeferredCancellation();
$reason = new RuntimeException('Stopped by the caller.');
$source->cancel($reason);
cancelled(ImageProbe::probeAsync($file, $source->getCancellation()), $reason);
cancelled(ImageProbe::probeFileAsync(__DIR__ . '/missing/image.png', $source->getCancellation()), $reason);
check($file->tell() === 19 && $file->bytesRead === 0 && !$file->closed, 'Pre-cancelled probe touched the file.');

$future = ImageProbe::probeAsync($file);
check($file->tell() === 19, 'Probe performed I/O before scheduling.');
check($future->await() == $expected && !$file->closed && $file->bytesRead < 160, 'Seekable metadata read failed.');

$source = new DeferredCancellation();
$file->beforeRead = static function (int $position, ?Cancellation $token) use ($source, $reason): void {
    check($token === $source->getCancellation(), 'Read received the wrong cancellation token.');
    if ($position >= 132) {
        $source->cancel($reason);
    }
};
cancelled(ImageProbe::probeAsync($file, $source->getCancellation()), $reason);
check(!$file->closed, 'Metadata cancellation closed caller file.');

$file->beforeRead = static function () use ($reason): void { throw $reason; };
try {
    ImageProbe::probeAsync($file)->await();
    throw new RuntimeException('Read failure was lost.');
} catch (RuntimeException $e) {
    check($e === $reason && !$file->closed, 'Read failure changed or caller file closed.');
}

// Cancel a forward-only operation while its next read is still pending.
$source = new DeferredCancellation();
$started = new DeferredFuture();
$waiting = new DeferredFuture();
$forward = new ReadableIterableStream((static function () use ($started, $waiting) {
    yield 'GIF89a';
    $started->complete();
    $waiting->getFuture()->await();
    yield 'remaining bytes';
})());
$pending = ImageProbe::probeAsync($forward, $source->getCancellation());
$started->getFuture()->await();
$source->cancel($reason);
cancelled($pending, $reason);
check(!$forward->isClosed(), 'Pending read cancellation closed the caller stream.');
$waiting->complete();

$large = str_pad($data, 3 * 1024 * 1024, "\0");
check(ImageProbe::probeAsync(new ReadableBuffer($large))->await() == $expected, 'Spilled stream metadata mismatch.');
$source = new DeferredCancellation();
$afterSpill = new AsyncFileFixture($large);
$afterSpill->seekable = false;
$afterSpill->maxRead = 8192;
$afterSpill->beforeRead = static function (int $position) use ($source, $reason): void {
    if ($position > 2 * 1024 * 1024) {
        $source->cancel($reason);
    }
};
cancelled(ImageProbe::probeAsync($afterSpill, $source->getCancellation()), $reason);
check(!$afterSpill->closed, 'Cancellation during buffering closed the source.');

// A long metadata walk over already buffered data also gives the cancellation callback time to run.
$chain = "II*\0" . pack('V', 8);
for ($i = 1; $i <= 3000; ++$i) {
    $chain .= pack('vV', 0, 8 + $i * 6);
}
$source = new DeferredCancellation();
$pending = ImageProbe::probeAsync(new ReadableBuffer($chain), $source->getCancellation());
EventLoop::defer(static fn() => $source->cancel($reason));
cancelled($pending, $reason);

check(ImageProbe::probeAsync(new ReadableIterableStream(str_split($data, 3)))->await() == $expected,
    'Forward-only short reads changed metadata.');

$handle = tmpfile();
try {
    $path = stream_get_meta_data($handle)['uri'];
    fwrite($handle, $data);
    fflush($handle);
    $opened = openFile($path, 'r');
    try {
        $opened->seek(10);
        check(ImageProbe::probeAsync($opened)->await() == $expected && !$opened->isClosed(), 'Borrowed file failed.');
        check(ImageProbe::probeFileAsync($path)->await() == $expected, 'Async path metadata mismatch.');
    } finally {
        $opened->close();
    }
} finally {
    fclose($handle);
}
echo "Asynchronous probing and cancellation tests passed.\n";
