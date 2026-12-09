<?php

declare(strict_types=1);

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

require __DIR__ . '/probe_assertions.php';

function syntaxElement(string $uid): string
{
    return pack('vv', 2, 0x0010) . 'UI' . pack('v', strlen($uid)) . $uid;
}

$preamble = str_repeat("\0", 128) . 'DICM';
$metaVersion = pack('vv', 2, 1) . "OB\0\0" . pack('V', 2) . "\0\1";
$formatOnly = new ImageInfo(ImageFormat::Dicom);
$dimensions = new ImageInfo(ImageFormat::Dicom, 1024, 513, 16);

foreach ([
    [null, false, false], // Missing Transfer Syntax UID defaults to explicit little endian.
    ["1.2.840.10008.1.2\0", true, false],
    ['1.2.840.10008.1.2.1', false, false],
    ["1.2.840.10008.1.2.2 ", false, true],
    ['1.2.840.10008.1.2.4.50', false, false], // JPEG Baseline has explicit little-endian metadata.
] as [$uid, $implicit, $bigEndian]) {
    $header = $preamble . $metaVersion . ($uid === null ? '' : syntaxElement($uid));
    $short = $bigEndian ? 'n' : 'v';
    $long = $bigEndian ? 'N' : 'V';
    $us = static fn(int $element, int $value): string =>
        pack($short . '2', 0x0028, $element) . ($implicit ? pack($long, 2) : 'US' . pack($short, 2))
        . pack($short, $value);
    $rows = $us(0x0010, 513);
    $columns = $us(0x0011, 1024);
    $bits = $us(0x0100, 16);
    $pixelTag = pack($short . '2', 0x7fe0, 0x0010);
    $sequence = pack($short . '2', 8, 0x1111) . ($implicit ? '' : "SQ\0\0");
    $data = $header . $rows . $sequence . pack($long, strlen($bits)) . $bits . $columns;
    expectInfo($data, new ImageInfo(ImageFormat::Dicom, 1024, 513));
    expectInfo($data . $bits, $dimensions);
    expectInfo($header . $rows . $pixelTag . ($implicit ? '' : "OW\0\0") . pack($long, 0) . $columns . $bits,
        new ImageInfo(ImageFormat::Dicom, height: 513));
    foreach ([-1, -2] as $length) {
        expectInfo($header . $rows . $sequence . pack($long, $length) . $columns,
            new ImageInfo(ImageFormat::Dicom, height: 513));
    }
    for ($cut = 0; $cut < strlen($bits); ++$cut) {
        expectInfo($data . substr($bits, 0, $cut), new ImageInfo(ImageFormat::Dicom, 1024, 513));
    }
    expectInfo($header . $us(0x0010, 0) . $columns . $bits . $rows,
        new ImageInfo(ImageFormat::Dicom, 1024, null, 16));
    expectInfo($header . $rows . $us(0x0010, 17) . $columns . $bits,
        new ImageInfo(ImageFormat::Dicom, 1024, 17, 16));
}

$row = pack('vv', 0x0028, 0x0010) . 'US' . pack('vv', 2, 513);
$rowOnly = new ImageInfo(ImageFormat::Dicom, height: 513);
expectInfo($preamble . syntaxElement(str_repeat('x', 64)) . $row, $rowOnly);
expectInfo($preamble . syntaxElement(str_repeat('x', 65)) . $row, $formatOnly);
expectInfo($preamble . pack('vv', 2, 0x0010) . "UN\0\0" . pack('V', -1) . $row, $formatOnly);
expectInfo($preamble . substr(syntaxElement('1.2.3'), 0, -1), $formatOnly);
expectInfo($preamble . pack('vv', 0x0028, 0x0010) . 'US' . pack('v', 4) . 'abcd', $formatOnly);

$before = '';
foreach (['OB', 'OW', 'OF', 'OD', 'OL', 'SQ', 'UC', 'UR', 'UT', 'UN'] as $vr) {
    $before .= pack('vv', 8, 1) . $vr . "\0\0" . pack('V', 2) . 'ab';
}
expectInfo($preamble . $before . $row, $rowOnly);
$empty = pack('vv', 8, 1) . "SH\0\0";
$prefix = $preamble . str_repeat($empty, 99999);
expectInfo($prefix . $row, $rowOnly);
expectInfo($prefix . $empty . $row, $formatOnly);
echo "DICOM metadata tests passed.\n";
