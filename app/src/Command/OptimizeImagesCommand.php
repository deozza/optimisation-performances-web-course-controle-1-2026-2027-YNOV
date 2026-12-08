<?php

namespace App\Command;

use App\Image\ImageVariants;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Generates web-sized WebP copies of the original photos (to run once per deploy / new upload).
 *
 * The page used to send the camera originals (up to 6000x4000 px, 19 MB) even for 56 px high
 * thumbnails. Browsers now download a variant close to the size the image is displayed at.
 */
#[AsCommand(name: 'app:images:optimize', description: 'Generates resized WebP variants of the carousel photos')]
final class OptimizeImagesCommand extends Command
{
    private const SOURCE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    public function __construct(private readonly ImageVariants $variants)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('quality', null, InputOption::VALUE_REQUIRED, 'WebP quality (0-100)', '75')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Regenerate the variants that already exist');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!\function_exists('imagewebp') || !(imagetypes() & \IMG_JPG)) {
            $io->error('The GD extension must be compiled with JPEG and WebP support (see Dockerfile).');

            return Command::FAILURE;
        }

        // A decoded 24 Mpx photo needs ~100 MB of RAM, rotating it temporarily doubles that.
        ini_set('memory_limit', '1G');

        $quality = (int) $input->getOption('quality');
        $force = (bool) $input->getOption('force');
        $previous = $force ? [] : $this->variants->manifest();
        $manifest = [];
        $sourceBytes = 0;
        $generated = 0;

        $sources = array_values(array_filter(
            glob($this->variants->sourceDir.'/*') ?: [],
            static fn (string $path) => \in_array(strtolower(pathinfo($path, \PATHINFO_EXTENSION)), self::SOURCE_EXTENSIONS, true),
        ));

        foreach ($io->progressIterate($sources) as $path) {
            $key = ImageVariants::key($path);
            $sourceBytes += filesize($path);

            if (isset($previous[$key]) && $this->allVariantsExist($key, $previous[$key])) {
                $manifest[$key] = $previous[$key];
                continue;
            }

            $manifest[$key] = $this->generateVariants($this->load($path), $key, $quality);
            ++$generated;
        }

        ksort($manifest);
        file_put_contents($this->variants->manifestPath(), json_encode($manifest, \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR)."\n");

        $variantBytes = 0;
        foreach ($manifest as $key => $sizes) {
            foreach (array_keys($sizes) as $width) {
                $variantBytes += filesize($this->variants->filePath($key, $width));
            }
        }

        $io->success(sprintf(
            '%d photos processed (%d regenerated): originals %.1f MB, all WebP variants %.1f MB.',
            \count($manifest),
            $generated,
            $sourceBytes / 1e6,
            $variantBytes / 1e6,
        ));

        return Command::SUCCESS;
    }

    /**
     * @param array<int, array{int, int}> $sizes
     */
    private function allVariantsExist(string $key, array $sizes): bool
    {
        foreach (array_keys($sizes) as $width) {
            if (!is_file($this->variants->filePath($key, $width))) {
                return false;
            }
        }

        return true;
    }

    private function load(string $path): \GdImage
    {
        $image = imagecreatefromstring(file_get_contents($path));
        if (false === $image) {
            throw new \RuntimeException(sprintf('Unable to decode "%s".', $path));
        }

        // Cameras store portrait photos sideways plus an EXIF "Orientation" flag. Browsers apply
        // that flag when they display the original, GD does not: apply it before resizing.
        $orientation = 1;
        if (\function_exists('exif_read_data') && \IMAGETYPE_JPEG === exif_imagetype($path)) {
            $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        }

        if (\in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, 4 === $orientation ? \IMG_FLIP_VERTICAL : \IMG_FLIP_HORIZONTAL);
        }

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            5, 8 => imagerotate($image, 90, 0),   // GD angles are counter-clockwise
            6, 7 => imagerotate($image, -90, 0),
            default => $image,
        };

        return $rotated ?: throw new \RuntimeException(sprintf('Unable to rotate "%s".', $path));
    }

    /**
     * Writes one WebP per target width, never upscaling, and returns their real dimensions.
     * A 900 px wide photo gives media/240 (240 px), media/640 (640 px) and media/1024 (900 px).
     *
     * @return array<int, array{int, int}> target width => [real width, real height], smallest first
     */
    private function generateVariants(\GdImage $source, string $key, int $quality): array
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);

        $targets = [];
        foreach (ImageVariants::WIDTHS as $target) {
            $targets[$target] = min($target, $sourceWidth);
            if ($target >= $sourceWidth) {
                break; // the photo is too small for the bigger targets
            }
        }
        krsort($targets);

        $sizes = [];
        $previous = $source;
        foreach ($targets as $target => $width) {
            $height = max(1, (int) round($sourceHeight * $width / $sourceWidth));
            $variant = imagecreatetruecolor($width, $height);
            imagealphablending($variant, false);
            imagesavealpha($variant, true);
            // Each variant is resampled from the previous (bigger) one: much faster than always
            // starting again from the 24 Mpx original, with no visible quality loss.
            imagecopyresampled($variant, $previous, 0, 0, 0, 0, $width, $height, imagesx($previous), imagesy($previous));

            $file = $this->variants->filePath($key, $target);
            if (!is_dir(\dirname($file))) {
                mkdir(\dirname($file), 0775, true);
            }
            if (!imagewebp($variant, $file, $quality)) {
                throw new \RuntimeException(sprintf('Unable to write "%s".', $file));
            }

            $sizes[$target] = [$width, $height];
            $previous = $variant;
        }

        ksort($sizes);

        return $sizes;
    }
}
