<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss;

final readonly class ImageInfo
{
    public function __construct(
        public ImageFormat $format,
        public ?int $width = null,
        public ?int $height = null,
        public ?int $bitDepth = null,
        public ?int $frameCount = null,
    ) {
    }
}
