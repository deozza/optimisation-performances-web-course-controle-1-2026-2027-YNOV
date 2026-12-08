<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Génère des versions WebP redimensionnées des photos originales.
 *
 * media/originals/{uuid}.JPG  ->  assets/img/opt/{uuid}-320.webp
 *                                 assets/img/opt/{uuid}-640.webp
 *                                 assets/img/opt/{uuid}-1280.webp
 *                                 assets/img/opt/{uuid}-thumb.webp
 */
#[AsCommand(name: 'app:images:optimize', description: 'Redimensionne et convertit les images du carousel en WebP')]
final class OptimizeImagesCommand extends Command
{
    /** Largeurs générées pour l'image principale (utilisées dans le srcset). */
    public const WIDTHS = [320, 640, 1280];

    /** Hauteur des miniatures (2x les 56px affichés, pour les écrans retina). */
    public const THUMB_HEIGHT = 112;

    private const QUALITY = 75;

    public function __construct(
        #[Autowire('%kernel.project_dir%/media/originals')] private readonly string $sourceDir,
        #[Autowire('%kernel.project_dir%/assets/img/opt')] private readonly string $targetDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Regénère les images déjà existantes');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        ini_set('memory_limit', '1G'); // certaines photos font 6000x4000 px

        if (!is_dir($this->targetDir)) {
            mkdir($this->targetDir, 0775, true);
        }

        $files = glob($this->sourceDir.'/*.{jpg,JPG,jpeg,png,webp}', GLOB_BRACE) ?: [];
        $io->progressStart(count($files));

        foreach ($files as $path) {
            $name = pathinfo($path, PATHINFO_FILENAME);
            $thumbPath = sprintf('%s/%s-thumb.webp', $this->targetDir, $name);
            $targets = array_map(fn (int $w) => sprintf('%s/%s-%d.webp', $this->targetDir, $name, $w), self::WIDTHS);
            $targets[] = $thumbPath;

            if (!$input->getOption('force') && [] === array_filter($targets, fn (string $t) => !file_exists($t))) {
                $io->progressAdvance();
                continue;
            }

            $image = $this->load($path);
            if (null === $image) {
                $io->warning('Image illisible : '.$path);
                continue;
            }

            foreach (self::WIDTHS as $width) {
                $this->save($this->resizeToWidth($image, $width), sprintf('%s/%s-%d.webp', $this->targetDir, $name, $width));
            }

            $thumbWidth = (int) round(imagesx($image) * self::THUMB_HEIGHT / imagesy($image));
            $this->save($this->resizeToWidth($image, $thumbWidth), $thumbPath);

            $io->progressAdvance();
        }

        $io->progressFinish();
        $io->success(sprintf('%d images optimisées dans %s', count($files), $this->targetDir));

        return Command::SUCCESS;
    }

    private function load(string $path): ?\GdImage
    {
        $image = @imagecreatefromstring(file_get_contents($path));
        if (false === $image) {
            return null;
        }

        // Les photos de téléphone sont souvent stockées "couchées" avec un tag EXIF d'orientation
        $orientation = @exif_read_data($path)['Orientation'] ?? 1;
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return 0 === $angle ? $image : imagerotate($image, $angle, 0);
    }

    private function resizeToWidth(\GdImage $image, int $width): \GdImage
    {
        // Pas d'agrandissement si l'original est plus petit
        $width = min($width, imagesx($image));

        return imagescale($image, $width, -1, IMG_BICUBIC);
    }

    private function save(\GdImage $image, string $path): void
    {
        imagewebp($image, $path, self::QUALITY);
    }
}
