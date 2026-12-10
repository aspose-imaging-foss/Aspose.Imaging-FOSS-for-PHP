# Aspose.Imaging FOSS for PHP

A PHP port of the [Aspose.Imaging.Foss C# library](https://github.com/aspose-imaging-foss/Aspose.Imaging.Foss/tree/0f8899ff8372f6fd5b0d374a1c6b532b7c4cf92f). The library provides format detection and metadata probing from bytes, files and PHP streams for PNG (including APNG), JPEG, GIF, BMP, WebP, ICO, TIFF, PSD, EMF, WMF, DICOM, DjVu, AVIF and HEIC.

## Usage

From a local checkout, run `composer install` with PHP 8.2 or later in the PHP 8 series. The detector accepts a binary string and examines up to 132 bytes. It returns an `ImageFormat` enum. An incomplete or unrecognized signature returns `ImageFormat::Unknown`.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Aspose\Imaging\Foss\ImageProbe;

$format = ImageProbe::detectFormat("GIF89a");
echo $format->name; // Gif
```

### Files and streams

Pass a path to `ImageProbe::detectFormatFile($path)` or `ImageProbe::probeFile($path)`. For an open binary stream, use `detectFormatStream($stream)` or `probeStream($stream)`.

```php
$info = ImageProbe::probeFile('scan.tif');
$stream = fopen('scan.tif', 'rb');
try {
    $format = ImageProbe::detectFormatStream($stream);
} finally {
    fclose($stream);
}
```

Seekable streams are read from the beginning. Detection consumes up to 132 bytes. Metadata probing seeks to the fields it needs and may change the stream position. On a forward-only stream, both methods start at the current position. Probing consumes the remainder into a temporary stream that spills to disk for larger inputs. Caller-owned streams stay open, including after an error. Use synchronous, readable streams. A failed read or seek raises an exception, and a short file can still return partial metadata.

### Asynchronous probing

`ImageProbe::probeFileAsync($path)` opens a file through Amp's filesystem driver. `ImageProbe::probeAsync($stream)` takes an `Amp\ByteStream\ReadableStream`, including an already open `Amp\File\File`. Both return an `Amp\Future`. Call `await()` to receive the same `ImageInfo` as the synchronous API or propagate an exception. Composer installs the Amp dependencies.

```php
use Amp\CancelledException;
use Amp\TimeoutCancellation;
use Aspose\Imaging\Foss\ImageProbe;

$timeout = new TimeoutCancellation(5); // seconds
$pending = ImageProbe::probeFileAsync('scan.tif', $timeout);
try {
    $info = $pending->await();
} catch (CancelledException $e) {
    echo "Image probe timed out.";
}
```

Pass an optional `Amp\Cancellation` to either probe method to cancel the operation itself. Cancellation is checked before opening or rewinding, passed to pending reads, and observed between chunks and during metadata traversal. The probe closes files it opens. The caller retains ownership of supplied streams and should give each concurrent probe its own stream. Seekable Amp files are probed from the beginning. Other readable streams are consumed from their current position, with larger inputs buffered in a private temporary directory. For PHP stream resources, the synchronous entry point is `probeStream()`.

## Image metadata

Call `ImageProbe::probe($bytes)` to obtain a read-only `ImageInfo`. The `format` property holds the detected enum. The `width`, `height`, `bitDepth` and `frameCount` properties are independently nullable. When only the signature is available, the result still carries the format.

| Format | Metadata |
| --- | --- |
| JPEG | Width, height and sample precision from the first start-of-frame marker before scan data. A zero height is unknown. A readable frame header reports one frame. |
| PNG / APNG | Width, height and bit depth from IHDR. A complete eight-byte acTL payload and its CRC before IDAT supply the declared animation frame count. Reaching IDAT first indicates one frame. |
| GIF | Logical screen dimensions and the number of complete image descriptors found. A descriptor counts even when the following palette or image data is truncated. |
| WebP | Canvas dimensions from VP8, VP8L or VP8X. Static images report one frame. For animated VP8X, the reader counts ANMF chunks inside the declared RIFF boundary. A malformed or incomplete animation yields an unknown frame count. |
| AVIF / HEIC | Width and height from the first spatial extent property (`ispe`) associated with the primary item. If the association is unavailable, the reader uses the largest `ispe` by area. Bit depth and frame count are unknown. |
| TIFF | Width, height and bits per sample from the first image file directory. Each readable directory counts as one page. Traversal stops at a repeated offset or 65,536 directories. |
| DICOM | Columns, Rows and Bits Allocated from the data set. Supports Implicit VR Little Endian and Explicit VR Little and Big Endian. Other transfer syntax UIDs use explicit little-endian parsing. Scanning stops at Pixel Data or an undefined-length element. |
| DjVu | Page dimensions from INFO. Single-page documents report one page. Complete bundled documents count embedded DJVU pages and skip dictionaries and thumbnails. Indirect documents have an unknown page count. |
| BMP | Dimensions, bits per pixel and one frame. Supports OS/2 core headers and top-down images. |
| ICO | Dimensions and bits per pixel from the first directory entry, plus the declared image count. A zero dimension byte denotes 256 pixels. |
| PSD | Dimensions, bits per channel and one frame. |
| EMF | Dimensions from inclusive device bounds and one frame. |
| WMF | Placeable headers with nonzero units per inch give dimensions at 96 DPI and one frame. Standard headers identify the format only. |

## Verification

Run `composer test` to check complete and truncated signatures, overlapping signatures, valid BMP header sizes and the boundaries of ISO file-type boxes. Metadata tests cover truncated headers, signed integer boundaries, JPEG marker traversal, PNG animation chunk ordering, GIF palettes and sub-blocks, WebP RIFF lengths and padding, TIFF directory chains in both byte orders, complete and truncated DjVu bundles, DICOM transfer syntaxes and element boundaries, and AVIF/HEIC property associations, extended box sizes and fallback dimensions. Stream tests exercise short reads, I/O failures, forward-only buffering and a PNG metadata offset beyond 4 GiB on 64-bit PHP. Detection and all metadata fields from bytes, paths, seekable streams and forward-only streams matched the pinned C# reference on all 7,133 inputs across the fourteen supported formats and unrecognized data.

Async tests cover short reads, cancellation before opening or rewinding, cancellation during reads, stream ownership and forwarding I/O errors. Both async entry points matched the C# reference on the same 7,133 inputs.

### Verify the Composer package

The release check passed on Linux with PHP 8.2.36, 8.3.37, 8.4.28, 8.5.13 and 8.6.0. Each runtime installed the Composer archive in a separate consumer project and matched all 7,133 reference cases through the byte, file, stream and asynchronous APIs. GitHub Actions repeats this check for each PHP branch.

To reproduce the check on Linux, use Composer 2, Git, the .NET 10 SDK and a local checkout of the C# repository. Run from the PHP project root. The first command generates the expected results from the pinned C# revision. The second installs and tests the archive, then saves the verified TAR at the optional output path.

```sh
verification/reference-cases.sh ../Aspose.Imaging.Foss > /tmp/imaging-reference.tsv
verification/check-package.sh /tmp/imaging-reference.tsv /tmp/aspose-imaging-foss.tar
```

## Porting milestones

| Stage | Deliverable | Acceptance check |
| --- | --- | --- |
| 1 (complete) | Composer package and format detection | Match the C# detector on all formats, partial headers and signature conflicts. |
| 2 (complete) | Optional metadata fields and fixed-layout formats | Verify dimensions, depth and counts for BMP, ICO, PSD, EMF and WMF, including missing or out-of-range values. |
| 3 (complete) | JPEG and PNG/APNG metadata | Verify marker lengths, deferred JPEG height and PNG animation counts. |
| 4 (complete) | GIF and WebP metadata | Verify palettes, sub-blocks, RIFF padding and truncated animation frames. |
| 5 (complete) | TIFF and DjVu documents | Check both byte orders, TIFF directory cycles and bundled document page counts. |
| 6 (complete) | DICOM metadata | Check transfer syntax, dimensions and Bits Allocated. Stop scanning at Pixel Data. |
| 7 (complete) | AVIF and HEIC metadata | Resolve primary item associations and fallback dimensions. Test extended box sizes and integer boundaries. |
| 8 (complete) | Paths and synchronous stream resources | Match the byte API on seekable and forward-only inputs, short reads, errors and large offsets. |
| 9 (complete) | Asynchronous probing and cancellation | Verify cancellation before and during reads, stream lifetime and equivalence with synchronous probing. |
| 10 (complete) | Package and release verification | Install the packaged library in a separate Composer project and compare its public API with the C# corpus across supported PHP versions. |
