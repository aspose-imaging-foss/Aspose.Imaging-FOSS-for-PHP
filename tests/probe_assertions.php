<?php

declare(strict_types=1);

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
