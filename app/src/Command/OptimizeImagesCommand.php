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
 * Génère des versions WebP redimensionnées des images originales.
 *
 * Les originaux (jusqu'à 19 Mo, 6000x4000 px) restent dans assets/img/.
 * Les versions optimisées sont écrites dans public/img/optimized/ :
 *   - {nom}-thumb.webp : 240 px de large  (vignettes)
 *   - {nom}-800.webp   : 800 px de large  (image principale, écrans standards)
 *   - {nom}-1600.webp  : 1600 px de large (image principale, écrans haute densité)
 *
 * Usage : php -d memory_limit=-1 bin/console app:images:optimize
 */
#[AsCommand(
    name: 'app:images:optimize',
    description: 'Redimensionne et convertit les images du carousel en WebP',
)]
class OptimizeImagesCommand extends Command
{
    public const SIZES = ['thumb' => 240, '800' => 800, '1600' => 1600];

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    )
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('quality', null, InputOption::VALUE_REQUIRED, 'Qualité WebP (0-100)', 75)
            ->addOption('force', null, InputOption::VALUE_NONE, 'Régénère les images déjà présentes');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $sourceDir = $this->projectDir.'/assets/img';
        $targetDir = $this->projectDir.'/public/img/optimized';
        $quality = (int) $input->getOption('quality');
        $force = (bool) $input->getOption('force');

        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }

        $files = array_values(array_filter(
            scandir($sourceDir),
            fn (string $f) => preg_match('/\.(jpe?g|png|webp)$/i', $f) === 1
        ));

        $before = 0;
        $after = 0;
        $io->progressStart(count($files));

        foreach ($files as $file) {
            $sourcePath = $sourceDir.'/'.$file;
            $name = pathinfo($file, PATHINFO_FILENAME);
            $before += filesize($sourcePath);

            $image = null;
            foreach (self::SIZES as $suffix => $width) {
                $targetPath = sprintf('%s/%s-%s.webp', $targetDir, $name, $suffix);

                if (!$force && is_file($targetPath)) {
                    $after += filesize($targetPath);
                    continue;
                }

                $image ??= $this->load($sourcePath);
                if ($image === null) {
                    $io->warning("Format non supporté : $file");
                    continue 2;
                }

                // On n'agrandit jamais une image plus petite que la cible
                $resized = imagescale($image, min($width, imagesx($image)));
                imagewebp($resized, $targetPath, $quality);
                imagedestroy($resized);
                $after += filesize($targetPath);
            }

            if ($image !== null) {
                imagedestroy($image);
            }
            $io->progressAdvance();
        }

        $io->progressFinish();
        $io->success(sprintf(
            '%d images traitées : %s Mo d\'originaux -> %s Mo de WebP (toutes tailles confondues)',
            count($files),
            round($before / 1e6, 1),
            round($after / 1e6, 1)
        ));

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

        if ($image === false) {
            return null;
        }

        return $this->fixOrientation($image, $path);
    }

    /**
     * Les photos prises au téléphone sont souvent stockées "couchées" avec une
     * balise EXIF qui indique la rotation. GD l'ignore : on l'applique à la main.
     */
    private function fixOrientation(\GdImage $image, string $path): \GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);
        imagedestroy($image);

        return $rotated;
    }
}
