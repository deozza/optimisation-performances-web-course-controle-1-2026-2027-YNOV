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
        // Tout le contenu de la page est récupéré en 2 requêtes SQL (voir GalaxyRepository::findCarousel),
        // au lieu des boucles qui faisaient 164 requêtes.
        return $this->render('carousel/index.html.twig', [
            'carousel' => $galaxyRepository->findCarousel(),
        ]);
    }
}
