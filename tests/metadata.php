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

$soi = "\xff\xd8";
$sofFields = pack('nCnn', 11, 12, 291, 1110);
$jpegInfo = new ImageInfo(ImageFormat::Jpeg, 1110, 291, 12, 1);
foreach ([0xc0, 0xc1, 0xc2, 0xc3, 0xc5, 0xc6, 0xc7, 0xc9, 0xca, 0xcb, 0xcd, 0xce, 0xcf] as $marker) {
    checkHeader($soi . "\xff" . chr($marker) . $sofFields, 3, $jpegInfo);
}
$sof = "\xff\xc2" . $sofFields;
$app = str_pad($sof, 160, "\0");
$jpeg = $soi . "\xff\xe1" . pack('n', 2 + strlen($app)) . $app;
$jpeg .= "padding\xff\xff\xd0\xff\x01";
foreach ([0xc4, 0xc8, 0xcc] as $marker) {
    $jpeg .= "\xff" . chr($marker) . "\0\x04\xff\xc0";
}
expectInfo($jpeg . $sof, $jpegInfo);
expectInfo($soi . "\xff\xc0" . pack('nCnn', 7, 8, 0, 320), new ImageInfo(ImageFormat::Jpeg, 320, null, 8, 1));
expectInfo($soi . "\xff\xc0" . pack('nCnn', 2, 0, 9, 0), new ImageInfo(ImageFormat::Jpeg, null, 9, null, 1));
foreach (["\xff\xe1\0\0", "\xff\xe1\0\x01", "\xff\xe1\xff\xff", "\xff\xda\0\x02"] as $stop) {
    expectInfo($soi . $stop . $sof, new ImageInfo(ImageFormat::Jpeg));
}
expectInfo($soi . "\xff\xff\xff", new ImageInfo(ImageFormat::Jpeg));

$png = "\x89PNG\r\n\x1a\n";
$prefix = $png . pack('N', 13) . 'IHDR';
$dimensions = new ImageInfo(ImageFormat::Png, 320, 120, 8);
$partial = $prefix . pack('NNC', 320, 120, 8);
checkHeader($partial, 8, $dimensions);
expectInfo(substr_replace($partial, 'iHDR', 12, 4), new ImageInfo(ImageFormat::Png));
expectInfo(substr_replace($partial, pack('N', 12), 8, 4), new ImageInfo(ImageFormat::Png));
expectInfo($prefix . pack('NNC', -1, 0x7fffffff, 0), new ImageInfo(ImageFormat::Png, null, 0x7fffffff));

$afterIhdr = $partial . str_repeat("\0", 8);
$control = pack('N', 8) . 'acTL' . pack('NN', 5, 17) . str_repeat("\0", 4);
$idat = pack('N', -1) . 'IDAT';
$comment = str_pad('IDAT' . $control, 200, '.');
$beforeControl = $afterIhdr . pack('N', strlen($comment)) . 'tEXt' . $comment . str_repeat("\0", 4);
for ($length = 0; $length < strlen($control); ++$length) {
    expectInfo($beforeControl . substr($control, 0, $length), $dimensions);
}
expectInfo($beforeControl . $control . $idat, new ImageInfo(ImageFormat::Png, 320, 120, 8, 5));
expectInfo($afterIhdr . $idat . $control, new ImageInfo(ImageFormat::Png, 320, 120, 8, 1));
foreach ([pack('N', 0) . 'IEND', pack('N', -1) . 'tEXt', substr_replace($control, pack('N', 7), 0, 4),
          substr_replace($control, pack('N', 0), 8, 4), substr_replace($control, pack('N', -1), 8, 4)] as $stop) {
    expectInfo($afterIhdr . $stop . $idat, $dimensions);
}
echo "Metadata tests passed.\n";
