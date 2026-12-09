<?php

declare(strict_types=1);

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;
use Aspose\Imaging\Foss\ImageProbe;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectInfo(string $bytes, ImageInfo $expected): void
{
    $actual = ImageProbe::probe($bytes);
    if (get_object_vars($actual) !== get_object_vars($expected)) {
        throw new RuntimeException(sprintf("For %s expected %s, got %s",
            bin2hex($bytes), json_encode($expected), json_encode($actual)));
    }
}

function checkHeader(string $bytes, int $signatureLength, ImageInfo $expected): void
{
    for ($length = $signatureLength; $length < strlen($bytes); ++$length) {
        expectInfo(substr($bytes, 0, $length), new ImageInfo($expected->format));
    }
    expectInfo($bytes, $expected);
}

$bmp = 'BM' . str_repeat("\0", 12);
checkHeader($bmp . pack('Vv4', 12, 65535, 3, 1, 8), 18, new ImageInfo(ImageFormat::Bmp, 65535, 3, 8, 1));
foreach ([16, 40, 52, 64, 108, 124] as $dibSize) {
    checkHeader($bmp . pack('V3v2', $dibSize, 320, -240, 1, 32), 18,
        new ImageInfo(ImageFormat::Bmp, 320, 240, 32, 1));
}
expectInfo($bmp . pack('V3v2', 40, -1, -2147483647 - 1, 1, 0), new ImageInfo(ImageFormat::Bmp, frameCount: 1));

$ico = "\0\0\x01\0";
checkHeader($ico . pack('vCCx4v', 3, 0, 16, 24), 4, new ImageInfo(ImageFormat::Ico, 256, 16, 24, 3));
expectInfo($ico . pack('vCCx4v', 1, 64, 0, 0), new ImageInfo(ImageFormat::Ico, 64, 256, null, 1));
expectInfo($ico . pack('vCCx4v', 0, 4, 8, 32), new ImageInfo(ImageFormat::Ico));

$psd = '8BPS' . str_repeat("\0", 10);
checkHeader($psd . pack('N2n', 45, 37, 16), 4, new ImageInfo(ImageFormat::Psd, 37, 45, 16, 1));
expectInfo($psd . pack('N2n', -1, 0x7fffffff, 0), new ImageInfo(ImageFormat::Psd, 0x7fffffff, null, null, 1));

function emf(int $left, int $top, int $right, int $bottom): string
{
    return pack('V6', 1, 0, $left, $top, $right, $bottom) . str_repeat("\0", 16) . ' EMF';
}
expectInfo(emf(-5, 7, -5, 16), new ImageInfo(ImageFormat::Emf, 1, 10, frameCount: 1));
expectInfo(emf(-2147483647 - 1, 0, 2147483647, 8), new ImageInfo(ImageFormat::Emf, null, 9, frameCount: 1));
expectInfo(emf(0, 0, -1, -1), new ImageInfo(ImageFormat::Emf, frameCount: 1));

$wmf = "\x9a\xc6\xcd\xd7\0\0";
checkHeader($wmf . pack('v5', 100, 50, -1, -20, 100), 6, new ImageInfo(ImageFormat::Wmf, 96, 67, frameCount: 1));
expectInfo($wmf . pack('v5', 0, 0, 1, 2, 192), new ImageInfo(ImageFormat::Wmf, null, 1, frameCount: 1));
expectInfo($wmf . pack('v5', 1, 1, 5, 9, 0), new ImageInfo(ImageFormat::Wmf));
expectInfo("\x01\0\x09\0\0\x03" . str_repeat("\xff", 10), new ImageInfo(ImageFormat::Wmf));

expectInfo("GIF89a", new ImageInfo(ImageFormat::Gif));
expectInfo('', new ImageInfo(ImageFormat::Unknown));
echo "Fixed-header metadata tests passed.\n";
