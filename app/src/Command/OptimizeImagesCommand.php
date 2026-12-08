<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:images:optimize', description: 'Builds resized WebP variants of assets/img into public/media')]
final class OptimizeImagesCommand extends Command
{
    /** 240: thumbnails. 480, 960, 1440: main picture, picked by the browser through srcset. */
    private const WIDTHS = [240, 480, 960, 1440];
    private const QUALITY = 75;

    public function __construct(#[Autowire('%kernel.project_dir%')] private readonly string $projectDir)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        // The biggest originals are 6000x6000 pixels.
        ini_set('memory_limit', '512M');

        $targetDir = $this->projectDir.'/public/media';
        if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
            $io->error('Cannot create '.$targetDir);

            return Command::FAILURE;
        }

        $failed = [];
        foreach ($io->progressIterate(glob($this->projectDir.'/assets/img/*')) as $source) {
            if (!$this->optimize($source, $targetDir)) {
                $failed[] = basename($source);
            }
        }

        if ($failed) {
            $io->error(array_merge(['Unreadable pictures:'], $failed));

            return Command::FAILURE;
        }

        $io->success('Pictures are up to date.');

        return Command::SUCCESS;
    }

    private function optimize(string $source, string $targetDir): bool
    {
        $name = pathinfo($source, PATHINFO_FILENAME);
        $todo = array_filter(self::WIDTHS, static function (int $width) use ($source, $targetDir, $name) {
            $target = "$targetDir/$name-$width.webp";

            return !is_file($target) || filemtime($target) < filemtime($source);
        });
        if (!$todo) {
            return true;
        }

        $image = @imagecreatefromstring(file_get_contents($source));
        if (false === $image) {
            return false;
        }
        imagepalettetotruecolor($image);

        // Camera pictures store their rotation in EXIF, which is lost in the new file.
        $exif = \IMAGETYPE_JPEG === exif_imagetype($source) ? @exif_read_data($source) : false;
        $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;

        $sourceWidth = imagesx($image);
        $sourceHeight = imagesy($image);
        $displayedWidth = 90 === abs($angle) ? $sourceHeight : $sourceWidth;

        foreach ($todo as $width) {
            $ratio = min(1, $width / $displayedWidth);
            $newWidth = max(1, (int) round($sourceWidth * $ratio));
            $newHeight = max(1, (int) round($sourceHeight * $ratio));

            $resized = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $sourceWidth, $sourceHeight);

            if (0 !== $angle) {
                $resized = imagerotate($resized, $angle, 0);
                imagesavealpha($resized, true);
            }

            imagewebp($resized, "$targetDir/$name-$width.webp", self::QUALITY);
        }

        return true;
    }
}
