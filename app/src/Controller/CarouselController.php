<?php

namespace App\Controller;

use App\Repository\CarouselRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class CarouselController extends AbstractController
{
    private const CACHE_TTL = 3600;

    #[Route('/carousel', name: 'app_carousel')]
    public function index(Request $request, CarouselRepository $carouselRepository, CacheInterface $cache): Response
    {
        // La base n'est interrogée qu'une fois par heure
        $carousel = $cache->get('carousel', function (ItemInterface $item) use ($carouselRepository): array {
            $item->expiresAfter(self::CACHE_TTL);

            return $carouselRepository->findCarousel();
        });

        $response = $this->render('carousel/index.html.twig', [
            'carousel' => $carousel,
        ]);

        // Cache HTTP : 5 minutes, puis revalidation avec l'ETag (réponse 304 sans contenu)
        $response->setPublic();
        $response->setMaxAge(300);
        $response->setEtag(hash('xxh128', $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
