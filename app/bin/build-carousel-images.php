<?php

declare(strict_types=1);

// Offline build: GD never decodes an original during an HTTP request.
if (PHP_SAPI !== 'cli' || !extension_loaded('gd') || !function_exists('imagewebp') || !function_exists('exif_read_data')) {
    throw new RuntimeException('Run this build with PHP CLI, GD (JPEG, PNG, WebP) and EXIF.');
}

$root = dirname(__DIR__);
$output = $root.'/public/media/carousel';
if (!is_dir($output) && !mkdir($output, 0777, true) && !is_dir($output)) {
    throw new RuntimeException("Cannot create $output");
}

function openPhoto(string $path): GdImage
{
    // Two .JPG assets in the catalogue actually contain WebP data.
    $type = exif_imagetype($path);
    $image = match ($type) {
        IMAGETYPE_JPEG => imagecreatefromjpeg($path),
        IMAGETYPE_WEBP => imagecreatefromwebp($path),
        IMAGETYPE_PNG => imagecreatefrompng($path),
        default => throw new RuntimeException("Unsupported image format: $path"),
    };
    if (!$image) {
        throw new RuntimeException("Cannot decode $path");
    }

    // GD does not apply the camera's EXIF orientation when decoding JPEG.
    $orientation = $type === IMAGETYPE_JPEG ? (int) (@exif_read_data($path, 'IFD0')['Orientation'] ?? 1) : 1;
    if (in_array($orientation, [2, 4, 5, 7], true)) {
        imageflip($image, IMG_FLIP_HORIZONTAL);
    }
    return match ($orientation) {
        3, 4 => imagerotate($image, 180, 0),
        5, 8 => imagerotate($image, 90, 0),
        6, 7 => imagerotate($image, -90, 0),
        default => $image,
    };
}

function writeVariant(GdImage $source, int $width, string $path): void
{
    $height = max(1, (int) round(imagesy($source) * $width / imagesx($source)));
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
    $tmp = tempnam(dirname($path), 'build-');
    try {
        if (!imagewebp($image, $tmp, $width <= 160 ? 72 : 78) || !filesize($tmp)) {
            throw new RuntimeException("Cannot encode $path");
        }
        chmod($tmp, 0644);
        if (!rename($tmp, $path)) {
            throw new RuntimeException("Cannot publish $path");
        }
    } finally {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
}

$written = 0;
foreach (new DirectoryIterator($root.'/assets/img') as $file) {
    $extension = strtolower($file->getExtension());
    if (!$file->isFile() || !in_array($extension, ['jpg', 'jpeg', 'webp', 'png'], true)) {
        continue;
    }
    $source = null;
    foreach ([160, 480, 960] as $width) {
        // Include the original extension: a JPEG and a WebP may share the same UUID.
        $target = sprintf('%s/%s-%d.webp', $output, $file->getFilename(), $width);
        if (is_file($target) && filemtime($target) >= max($file->getMTime(), filemtime(__FILE__))) {
            continue;
        }
        $source ??= openPhoto($file->getPathname());
        writeVariant($source, $width, $target);
        ++$written;
    }
    unset($source);
}
printf("Carousel: %d WebP variants generated.\n", $written);
