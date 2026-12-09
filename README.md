# Aspose.Imaging FOSS for PHP

A staged PHP port of the [Aspose.Imaging.Foss C# library](https://github.com/aspose-imaging-foss/Aspose.Imaging.Foss/tree/0f8899ff8372f6fd5b0d374a1c6b532b7c4cf92f). The first milestone provides in-memory format detection for PNG (including APNG), JPEG, GIF, BMP, WebP, ICO, TIFF, PSD, EMF, WMF, DICOM, DjVu, AVIF and HEIC.

## Usage

From a local checkout, run `composer install` with PHP 8.2 or later in the PHP 8 series. The detector accepts a binary string and examines up to 132 bytes. It returns an `ImageFormat` enum. An incomplete or unrecognized signature returns `ImageFormat::Unknown`.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Aspose\Imaging\Foss\ImageProbe;

$format = ImageProbe::detectFormat("GIF89a");
echo $format->name; // Gif
```

## Verification

Run `composer test` to check complete and truncated signatures, overlapping signatures, valid BMP header sizes and the boundaries of ISO file-type boxes. The stage 1 detector was also compared with the pinned C# reference on 7,133 inputs covering all 14 formats and unknown data.

## Porting milestones

| Stage | Deliverable | Acceptance check |
| --- | --- | --- |
| 1 (complete) | Composer package and format detection | Match the C# detector on all formats, partial headers and signature conflicts. |
| 2 | Optional metadata fields and fixed-layout formats | Verify dimensions, depth and counts for BMP, ICO, PSD, EMF and WMF, including missing or out-of-range values. |
| 3 | JPEG and PNG/APNG metadata | Verify marker lengths, deferred JPEG height and PNG animation counts. |
| 4 | GIF and WebP metadata | Verify palettes, sub-blocks, RIFF padding and truncated animation frames. |
| 5 | TIFF and DjVu documents | Check both byte orders, TIFF directory cycles and bundled document page counts. |
| 6 | DICOM metadata | Check transfer syntax, dimensions and Bits Allocated. Stop scanning at Pixel Data. |
| 7 | AVIF and HEIC metadata | Resolve primary item associations and fallback dimensions. Test extended box sizes and integer boundaries. |
| 8 | Paths and synchronous stream resources | Match the byte API on seekable and forward-only inputs, short reads, errors and large offsets. |
| 9 | Asynchronous probing and cancellation | Verify cancellation before and during reads, stream lifetime and equivalence with synchronous probing. |
| 10 | Package and release verification | Install the packaged library in a separate Composer project and compare its public API with the C# corpus across supported PHP versions. |
