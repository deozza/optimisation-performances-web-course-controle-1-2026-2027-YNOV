<?php

namespace App\Image;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Knows where the resized WebP copies of the original photos live.
 *
 * The originals (assets/img) are camera files of 3 to 19 MB. `app:images:optimize` turns each of
 * them into a few WebP variants (public/media/{width}/{name}.webp) and records the real size of
 * every variant in public/media/manifest.json, so templates can build accurate srcset attributes.
 *
 * The variants live in public/ on purpose: the web server sends them as plain static files,
 * without booting Symfony for every image (which cost several seconds per photo before).
 */
final class ImageVariants
{
    /**
     * Widths generated for every photo, smallest first: thumbnails use 120/240 (1x/2x screens),
     * the main picture 640 to 1600. Run app:images:optimize --force after changing this list.
     */
    public const WIDTHS = [120, 240, 640, 800, 1024, 1600];

    /** @var array<string, array<int, array{int, int}>>|null */
    private ?array $manifest = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/assets/img')]
        public readonly string $sourceDir,
        #[Autowire('%kernel.project_dir%/public/media')]
        public readonly string $targetDir,
    ) {
    }

    /**
     * The original file name, extension included: assets/img contains both "<uuid>.JPG" and a
     * different, cropped "<uuid>.webp", which must not share the same variants.
     */
    public static function key(string $filename): string
    {
        return basename($filename);
    }

    /** Path of a variant relative to public/ (usable with asset()), e.g. media/640/<uuid>.JPG.webp */
    public static function assetPath(string $filename, int $width): string
    {
        return sprintf('media/%d/%s.webp', $width, self::key($filename));
    }

    public function filePath(string $filename, int $width): string
    {
        return $this->targetDir.'/'.substr(self::assetPath($filename, $width), \strlen('media/'));
    }

    public function manifestPath(): string
    {
        return $this->targetDir.'/manifest.json';
    }

    /**
     * @return array<int, array{int, int}> generated width => [width, height], smallest first
     */
    public function variantsOf(string $filename): array
    {
        return $this->manifest()[self::key($filename)] ?? [];
    }

    /**
     * @return array<string, array<int, array{int, int}>>
     */
    public function manifest(): array
    {
        if (null === $this->manifest) {
            $path = $this->manifestPath();
            $this->manifest = is_file($path)
                ? json_decode(file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR)
                : [];
        }

        return $this->manifest;
    }
}
