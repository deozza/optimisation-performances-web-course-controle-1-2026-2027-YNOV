<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:generate-images', description: 'Crée les copies WebP redimensionnées des images du carousel')]
final class GenerateImagesCommand extends Command
{
    // 200 : miniatures, 640 : grande image, 1200 : grande image sur écran haute densité
    private const WIDTHS = [200, 640, 1200];
    private const QUALITY = 80;

    public function __construct(
        private Connection $connection,
        #[Autowire('%kernel.project_dir%/assets/img')]
        private string $imageDir,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Les photos d'origine font jusqu'à plusieurs dizaines de mégapixels
        ini_set('memory_limit', '512M');

        $outputDir = $this->imageDir . '/optimized';
        if (!is_dir($outputDir)) {
            mkdir($outputDir);
        }

        // Uniquement les images affichées par le carousel
        $filenames = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT f.filename_disk
             FROM galaxy g
             INNER JOIN modeles_files mf ON mf.modeles_id = g.modele
             INNER JOIN directus_files f ON f.id = mf.directus_files_id'
        );

        foreach ($io->progressIterate($filenames) as $filename) {
            $this->generate($this->imageDir . '/' . $filename, $outputDir);
        }

        $io->success(count($filenames) . ' images traitées.');

        return Command::SUCCESS;
    }

    private function generate(string $source, string $outputDir): void
    {
        $name = pathinfo($source, PATHINFO_FILENAME);
        $image = null;

        foreach (self::WIDTHS as $width) {
            $target = $outputDir . '/' . $name . '-' . $width . '.webp';
            if (is_file($target)) {
                continue;
            }

            // L'original n'est ouvert que s'il manque au moins une copie
            $image ??= $this->open($source);

            // On ne grandit jamais une image plus petite que la largeur demandée
            $newWidth = min($width, imagesx($image));
            $newHeight = (int) round(imagesy($image) * $newWidth / imagesx($image));

            $copy = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($copy, false);
            imagesavealpha($copy, true);
            imagecopyresampled($copy, $image, 0, 0, 0, 0, $newWidth, $newHeight, imagesx($image), imagesy($image));
            imagewebp($copy, $target, self::QUALITY);
        }
    }

    private function open(string $source): \GdImage
    {
        $image = imagecreatefromstring(file_get_contents($source));

        // Les photos d'appareil indiquent leur orientation à part, il faut l'appliquer
        $exif = @exif_read_data($source);
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : imagerotate($image, $angle, 0);
    }
}
