<?php

namespace App\Service;

use App\Repository\GalaxyRepository;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Builds the carousel view model and keeps it in the application cache,
 * so that most requests do not hit PostgreSQL at all.
 *
 * Invalidate manually after a content change with:
 *   bin/console cache:pool:delete cache.app carousel.v1
 */
final class CarouselProvider
{
    public const CACHE_KEY = 'carousel.v1';
    private const TTL = 3600;

    public function __construct(
        private readonly GalaxyRepository $galaxyRepository,
        private readonly CacheInterface $cache,
    ) {
    }

    /**
     * @return list<array{title: string, description: string, alt: string, files: list<string>}>
     */
    public function getCarousel(): array
    {
        return $this->cache->get(self::CACHE_KEY, function (ItemInterface $item): array {
            $item->expiresAfter(self::TTL);

            return $this->build();
        });
    }

    private function build(): array
    {
        $carousel = [];

        foreach ($this->galaxyRepository->findCarouselRows() as $row) {
            $id = $row['galaxy_id'];

            $carousel[$id] ??= [
                'title' => $row['title'],
                'description' => $row['description'],
                // Plain-text version of the (HTML) title, used for the images "alt" attribute.
                'alt' => trim(html_entity_decode(strip_tags($row['title']), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'files' => [],
            ];

            if (null !== $row['filename_disk']) {
                $carousel[$id]['files'][] = $row['filename_disk'];
            }
        }

        return array_values($carousel);
    }
}
