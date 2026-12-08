<?php

declare(strict_types=1);

$projectDir = dirname(__DIR__);
$sourceDir = $projectDir . '/assets/img';
$outputDir = $projectDir . '/public/generated-images';

if (!extension_loaded('gd') || !function_exists('imagewebp') || !(gd_info()['WebP Support'] ?? false)) {
    fwrite(STDERR, "GD with WebP support is required to generate image variants.\n");
    exit(1);
}

if (!function_exists('exif_read_data')) {
    fwrite(STDERR, "The PHP EXIF extension is required to preserve JPEG orientation.\n");
    exit(1);
}

if (!is_dir($sourceDir)) {
    fwrite(STDERR, "Image source directory not found: {$sourceDir}\n");
    exit(1);
}

if (!is_dir($outputDir) && !mkdir($outputDir, 0775, true) && !is_dir($outputDir)) {
    fwrite(STDERR, "Unable to create output directory: {$outputDir}\n");
    exit(1);
}

$files = glob($sourceDir . '/*');
if ($files === false) {
    fwrite(STDERR, "Unable to read image source directory: {$sourceDir}\n");
    exit(1);
}

$generated = 0;
foreach ($files as $sourcePath) {
    if (!is_file($sourcePath) || !preg_match('/\.(jpe?g|png|webp)$/i', $sourcePath)) {
        continue;
    }

    $imageData = file_get_contents($sourcePath);
    if ($imageData === false) {
        throw new RuntimeException("Unable to read image: {$sourcePath}");
    }

    $image = @imagecreatefromstring($imageData);
    unset($imageData);
    if ($image === false) {
        throw new RuntimeException("Unable to decode image: {$sourcePath}");
    }

    $image = orientJpeg($image, $sourcePath);

    foreach (['display' => 1280, 'thumbnail' => 256] as $variant => $maxDimension) {
        $variantImage = resizeImage($image, $maxDimension);
        $outputPath = $outputDir . '/' . basename($sourcePath) . '.' . $variant . '.webp';
        $quality = $variant === 'thumbnail' ? 75 : 80;

        if (!imagewebp($variantImage, $outputPath, $quality)) {
            throw new RuntimeException("Unable to write image variant: {$outputPath}");
        }

        imagedestroy($variantImage);
        $generated++;
    }

    imagedestroy($image);
}

echo "Generated {$generated} WebP variants from " . count($files) . " source files.\n";

function orientJpeg(GdImage $image, string $sourcePath): GdImage
{
    if (!preg_match('/\.jpe?g$/i', $sourcePath)) {
        return $image;
    }

    $metadata = @exif_read_data($sourcePath);
    $orientation = (int) ($metadata['Orientation'] ?? 1);

    if (in_array($orientation, [2, 4], true)) {
        imageflip($image, $orientation === 2 ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
    } elseif (in_array($orientation, [3, 5, 6, 7, 8], true)) {
        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
        };
        $rotatedImage = imagerotate($image, $angle, 0);
        if ($rotatedImage === false) {
            throw new RuntimeException("Unable to rotate image: {$sourcePath}");
        }

        imagedestroy($image);
        $image = $rotatedImage;

        if (in_array($orientation, [5, 7], true)) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }
    }

    return $image;
}

function resizeImage(GdImage $image, int $maxDimension): GdImage
{
    $width = imagesx($image);
    $height = imagesy($image);
    $scale = min(1, $maxDimension / max($width, $height));
    $newWidth = max(1, (int) round($width * $scale));
    $newHeight = max(1, (int) round($height * $scale));
    $resizedImage = imagecreatetruecolor($newWidth, $newHeight);

    imagealphablending($resizedImage, false);
    imagesavealpha($resizedImage, true);
    $transparent = imagecolorallocatealpha($resizedImage, 0, 0, 0, 127);
    imagefill($resizedImage, 0, 0, $transparent);
    imagecopyresampled($resizedImage, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

    return $resizedImage;
}
