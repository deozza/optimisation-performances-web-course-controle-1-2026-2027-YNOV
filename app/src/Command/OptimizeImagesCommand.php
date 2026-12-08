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
 * Convertit les photos originales (assets/img, JPG de 6000 px et jusqu'à 19 Mo)
 * en WebP redimensionnés et compressés, servis directement en statique depuis public/img :
 *  - public/img/<nom>.webp        : image principale (petit côté ramené à 1000 px)
 *  - public/img/thumbs/<nom>.webp : miniature (petit côté ramené à 200 px)
 *
 * Usage : php bin/console app:optimize-images [--force]
 */
#[AsCommand(
    name: 'app:optimize-images',
    description: 'Redimensionne et convertit les images du carousel en WebP',
)]
final class OptimizeImagesCommand extends Command
{
    private const MAIN_SHORT_SIDE = 1000;
    private const THUMB_SHORT_SIDE = 200;
    private const WEBP_QUALITY = 75;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    )
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Régénère aussi les images déjà converties');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = (bool) $input->getOption('force');

        // Une photo de 6000 x 4000 px décompressée occupe environ 120 Mo en mémoire.
        ini_set('memory_limit', '1G');

        $sourceDir = $this->projectDir . '/assets/img';
        $mainDir = $this->projectDir . '/public/img';
        $thumbDir = $mainDir . '/thumbs';

        foreach ([$mainDir, $thumbDir] as $dir) {
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }

        $files = glob($sourceDir . '/*.{jpg,JPG,jpeg,JPEG,png,PNG,webp,WEBP}', GLOB_BRACE) ?: [];
        $io->progressStart(count($files));

        $before = 0;
        $after = 0;
        $errors = [];

        foreach ($files as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME) . '.webp';
            $mainPath = $mainDir . '/' . $name;
            $thumbPath = $thumbDir . '/' . $name;
            $before += filesize($file);

            // Déjà converti lors d'un précédent lancement : on passe (sauf avec --force).
            if ($force || !is_file($mainPath) || !is_file($thumbPath)) {
                $image = $this->load($file);

                if ($image === null) {
                    $errors[] = basename($file);
                    $io->progressAdvance();
                    continue;
                }

                $this->saveResized($image, $mainPath, self::MAIN_SHORT_SIDE);
                $this->saveResized($image, $thumbPath, self::THUMB_SHORT_SIDE);
                unset($image); // libère tout de suite la mémoire de la grande image
            }

            $after += filesize($mainPath) + filesize($thumbPath);
            $io->progressAdvance();
        }

        $io->progressFinish();

        if ($errors !== []) {
            $io->warning('Images non converties : ' . implode(', ', $errors));
        }

        $io->success(sprintf(
            '%d images traitées : %.1f Mo avant -> %.1f Mo après (images + miniatures).',
            count($files),
            $before / 1_000_000,
            $after / 1_000_000,
        ));

        return Command::SUCCESS;
    }

    private function load(string $file): ?\GdImage
    {
        // On se fie au contenu réel du fichier et non à son extension :
        // certaines images nommées .JPG sont en réalité des WebP.
        $image = match (@getimagesize($file)[2] ?? null) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_PNG => @imagecreatefrompng($file),
            IMAGETYPE_WEBP => @imagecreatefromwebp($file),
            default => false,
        };

        if ($image === false) {
            return null;
        }

        // Les appareils photo enregistrent souvent l'image « couchée » avec une indication de rotation (EXIF).
        // Les navigateurs la redressent, mais pas GD : on applique donc la rotation nous-mêmes.
        $rotation = match ($this->readExifOrientation($file)) {
            3 => 180,
            6 => -90, // à tourner de 90° dans le sens des aiguilles d'une montre
            8 => 90,  // à tourner de 90° dans le sens inverse
            default => 0,
        };
        if ($rotation !== 0) {
            $image = imagerotate($image, $rotation, 0) ?: $image;
        }

        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    /**
     * Lit la valeur « Orientation » (tag EXIF 0x0112) d'un JPEG. Renvoie 1 (image droite) par défaut.
     * Lecture faite à la main car l'extension PHP exif n'est pas installée dans le conteneur.
     */
    private function readExifOrientation(string $file): int
    {
        $data = @file_get_contents($file, false, null, 0, 256 * 1024);
        if ($data === false || !str_starts_with($data, "\xFF\xD8")) {
            return 1; // pas un JPEG
        }

        $length = strlen($data);
        $offset = 2;

        // On parcourt les segments du JPEG jusqu'à trouver le bloc EXIF (APP1).
        while ($offset + 4 <= $length && $data[$offset] === "\xFF") {
            $marker = ord($data[$offset + 1]);
            $size = unpack('n', substr($data, $offset + 2, 2))[1];

            if ($marker === 0xE1 && substr($data, $offset + 4, 6) === "Exif\0\0") {
                $tiff = $offset + 10;
                $littleEndian = substr($data, $tiff, 2) === 'II';
                $readShort = fn (int $at): ?int => $at + 2 <= $length
                    ? unpack($littleEndian ? 'v' : 'n', substr($data, $at, 2))[1] : null;
                $readLong = fn (int $at): ?int => $at + 4 <= $length
                    ? unpack($littleEndian ? 'V' : 'N', substr($data, $at, 4))[1] : null;

                $ifd = $tiff + ($readLong($tiff + 4) ?? 0);
                $entries = $readShort($ifd) ?? 0;

                for ($i = 0; $i < $entries; $i++) {
                    $entry = $ifd + 2 + 12 * $i;
                    if ($readShort($entry) === 0x0112) {
                        return $readShort($entry + 8) ?? 1;
                    }
                }

                return 1;
            }

            if ($marker === 0xDA) {
                break; // début des données de l'image : plus de métadonnées après
            }

            $offset += 2 + $size;
        }

        return 1;
    }

    /**
     * Réduit l'image pour que son plus petit côté fasse au maximum $shortSide pixels
     * (les proportions sont conservées, une image déjà petite n'est jamais agrandie).
     */
    private function saveResized(\GdImage $image, string $path, int $shortSide): void
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $ratio = min(1, $shortSide / min($width, $height));

        $resized = $ratio < 1
            ? imagescale($image, (int) round($width * $ratio), (int) round($height * $ratio), IMG_BICUBIC)
            : $image;

        imagewebp($resized, $path, self::WEBP_QUALITY);
    }
}
