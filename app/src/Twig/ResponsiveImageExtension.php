<?php

namespace App\Twig;

use App\Image\ImageVariantManifest;
use Symfony\Component\Asset\Packages;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig helper: `responsive_image(filename, preferredWidth, maxWidth)` returns the
 * attributes needed for an optimized <img> tag (src, srcset, width, height).
 *
 * If the variants have not been generated yet it falls back to the original
 * file, so the page never breaks.
 */
final class ResponsiveImageExtension extends AbstractExtension
{
    public function __construct(
        private readonly ImageVariantManifest $manifest,
        private readonly Packages $packages,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('responsive_image', $this->responsiveImage(...))];
    }

    /**
     * @return array{src: string, srcset: ?string, width: ?int, height: ?int}
     */
    public function responsiveImage(string $filename, int $preferredWidth = 960, ?int $maxWidth = null): array
    {
        $entry = $this->manifest->get($filename);

        if (null === $entry || [] === $entry['variants']) {
            return ['src' => $this->packages->getUrl('img/'.$filename), 'srcset' => null, 'width' => null, 'height' => null];
        }

        $variants = $entry['variants'];
        ksort($variants);

        // Small renderings (thumbnails) never need the large files: keep the srcset short.
        if (null !== $maxWidth) {
            $variants = array_filter($variants, static fn (int $width): bool => $width <= $maxWidth, ARRAY_FILTER_USE_KEY) ?: [array_key_first($variants) => reset($variants)];
        }

        // Smallest variant at least as wide as requested, otherwise the largest one.
        $src = end($variants);
        foreach ($variants as $width => $path) {
            if ($width >= $preferredWidth) {
                $src = $path;
                break;
            }
        }

        $srcset = [];
        foreach ($variants as $width => $path) {
            $srcset[] = $path.' '.$width.'w';
        }

        return [
            'src' => $src,
            'srcset' => implode(', ', $srcset),
            'width' => $entry['width'],
            'height' => $entry['height'],
        ];
    }
}
