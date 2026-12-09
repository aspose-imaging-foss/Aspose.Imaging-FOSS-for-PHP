<?php

declare(strict_types=1);

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

require __DIR__ . '/probe_assertions.php';

foreach ([true, false] as $littleEndian) {
    $short = static fn(int $value): string => pack($littleEndian ? 'v' : 'n', $value);
    $long = static fn(int $value): string => pack($littleEndian ? 'V' : 'N', $value);
    $entry = static fn(int $tag, int $type, int $count, string $field): string =>
        $short($tag) . $short($type) . $long($count) . $field;
    $magic = $littleEndian ? "II*\0" : "MM\0*";
    $header = $magic . $long(8);
    $width = $entry(256, 3, 2, $short(640) . $short(11));
    $height = $entry(257, 4, 1, $long(72000));
    // The second IFD links back to the first. An external array follows both directories.
    $depth = $entry(258, 3, 3, $long(68));
    $first = $short(3) . $width . $height . $depth . $long(50);
    $second = $short(1) . $entry(256, 4, 1, $long(1024)) . $long(8);
    $data = $header . $first . $second . $short(12);
    expectInfo($data, new ImageInfo(ImageFormat::Tiff, 640, 72000, 12, 2));
    expectInfo(substr($data, 0, -1), new ImageInfo(ImageFormat::Tiff, 640, 72000, null, 2));
    expectInfo(substr($data, 0, 51), new ImageInfo(ImageFormat::Tiff, 640, 72000, null, 1));
    expectInfo(substr($data, 0, 52), new ImageInfo(ImageFormat::Tiff, 640, 72000, null, 2));
    expectInfo($header . $short(2) . $width . substr($height, 0, -1),
        new ImageInfo(ImageFormat::Tiff, 640, frameCount: 1));
    expectInfo($magic . $long(-1), new ImageInfo(ImageFormat::Tiff));
    expectInfo($header . $short(0) . $long(8), new ImageInfo(ImageFormat::Tiff, frameCount: 1));

    foreach ([$entry(256, 3, 0, $long(10)), $entry(256, 1, 1, $long(1)),
              $entry(256, 4, 1, $long(-1)), $entry(256, 4, 2, $long(-1))] as $invalid) {
        expectInfo($header . $short(2) . $width . $invalid, new ImageInfo(ImageFormat::Tiff, frameCount: 1));
    }
    $external = $entry(256, 4, -1, $long(26));
    expectInfo($header . $short(1) . $external . $long(0) . $long(0x7fffffff),
        new ImageInfo(ImageFormat::Tiff, 0x7fffffff, frameCount: 1));
}

expectInfo("II*\0\x02", new ImageInfo(ImageFormat::Tiff, frameCount: 1));
$chain = "II*\0" . pack('V', 8);
for ($i = 1; $i <= 65537; ++$i) {
    $chain .= pack('vV', 0, 8 + $i * 6);
}
expectInfo($chain, new ImageInfo(ImageFormat::Tiff, frameCount: 65536));

function chunk(string $id, string $payload): string
{
    return $id . pack('N', strlen($payload)) . $payload . (strlen($payload) % 2 ? "\0" : '');
}

function document(string $type, string $children): string
{
    return 'AT&TFORM' . pack('N', 4 + strlen($children)) . $type . $children;
}

$info = chunk('INFO', pack('nn', 1200, 900));
$page = chunk('FORM', 'DJVU' . $info);
$directory = chunk('DIRM', "\x81");
$single = new ImageInfo(ImageFormat::DjVu, 1200, 900, frameCount: 1);
expectInfo('AT&TFORM', new ImageInfo(ImageFormat::DjVu));
expectInfo(document('DJVI', $info), new ImageInfo(ImageFormat::DjVu));
expectInfo(document('DJVU', chunk('JUNK', 'odd') . chunk('INFO', 'abc') . $info), $single);
expectInfo(document('DJVU', chunk('JUNK', '') . $info), new ImageInfo(ImageFormat::DjVu, frameCount: 1));
expectInfo(substr(document('DJVU', $info), 0, -1), new ImageInfo(ImageFormat::DjVu, frameCount: 1));
expectInfo(document('DJVU', '') . $info, new ImageInfo(ImageFormat::DjVu, frameCount: 1));
$zeroWidth = chunk('FORM', 'DJVU' . chunk('INFO', pack('nn', 0, 70)));
$bundle = document('DJVM', $directory . chunk('FORM', 'DJVI') . $zeroWidth . $page . chunk('FORM', 'THUM'));
expectInfo($bundle, new ImageInfo(ImageFormat::DjVu, 1200, 900, frameCount: 2));
expectInfo(substr($bundle, 0, -1), new ImageInfo(ImageFormat::DjVu, 1200, 900));
expectInfo(document('DJVM', $directory . chunk('FORM', 'THUM')), new ImageInfo(ImageFormat::DjVu));
expectInfo(document('DJVM', $directory . $zeroWidth), new ImageInfo(ImageFormat::DjVu, null, 70, frameCount: 1));
expectInfo(document('DJVM', $directory . $page . chunk('DIRM', "\x01")), new ImageInfo(ImageFormat::DjVu, 1200, 900));
expectInfo(document('DJVM', $page), new ImageInfo(ImageFormat::DjVu, 1200, 900));
expectInfo(substr_replace($bundle, pack('N', -1), 8, 4), new ImageInfo(ImageFormat::DjVu, 1200, 900));
expectInfo(document('DJVU', 'JUNK' . pack('N', -1) . $info), new ImageInfo(ImageFormat::DjVu, frameCount: 1));
echo "Document metadata tests passed.\n";
