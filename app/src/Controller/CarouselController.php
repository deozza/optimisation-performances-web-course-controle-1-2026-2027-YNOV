<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    public function index(GalaxyRepository $galaxyRepository): Response
    {
        $response = $this->render('carousel/index.html.twig', [
            'carousel' => $galaxyRepository->findCarousel(),
        ]);

        // Cache HTTP : le navigateur/CDN peut resservir la page 5 minutes sans solliciter le VPS
        $response->setPublic();
        $response->setMaxAge(300);

        return $response;
    }
}
