<?php

declare(strict_types=1);

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

require __DIR__ . '/probe_assertions.php';

$gif = 'GIF89a' . pack('vvCCC', 320, 240, 0x81, 0, 0);
$screen = new ImageInfo(ImageFormat::Gif, 320, 240);
$first = new ImageInfo(ImageFormat::Gif, 320, 240, frameCount: 1);
checkHeader($gif, 6, $screen);
expectInfo('GIF87a' . pack('vvCCC', 0, 10, 0, 0, 0), new ImageInfo(ImageFormat::Gif, null, 10));

$descriptor = "\x2c" . pack('vvvvC', 0, 0, 10, 20, 0x80);
$gif .= str_repeat("\x2c", 12); // Global palette with bytes resembling image separators.
$gif .= "\x21\xfe\x03\x2c\x3b\x21\x01\x2c\0"; // Extension with two sub-blocks.
expectInfo($gif . substr($descriptor, 0, -1), $screen);
expectInfo($gif . $descriptor, $first);
$gif .= $descriptor . str_repeat("\x3b", 6) . "\x02\x03\x2c\x21\x3b";
expectInfo($gif, $first);
expectInfo($gif . "\x10" . $descriptor, $first); // Unterminated data hides a descriptor-like payload.
$gif .= "\0";
expectInfo($gif . "\x3b" . $descriptor, $first);
expectInfo($gif . "\x99" . $descriptor, $first);
expectInfo($gif . $descriptor, new ImageInfo(ImageFormat::Gif, 320, 240, frameCount: 2));

function chunk(string $type, string $payload): string
{
    $length = strlen($payload);
    return $type . pack('V', $length) . $payload . ($length % 2 === 1 ? "\0" : '');
}

function webp(string $chunks): string
{
    return 'RIFF' . pack('V', 4 + strlen($chunks)) . 'WEBP' . $chunks;
}

$static = new ImageInfo(ImageFormat::WebP, 320, 240, frameCount: 1);
$lossy = webp(chunk('VP8 ', "\0\0\0\x9d\x01\x2a" . pack('vv', 0xc140, 0x80f0)));
checkHeader($lossy, 12, $static);
expectInfo(substr_replace($lossy, "\0", 24, 1), new ImageInfo(ImageFormat::WebP));
expectInfo(substr_replace($lossy, "\0\0", 26, 2), new ImageInfo(ImageFormat::WebP, null, 240, frameCount: 1));
$lossless = webp(chunk('VP8L', "\x2f" . pack('V', 319 | (239 << 14) | (1 << 28))));
checkHeader(substr($lossless, 0, 25), 12, $static);
expectInfo(substr_replace($lossless, "\0", 20, 1), new ImageInfo(ImageFormat::WebP));

$canvas = "\0\0\0\xfe\x02\x01\xff\xff\xff";
$extended = chunk('VP8X', "\x02" . $canvas . 'x'); // Non-minimal odd length and pad.
$anim = chunk('ANIM', str_repeat("\0", 6));
$frame = chunk('ANMF', str_repeat("\0", 24));
$metadata = chunk('XMP ', 'ANMF!');
$canvasInfo = new ImageInfo(ImageFormat::WebP, 0x0102ff, 0x1000000);
checkHeader(webp(chunk('VP8X', "\0" . $canvas)), 12,
    new ImageInfo(ImageFormat::WebP, $canvasInfo->width, $canvasInfo->height, frameCount: 1));
$animated = webp($extended . $anim . $frame . $metadata . $frame);
expectInfo($animated . $frame, new ImageInfo(ImageFormat::WebP, $canvasInfo->width, $canvasInfo->height, frameCount: 2));
expectInfo(substr($animated, 0, -1), $canvasInfo);
foreach ([$frame, $anim, $anim . $anim . $frame, chunk('ANIM', 'short') . $frame,
          $anim . chunk('ANMF', str_repeat("\0", 23)), $anim . $frame . 'tail',
          $anim . $frame . substr($metadata, 0, -1), $anim . 'ANMF' . pack('V', -1)] as $invalid) {
    expectInfo(webp($extended . $invalid), $canvasInfo);
}
expectInfo(substr_replace($animated, pack('V', 9), 16, 4), $canvasInfo);
expectInfo(substr_replace($animated, pack('V', -1), 4, 4), $canvasInfo);
expectInfo(substr_replace($animated, pack('V', -1), 16, 4), $canvasInfo);
echo "Animation metadata tests passed.\n";
