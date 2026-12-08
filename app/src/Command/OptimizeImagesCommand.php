<?php

namespace App\Command;

use App\Repository\GalaxyRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Génère les versions optimisées (WebP, plusieurs largeurs) des images du carrousel.
 *
 * Usage : php bin/console app:images:optimize [--force]
 *
 * Pour chaque image affichée sur /carousel, crée assets/optimized/<nom>-<largeur>.webp
 * pour les largeurs 160, 320, 640, 1024 et 1600 px. À relancer après l'ajout de nouvelles photos.
 * Nécessite l'extension GD compilée avec le support JPEG et WebP (voir Dockerfile).
 */
#[AsCommand(name: 'app:images:optimize', description: 'Génère les images WebP redimensionnées du carrousel')]
final class OptimizeImagesCommand extends Command
{
    public const WIDTHS = [160, 320, 640, 1024, 1600];
    private const QUALITY = 75;

    public function __construct(
        private readonly GalaxyRepository $galaxyRepository,
        #[Autowire('%kernel.project_dir%/assets/img')]
        private readonly string $imageDir,
        #[Autowire('%kernel.project_dir%/assets/optimized')]
        private readonly string $outDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Régénère même les fichiers déjà présents');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = (bool) $input->getOption('force');
        $outDir = $this->outDir;
        if (!is_dir($outDir)) {
            mkdir($outDir, 0775, true);
        }

        $filenames = [];
        foreach ($this->galaxyRepository->findForCarousel() as $item) {
            foreach ($item['files'] as $file) {
                $filenames[$file['filename_disk']] = $file['basename'];
            }
        }

        $io->progressStart(\count($filenames));
        foreach ($filenames as $filename => $basename) {
            $io->progressAdvance();
            $missing = array_filter(self::WIDTHS, fn (int $w) => $force || !is_file("$outDir/$basename-$w.webp"));
            if ([] === $missing) {
                continue;
            }

            $source = $this->load($this->imageDir.'/'.$filename);
            if (null === $source) {
                $io->warning("Image illisible : $filename");
                continue;
            }

            foreach ($missing as $width) {
                // On ne grossit jamais une image plus petite que la largeur demandée.
                $resized = imagescale($source, min($width, imagesx($source)), -1, IMG_BICUBIC);
                imagewebp($resized, "$outDir/$basename-$width.webp", self::QUALITY);
                imagedestroy($resized);
            }
            imagedestroy($source);
        }
        $io->progressFinish();
        $io->success(\count($filenames).' images traitées.');

        return Command::SUCCESS;
    }

    private function load(string $path): ?\GdImage
    {
        $image = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($path),
            'png' => @imagecreatefrompng($path),
            'webp' => @imagecreatefromwebp($path),
            default => false,
        };
        if (false === $image) {
            return null;
        }

        // Les photos d'appareil photo sont souvent stockées "couchées" avec une balise EXIF
        // d'orientation : on applique la rotation pour que la miniature soit dans le bon sens.
        if (\function_exists('exif_read_data') && \in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg'], true)) {
            $orientation = @exif_read_data($path)['Orientation'] ?? 1;
            $image = match ($orientation) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => $image,
            };
        }

        return $image;
    }
}
