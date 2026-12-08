<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpKernel\KernelInterface;

#[AsCommand(
    name: 'app:images:optimize',
    description: 'Generate responsive WebP variants (300w, 600w, 1200w) for carousel images.',
)]
final class OptimizeImagesCommand extends Command
{
    private const DEFAULT_WIDTHS = [300, 600, 1200];
    private const SUPPORTED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    public function __construct(private readonly KernelInterface $kernel)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('widths', null, InputOption::VALUE_REQUIRED, 'Comma separated widths', implode(',', self::DEFAULT_WIDTHS))
            ->addOption('quality', null, InputOption::VALUE_REQUIRED, 'WebP quality (1-100)', '75')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite existing variants')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'List files without writing anything');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // A 6000x4000 JPEG needs ~96 MB in GD before resizing. The default
        // 128 MB CLI limit is too tight when several images are decoded.
        ini_set('memory_limit', '512M');

        $io = new SymfonyStyle($input, $output);

        if (!\function_exists('imagewebp')) {
            $io->error('The GD extension is not available with WebP support. Install php-gd with libwebp.');

            return Command::FAILURE;
        }

        $sourceDir = $this->kernel->getProjectDir().'/assets/img';
        $targetDir = $sourceDir.'/optimized';

        if (!is_dir($sourceDir)) {
            $io->error(sprintf('Source directory "%s" does not exist.', $sourceDir));

            return Command::FAILURE;
        }

        if (!$input->getOption('dry-run') && !is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            $io->error(sprintf('Unable to create "%s".', $targetDir));

            return Command::FAILURE;
        }

        $widths = array_values(array_filter(array_map('intval', explode(',', (string) $input->getOption('widths')))));
        $quality = max(1, min(100, (int) $input->getOption('quality')));
        $force = (bool) $input->getOption('force');
        $dryRun = (bool) $input->getOption('dry-run');

        if ([] === $widths) {
            $io->error('At least one width is required.');

            return Command::FAILURE;
        }

        $generated = 0;
        $skipped = 0;
        $failed = 0;

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceDir, \FilesystemIterator::SKIP_DOTS)
        );

        /** @var \SplFileInfo $file */
        foreach ($files as $file) {
            if (!$file->isFile()) {
                continue;
            }

            // Never generate variants of variants.
            if (str_starts_with($file->getPathname(), $targetDir.\DIRECTORY_SEPARATOR)) {
                continue;
            }

            $extension = strtolower($file->getExtension());
            if (!\in_array($extension, self::SUPPORTED_EXTENSIONS, true)) {
                continue;
            }

            $base = $file->getBasename('.'.$file->getExtension());

            foreach ($widths as $width) {
                $target = sprintf('%s/%s-%d.webp', $targetDir, $base, $width);

                if (!$force && is_file($target)) {
                    ++$skipped;
                    continue;
                }

                if ($dryRun) {
                    $io->writeln(sprintf('%s -> %s', $file->getPathname(), $target));
                    ++$generated;
                    continue;
                }

                if ($this->generateVariant($file->getPathname(), $target, $width, $quality, $io)) {
                    ++$generated;
                } else {
                    ++$failed;
                }
            }
        }

        if ($dryRun) {
            $io->success(sprintf('%d variants would be generated.', $generated));

            return Command::SUCCESS;
        }

        $io->success(sprintf('%d variants generated, %d already present, %d failed.', $generated, $skipped, $failed));

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    private function generateVariant(string $source, string $target, int $width, int $quality, SymfonyStyle $io): bool
    {
        $contents = @file_get_contents($source);
        if (false === $contents) {
            $io->warning(sprintf('Unable to read "%s".', $source));

            return false;
        }

        $image = @imagecreatefromstring($contents);
        if (false === $image) {
            $io->warning(sprintf('Unsupported image "%s".', $source));

            return false;
        }

        $image = $this->fixOrientation($image, $source);
        $sourceWidth = imagesx($image);
        $sourceHeight = imagesy($image);

        if ($sourceWidth > $width) {
            $targetHeight = max(1, (int) round($sourceHeight * $width / $sourceWidth));
            $resized = imagescale($image, $width, $targetHeight, \IMG_BICUBIC);

            if (false !== $resized) {
                imagedestroy($image);
                $image = $resized;
            }
        }

        $success = imagewebp($image, $target, $quality);
        imagedestroy($image);

        if (!$success) {
            $io->warning(sprintf('Unable to write "%s".', $target));
        }

        return $success;
    }

    /**
     * @param \GdImage $image
     *
     * @return \GdImage
     */
    private function fixOrientation(\GdImage $image, string $source): \GdImage
    {
        if (!\function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($source);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if (0 === $angle) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);
        if (false === $rotated) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }
}
