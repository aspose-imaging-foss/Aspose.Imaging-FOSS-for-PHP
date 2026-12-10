<?php

declare(strict_types=1);

use Amp\ByteStream\ReadableBuffer;
use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;
use Aspose\Imaging\Foss\ImageProbe;
use Composer\InstalledVersions;

require getcwd() . '/vendor/autoload.php';

$installed = realpath(InstalledVersions::getInstallPath('aspose/imaging-foss'));
if ($installed !== getcwd() . '/vendor/aspose/imaging-foss'
    || realpath((new ReflectionClass(ImageProbe::class))->getFileName()) !== $installed . '/src/ImageProbe.php') {
    throw new RuntimeException('Expected to load ImageProbe from the installed archive.');
}

function forwardStream(string $bytes)
{
    [$source, $sink] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
    if (fwrite($sink, $bytes) !== strlen($bytes)) {
        throw new RuntimeException('Short fixture write.');
    }
    fclose($sink);
    return $source;
}

$cases = fopen($argv[1], 'rb');
$file = tmpfile();
$path = stream_get_meta_data($file)['uri'];
$count = 0;
while (($line = fgets($cases)) !== false) {
    [$hex, $detected, $format, $width, $height, $depth, $frames] = explode("\t", rtrim($line, "\r\n"));
    ++$count;
    $bytes = hex2bin($hex);
    rewind($file);
    if (!ftruncate($file, 0) || fwrite($file, $bytes) !== strlen($bytes) || !fflush($file)) {
        throw new RuntimeException('Could not prepare the fixture file.');
    }
    $expectedFormat = ImageFormat::from((int) $detected);
    $fields = array_map(static fn(string $value): ?int => $value === '-1' ? null : (int) $value,
        [$width, $height, $depth, $frames]);
    $expectedInfo = new ImageInfo(ImageFormat::from((int) $format), ...$fields);
    $detectPipe = forwardStream($bytes);
    $probePipe = forwardStream($bytes);
    try {
        $formats = [
            'detectFormat' => ImageProbe::detectFormat($bytes),
            'detectFormatFile' => ImageProbe::detectFormatFile($path),
            'detectFormatStream (seekable)' => ImageProbe::detectFormatStream($file),
            'detectFormatStream (forward-only)' => ImageProbe::detectFormatStream($detectPipe),
        ];
        $infos = [
            'probe' => ImageProbe::probe($bytes),
            'probeFile' => ImageProbe::probeFile($path),
            'probeStream (seekable)' => ImageProbe::probeStream($file),
            'probeStream (forward-only)' => ImageProbe::probeStream($probePipe),
            'probeAsync' => ImageProbe::probeAsync(new ReadableBuffer($bytes))->await(),
            'probeFileAsync' => ImageProbe::probeFileAsync($path)->await(),
        ];
        foreach ($formats as $method => $result) {
            if ($result !== $expectedFormat) {
                throw new RuntimeException("$method disagrees with C# at case $count ($hex).");
            }
        }
        foreach ($infos as $method => $result) {
            if (get_object_vars($result) !== get_object_vars($expectedInfo)) {
                throw new RuntimeException("$method disagrees with C# at case $count ($hex).");
            }
        }
    } finally {
        fclose($detectPipe);
        fclose($probePipe);
    }
}
if (!feof($cases) || $count !== 7133) {
    throw new RuntimeException("Incomplete C# corpus ($count cases).");
}
fclose($cases);
fclose($file);
printf("PHP %s: installed package matched C# on %d cases.\n", PHP_VERSION, $count);
