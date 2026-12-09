<?php

declare(strict_types=1);

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageProbe;

require dirname(__DIR__) . '/vendor/autoload.php';

function expect(string $bytes, ImageFormat $expected): void
{
    $actual = ImageProbe::detectFormat($bytes);
    if ($actual !== $expected) {
        throw new RuntimeException("Expected {$expected->name}, got {$actual->name} for " . bin2hex($bytes));
    }
}

$bmp = 'BM' . str_repeat("\0", 12);
$emf = "\x01" . str_repeat("\0", 39) . ' EMF';
$dicom = str_repeat("\0", 128) . 'DICM';
foreach ([
    ["\x89PNG\r\n\x1a\n", ImageFormat::Png],
    ["\xff\xd8\xff", ImageFormat::Jpeg],
    ['GIF87a', ImageFormat::Gif], ['GIF89a', ImageFormat::Gif],
    [$bmp . pack('V', 40), ImageFormat::Bmp],
    ['RIFF1234WEBP', ImageFormat::WebP],
    ["\0\0\x01\0", ImageFormat::Ico],
    ["II*\0", ImageFormat::Tiff], ["MM\0*", ImageFormat::Tiff],
    ['8BPS', ImageFormat::Psd], [$emf, ImageFormat::Emf],
    ["\x9a\xc6\xcd\xd7\0\0", ImageFormat::Wmf], ["\x02\0\x09\0\0\x03", ImageFormat::Wmf],
    [$dicom, ImageFormat::Dicom], ['AT&TFORM', ImageFormat::DjVu],
    [pack('N', 16) . 'ftypavif', ImageFormat::Avif],
    [pack('N', 16) . 'ftypheic', ImageFormat::Heic],
] as [$bytes, $format]) {
    for ($n = 0; $n < strlen($bytes); ++$n) {
        expect(substr($bytes, 0, $n), ImageFormat::Unknown);
    }
    expect($bytes, $format);
}

for ($size = 0; $size <= 255; ++$size) {
    $valid = $size === 12 || ($size >= 16 && $size <= 64) || $size === 108 || $size === 124;
    expect($bmp . pack('V', $size), $valid ? ImageFormat::Bmp : ImageFormat::Unknown);
}
expect($bmp . "\x28\0\x01\0", ImageFormat::Unknown);
expect('RIFF1234WAVE', ImageFormat::Unknown);
expect("\x01\0\x09\0\0\x02", ImageFormat::Unknown);
expect(substr_replace($dicom, 'AT&TFORM', 0, 8), ImageFormat::Dicom);
expect(substr_replace($dicom, 'GIF89a', 0, 6), ImageFormat::Gif);

$brands = "ftypmif1\0\0\0\0avis";
expect(pack('N', 19) . $brands, ImageFormat::Heic);
expect(pack('N', 20) . $brands, ImageFormat::Avif);
expect("\xff\xff\xff\xff" . $brands, ImageFormat::Avif);
foreach (['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'hevm', 'hevs'] as $major) {
    expect(pack('N', 20) . 'ftyp' . $major . "\0\0\0\0avif", ImageFormat::Heic);
}
$prefix = str_pad("\0\0\0\0ftypisom", 128, "\0");
expect($prefix . 'avif', ImageFormat::Avif);
expect($prefix . 'freeavif', ImageFormat::Unknown);
expect(pack('N', 21) . "ftypisom\0\0\0\0xavif", ImageFormat::Unknown);
echo "Detection tests passed.\n";
