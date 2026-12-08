<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    // The page is the same for every visitor and only changes when the shop edits its catalogue:
    // browsers may keep it 5 min, shared caches (Symfony HttpCache in prod, a CDN...) 1 hour.
    #[Route('/carousel', name: 'app_carousel', methods: ['GET'])]
    #[Cache(maxage: 300, smaxage: 3600, public: true)]
    public function index(GalaxyRepository $galaxyRepository): Response
    {
        return $this->render('carousel/index.html.twig', [
            'carousel' => $galaxyRepository->findCarouselItems(),
        ]);
    }
}
