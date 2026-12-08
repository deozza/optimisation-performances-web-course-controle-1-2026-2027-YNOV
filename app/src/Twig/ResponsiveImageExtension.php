<?php

namespace App\Twig;

use App\Image\ImageVariants;
use Symfony\Component\Asset\Packages;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * responsive_image('photo.JPG', [640, 1024, 1600]) returns what an <img> tag needs (src, srcset,
 * width, height) to let the browser download the smallest WebP variant that is sharp enough.
 */
final class ResponsiveImageExtension extends AbstractExtension
{
    public function __construct(
        private readonly ImageVariants $variants,
        private readonly Packages $packages,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('responsive_image', $this->responsiveImage(...)),
        ];
    }

    /**
     * @param list<int> $targets the variant widths (see ImageVariants::WIDTHS) that make sense for
     *                           this display slot, e.g. [240] for a thumbnail
     *
     * @return array{src: string, srcset: string, width: int, height: int}|null null when the
     *                                                                          variants were not generated
     */
    public function responsiveImage(string $filename, array $targets): ?array
    {
        // target width => [real width, real height]; a small photo is never upscaled, so the
        // "1024" variant of a 900 px photo is 900 px wide.
        $available = $this->variants->variantsOf($filename);
        if ([] === $available) {
            return null;
        }
        // A tiny photo may not have the wanted targets at all: fall back to its biggest variant.
        $variants = array_intersect_key($available, array_flip($targets))
            ?: [array_key_last($available) => end($available)];

        $srcset = [];
        foreach ($variants as $target => [$width]) {
            $srcset[] = $this->packages->getUrl(ImageVariants::assetPath($filename, $target)).' '.$width.'w';
        }

        $largest = array_key_last($variants);
        [$width, $height] = $variants[$largest];

        return [
            'src' => $this->packages->getUrl(ImageVariants::assetPath($filename, $largest)),
            'srcset' => implode(', ', $srcset),
            'width' => $width,
            'height' => $height,
        ];
    }
}
