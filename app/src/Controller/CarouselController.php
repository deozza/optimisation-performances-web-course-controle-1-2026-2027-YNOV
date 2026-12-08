<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    public function index(GalaxyRepository $galaxyRepository, CacheInterface $cache): Response
    {
        // Les données changent rarement : on les garde 1h en cache applicatif
        $carousel = $cache->get('carousel_items', function (ItemInterface $item) use ($galaxyRepository): array {
            $item->expiresAfter(3600);

            $carousel = [];
            foreach ($galaxyRepository->findCarouselRows() as $row) {
                $carousel[$row['id']] ??= [
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'files' => [],
                ];
                // "uuid.JPG" -> "uuid" : les versions optimisées sont en "uuid-{taille}.webp"
                $carousel[$row['id']]['files'][] = pathinfo($row['filename'], PATHINFO_FILENAME);
            }

            return array_values($carousel);
        });

        $response = $this->render('carousel/index.html.twig', [
            'carousel' => $carousel,
        ]);

        // Cache HTTP : le navigateur (ou un reverse proxy / CDN) peut réutiliser la page
        $response->setPublic();
        $response->setMaxAge(300);
        $response->setSharedMaxAge(3600);

        return $response;
    }
}
