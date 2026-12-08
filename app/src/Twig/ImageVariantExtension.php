<?php

namespace App\Twig;

use Symfony\Component\HttpKernel\KernelInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Returns the path of a pre-generated responsive WebP variant when it exists,
 * and falls back to the original image otherwise.
 */
final class ImageVariantExtension extends AbstractExtension
{
    public function __construct(private readonly KernelInterface $kernel)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('image_variant', [$this, 'imageVariant']),
        ];
    }

    public function imageVariant(?string $filename, int $width): string
    {
        if (null === $filename || '' === $filename) {
            return '';
        }

        $filename = basename($filename);
        $base = pathinfo($filename, \PATHINFO_FILENAME);
        $variant = sprintf('img/optimized/%s-%d.webp', $base, $width);

        if (is_file($this->kernel->getProjectDir().'/assets/'.$variant)) {
            return $variant;
        }

        return 'img/'.$filename;
    }
}
