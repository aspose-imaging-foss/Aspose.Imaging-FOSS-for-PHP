<?php

declare(strict_types=1);

use Aspose\Imaging\Foss\ImageFormat;
use Aspose\Imaging\Foss\ImageInfo;

require __DIR__ . '/probe_assertions.php';

function box(string $type, string $payload): string
{
    return pack('N', 8 + strlen($payload)) . $type . $payload;
}

function dimensions(int $width, int $height): string
{
    return box('ispe', pack('N3', 0, $width, $height));
}

function metadata(string $properties, string $primary = '', string $associations = ''): string
{
    $iprp = box('iprp', $associations . box('ipco', $properties));
    return box('meta', pack('N', 0) . $iprp . $primary);
}

function checkSize(string $boxes, ?int $width = null, ?int $height = null): void
{
    foreach (['avif' => ImageFormat::Avif, 'heic' => ImageFormat::Heic] as $brand => $format) {
        $file = box('ftyp', $brand . pack('N', 0)) . $boxes;
        expectInfo($file, new ImageInfo($format, $width, $height));
    }
}

$primary = box('pitm', pack('Nn', 0, 7));
$sizes = dimensions(900, 800) . box('colr', '') . dimensions(30, 20);
$mapping = pack('NN', 0, 2) . pack('nCC', 5, 1, 1) . pack('nC*', 7, 4, 0, 2, 0x83, 1);
$partial = box('ipma', pack('NNnCC', 0, 1, 7, 2, 1));
checkSize(metadata($sizes, $primary, $partial . box('ipma', $mapping)), 30, 20);
checkSize(metadata($sizes, $primary, $partial), 900, 800);
checkSize(metadata($sizes, $primary, box('ipma', str_pad($mapping, 1048576, "\0"))), 30, 20);
checkSize(metadata($sizes, $primary, box('ipma', str_pad($mapping, 1048577, "\0"))), 900, 800);
checkSize(metadata($sizes, box('pitm', str_pad(pack('Nn', 0, 7), 65, "\0")), box('ipma', $mapping)), 900, 800);

$widePrimary = box('pitm', pack('NN', 1 << 24, -2));
$wideMapping = pack('NN', (1 << 24) | 1, 2)
    . pack('NCn', 65534, 1, 258) . pack('NCn', -2, 1, 0x8101);
$wideSizes = str_repeat(box('free', ''), 256) . dimensions(23, 17) . dimensions(900, 800);
checkSize(metadata($wideSizes, $widePrimary, box('ipma', $wideMapping)), 23, 17);

checkSize(metadata(dimensions(4, 6) . dimensions(8, 3)), 8, 3);
checkSize(metadata(dimensions(0, 2) . dimensions(3, 0)), 3);
// The first area exceeds the second by one, below double precision at this magnitude.
checkSize(metadata(dimensions(2147483646, 2147483646) . dimensions(2147483645, 2147483647)),
    2147483646, 2147483646);
checkSize(metadata(dimensions(-1, 1) . dimensions(100, 100)), null, 1);
checkSize(metadata(dimensions(2, -1) . dimensions(-1, -1)));
$limited = dimensions(6, 5) . str_repeat(box('free', ''), 32766) . dimensions(99, 99);
checkSize(metadata($limited), 6, 5);
checkSize(metadata(box('ispe', str_pad(pack('N3', 0, 40, 50), 65, "\0")) . dimensions(2, 3)), 2, 3);

$payload = substr(metadata(dimensions(640, 480)), 8);
checkSize(pack('N', 0) . 'meta' . $payload, 640, 480);
checkSize(pack('N', 1) . 'meta' . pack('NN', 0, strlen($payload) + 16) . $payload, 640, 480);
checkSize(pack('N', 1) . 'meta' . str_repeat("\xff", 8) . $payload, 640, 480);
checkSize(pack('N', strlen($payload) + 7) . 'meta' . $payload);
checkSize(pack('N', 7) . 'free' . metadata(dimensions(10, 10)));
checkSize(pack('N', 1) . 'free' . pack('NN', 0, 15) . metadata(dimensions(10, 10)));
checkSize(pack('N', 1) . 'meta' . str_repeat("\xff", 7));
checkSize(box('mdat', metadata(dimensions(10, 10))));
echo "AVIF and HEIC metadata tests passed.\n";
