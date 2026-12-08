<?php

namespace App\Controller;

use App\Service\CarouselProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel', methods: ['GET', 'HEAD'])]
    public function index(Request $request, CarouselProvider $carouselProvider): Response
    {
        $response = $this->render('carousel/index.html.twig', [
            'carousel' => $carouselProvider->getCarousel(),
        ]);

        // The page is identical for every visitor: let browsers, proxies and a
        // CDN cache it, and answer "304 Not Modified" when nothing changed.
        $response->setPublic();
        $response->setMaxAge(300);
        $response->setSharedMaxAge(3600);
        $response->headers->addCacheControlDirective('stale-while-revalidate', 60);
        $response->setEtag(hash('xxh128', $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
