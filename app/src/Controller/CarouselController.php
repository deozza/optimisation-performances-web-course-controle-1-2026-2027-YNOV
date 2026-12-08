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
            'carousel' => $galaxyRepository->findCarouselItems(),
        ]);

        // Le contenu change rarement : on autorise le navigateur et un éventuel
        // reverse proxy / CDN à garder la page en cache 10 minutes.
        $response->setPublic();
        $response->setMaxAge(600);
        $response->setSharedMaxAge(600);

        return $response;
    }
}
