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
 * Genere des versions redimensionnees en WebP des images de assets/img.
 *
 * Les originaux font en moyenne 16 Mpx (jusqu'a 19 Mo) alors qu'ils sont
 * affiches au maximum sur ~900px de large. Cette commande est a lancer une
 * fois apres l'import des images, puis a chaque ajout (ou via une tache cron).
 */
#[AsCommand(
    name: 'app:images:optimize',
    description: 'Genere les variantes WebP redimensionnees des images du carousel',
)]
final class OptimizeImagesCommand extends Command
{
    // largeurs utilisees dans les srcset du template carousel
    public const WIDTHS = [160, 320, 640, 960, 1440];

    public function __construct(
        #[Autowire('%kernel.project_dir%/assets/img')]
        private readonly string $sourceDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('quality', null, InputOption::VALUE_REQUIRED, 'Qualite WebP (0-100)', '75')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Regenere les variantes deja existantes');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!\function_exists('imagewebp')) {
            $io->error('GD est compile sans le support WebP (voir le Dockerfile).');

            return Command::FAILURE;
        }

        // une photo 6000x4000 decompressee prend environ 100 Mo en RAM
        ini_set('memory_limit', '1G');

        $targetDir = $this->sourceDir.'/optimized';
        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            $io->error(sprintf('Impossible de creer le dossier %s', $targetDir));

            return Command::FAILURE;
        }

        $quality = (int) $input->getOption('quality');
        $force = (bool) $input->getOption('force');
        $files = glob($this->sourceDir.'/*.{jpg,JPG,jpeg,JPEG,png,PNG,webp,WEBP}', GLOB_BRACE) ?: [];

        if ([] === $files) {
            $io->warning(sprintf('Aucune image trouvee dans %s', $this->sourceDir));

            return Command::SUCCESS;
        }

        $before = 0;
        $after = 0;
        $errors = 0;
        $io->progressStart(\count($files));

        foreach ($files as $file) {
            $before += filesize($file);
            $name = pathinfo($file, PATHINFO_FILENAME);

            $image = null;
            foreach (self::WIDTHS as $width) {
                $target = sprintf('%s/%s-%d.webp', $targetDir, $name, $width);

                if (!$force && is_file($target)) {
                    $after += filesize($target);
                    continue;
                }

                // on ne charge l'original qu'une fois et seulement si necessaire
                $image ??= $this->load($file);
                if (false === $image) {
                    ++$errors;
                    break;
                }

                // pas d'agrandissement si l'original est plus petit
                $resized = imagesx($image) > $width ? imagescale($image, $width, -1, IMG_BICUBIC) : $image;
                imagewebp($resized, $target, $quality);
                if ($resized !== $image) {
                    imagedestroy($resized);
                }
                $after += filesize($target);
            }

            if ($image instanceof \GdImage) {
                imagedestroy($image);
            }
            $io->progressAdvance();
        }

        $io->progressFinish();
        $io->table(['Images', 'Originaux', 'Toutes variantes WebP', 'Erreurs'], [[
            \count($files),
            sprintf('%.1f Mo', $before / 1e6),
            sprintf('%.1f Mo', $after / 1e6),
            $errors,
        ]]);

        return 0 === $errors ? Command::SUCCESS : Command::FAILURE;
    }

    private function load(string $file): \GdImage|false
    {
        $type = @exif_imagetype($file);

        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_PNG => @imagecreatefrompng($file),
            IMAGETYPE_WEBP => @imagecreatefromwebp($file),
            default => false,
        };

        if (false === $image) {
            return false;
        }

        if (IMAGETYPE_JPEG === $type) {
            $image = $this->fixOrientation($image, $file);
        }

        if (IMAGETYPE_PNG === $type) {
            imagepalettetotruecolor($image);
            imagealphablending($image, true);
            imagesavealpha($image, true);
        }

        return $image;
    }

    /**
     * Les photos d'appareil (Sony A7 ici) stockent la rotation dans l'EXIF,
     * que GD ignore : sans ca les photos verticales sortent couchees.
     */
    private function fixOrientation(\GdImage $image, string $file): \GdImage
    {
        if (!\function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($file);
        $angle = match ($exif['Orientation'] ?? 1) {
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
