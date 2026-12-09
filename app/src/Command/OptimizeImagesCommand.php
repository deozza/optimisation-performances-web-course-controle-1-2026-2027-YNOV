<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Génère à partir des originaux (assets/img, jusqu'à 19 Mo / 6000x4000) :
 *  - <nom>-lg.webp    : 1000 px de large, affichée en grand dans le carousel
 *  - <nom>-thumb.webp : 160 px de large, pour les miniatures
 */
#[AsCommand(name: 'app:optimize-images', description: 'Génère les variantes WebP redimensionnées des images du carousel')]
final class OptimizeImagesCommand extends Command
{
    private const SIZES = ['lg' => [1000, 78], 'thumb' => [160, 75]];

    public function __construct(private readonly string $projectDir)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        ini_set('memory_limit', '1G');

        $src = $this->projectDir.'/assets/img';
        $dst = $this->projectDir.'/assets/optimized';
        @mkdir($dst, 0775, true);

        $done = 0;
        foreach (glob($src.'/*.{jpg,jpeg,JPG,JPEG,png,PNG,webp}', GLOB_BRACE) as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME);
            if (is_file("$dst/$name-lg.webp") && is_file("$dst/$name-thumb.webp")) {
                continue;
            }
            $image = @imagecreatefromstring(file_get_contents($file));
            if (!$image) {
                $io->warning("Illisible : $file");
                continue;
            }
            // Corrige l'orientation EXIF (photos prises au téléphone)
            if (function_exists('exif_read_data') && preg_match('/jpe?g$/i', $file)) {
                $orientation = @exif_read_data($file)['Orientation'] ?? 1;
                $image = match ($orientation) {
                    3 => imagerotate($image, 180, 0),
                    6 => imagerotate($image, -90, 0),
                    8 => imagerotate($image, 90, 0),
                    default => $image,
                };
            }
            foreach (self::SIZES as $suffix => [$width, $quality]) {
                $resized = imagescale($image, min($width, imagesx($image)), -1, IMG_BICUBIC);
                imagewebp($resized, "$dst/$name-$suffix.webp", $quality);
                imagedestroy($resized);
            }
            imagedestroy($image);
            ++$done;
        }

        $io->success("$done image(s) optimisée(s) dans assets/optimized/");

        return Command::SUCCESS;
    }
}
