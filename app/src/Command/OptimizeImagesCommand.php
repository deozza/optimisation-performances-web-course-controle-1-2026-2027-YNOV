<?php

namespace App\Command;

use App\Image\ImageVariantManifest;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

/**
 * Generates resized WebP versions of the guitar photos.
 *
 * The originals are camera files (up to 6000x4000 px, ~19 MB each) while the
 * page displays them at most ~800 px wide (and 56 px tall for thumbnails).
 * Variants are written to public/media/{width}/{name}.webp, where the web
 * server serves them directly (no PHP), and indexed in a manifest.
 *
 * Run it once at deploy time (it is incremental: existing variants are kept).
 */
#[AsCommand(name: 'app:images:optimize', description: 'Generate responsive WebP variants of the carousel images')]
final class OptimizeImagesCommand extends Command
{
    public function __construct(
        private readonly ImageVariantManifest $manifest,
        #[Autowire('%kernel.project_dir%/assets/img')]
        private readonly string $sourceDir,
        #[Autowire('%kernel.project_dir%/public/media')]
        private readonly string $outputDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('quality', null, InputOption::VALUE_REQUIRED, 'WebP quality (0-100)', '78')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Regenerate variants that already exist');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!\function_exists('imagewebp') || !(imagetypes() & IMG_JPG)) {
            $io->error('GD must be compiled with JPEG and WebP support (see Dockerfile: docker-php-ext-configure gd --with-jpeg --with-webp).');

            return Command::FAILURE;
        }

        // Camera originals are up to 24 Mpx: ~100 MB once decoded by GD.
        ini_set('memory_limit', '1G');

        $quality = (int) $input->getOption('quality');
        $force = (bool) $input->getOption('force');
        $fs = new Filesystem();
        $entries = [];
        $bytesIn = 0;
        $bytesOut = 0;

        $finder = (new Finder())->files()->in($this->sourceDir)->name('/\.(jpe?g|png|webp|gif)$/i')->sortByName();
        $io->progressStart(\count($finder));

        foreach ($finder as $file) {
            $io->progressAdvance();
            $name = $file->getFilename();

            $size = @getimagesize($file->getPathname());
            if (false === $size) {
                $io->warning(\sprintf('Skipping unreadable image "%s".', $name));
                continue;
            }

            [$srcWidth, $srcHeight] = $size;
            $orientation = $this->readOrientation($file->getPathname(), $size[2]);
            $swap = $orientation >= 5; // 5-8: the picture is stored rotated by 90°.
            [$width, $height] = $swap ? [$srcHeight, $srcWidth] : [$srcWidth, $srcHeight];

            // Never upscale: widths larger than the original are clamped to it.
            $targets = array_values(array_unique(array_map(static fn (int $w): int => min($w, $width), ImageVariantManifest::WIDTHS)));
            rsort($targets);

            $variants = [];
            $source = null;
            $basename = pathinfo($name, PATHINFO_FILENAME);

            foreach ($targets as $targetWidth) {
                $relative = \sprintf('media/%d/%s.webp', $targetWidth, $basename);
                $variants[$targetWidth] = '/'.$relative;
                $destination = $this->outputDir.'/'.$targetWidth.'/'.$basename.'.webp';

                if (!$force && is_file($destination)) {
                    $bytesOut += filesize($destination);
                    continue;
                }

                // Decode the (huge) original only once, and only if needed.
                $source ??= imagecreatefromstring((string) file_get_contents($file->getPathname()));
                if (false === $source) {
                    $io->warning(\sprintf('GD cannot decode "%s".', $name));
                    break;
                }

                $targetHeight = max(1, (int) round($height * $targetWidth / $width));
                // Resize in the stored orientation, then rotate the (small) result.
                [$resizeW, $resizeH] = $swap ? [$targetHeight, $targetWidth] : [$targetWidth, $targetHeight];

                $resized = imagecreatetruecolor($resizeW, $resizeH);
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                imagecopyresampled($resized, $source, 0, 0, 0, 0, $resizeW, $resizeH, $srcWidth, $srcHeight);
                $resized = $this->applyOrientation($resized, $orientation);

                $fs->mkdir(\dirname($destination));
                imagewebp($resized, $destination, $quality);
                imagedestroy($resized);
                $bytesOut += filesize($destination);
            }

            if ($source instanceof \GdImage) {
                imagedestroy($source);
            }

            $bytesIn += $file->getSize();
            $entries[$name] = ['width' => $width, 'height' => $height, 'variants' => $variants];
        }

        $io->progressFinish();
        $this->manifest->save($entries);

        $io->success(\sprintf(
            '%d images processed: originals %.1f MB -> all WebP variants %.1f MB. Manifest written.',
            \count($entries),
            $bytesIn / 1048576,
            $bytesOut / 1048576,
        ));

        return Command::SUCCESS;
    }

    private function readOrientation(string $path, int $type): int
    {
        if (IMAGETYPE_JPEG !== $type || !\function_exists('exif_read_data')) {
            return 1;
        }

        $exif = @exif_read_data($path, 'IFD0');

        return \is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
    }

    /**
     * Applies the EXIF orientation so that the WebP (which has no EXIF) is displayed upright.
     * imagerotate() angles are counter-clockwise.
     */
    private function applyOrientation(\GdImage $image, int $orientation): \GdImage
    {
        $rotation = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => 270,
            default => 0,
        };

        if (0 !== $rotation) {
            $rotated = imagerotate($image, $rotation, 0);
            imagedestroy($image);
            $image = $rotated;
        }

        match ($orientation) {
            2 => imageflip($image, IMG_FLIP_HORIZONTAL),
            4, 5, 7 => imageflip($image, IMG_FLIP_VERTICAL),
            default => null,
        };

        return $image;
    }
}
