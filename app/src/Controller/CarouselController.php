<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class CarouselController extends AbstractController
{
    // le contenu vient du back-office et change rarement
    private const DATA_TTL = 3600;
    private const HTTP_MAX_AGE = 300;
    private const HTTP_SHARED_MAX_AGE = 3600;

    #[Route('/carousel', name: 'app_carousel', methods: ['GET'])]
    public function index(Request $request, GalaxyRepository $galaxyRepository, CacheInterface $cache): Response
    {
        $carousel = $cache->get('carousel_items', function (ItemInterface $item) use ($galaxyRepository): array {
            $item->expiresAfter(self::DATA_TTL);

            return $galaxyRepository->findCarouselItems();
        });

        $response = $this->render('carousel/index.html.twig', [
            'carousel' => $carousel,
        ]);

        // cache navigateur + cache partage (CDN / reverse proxy)
        $response->setPublic();
        $response->setMaxAge(self::HTTP_MAX_AGE);
        $response->setSharedMaxAge(self::HTTP_SHARED_MAX_AGE);
        $response->setEtag(md5($response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
