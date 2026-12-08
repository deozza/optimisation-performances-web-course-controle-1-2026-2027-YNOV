<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    public function index(Request $request, GalaxyRepository $galaxyRepository): Response
    {
        // Une seule requête SQL au lieu de 164 (voir GalaxyRepository::findForCarousel()).
        $carousel = $galaxyRepository->findForCarousel();

        $response = $this->render('carousel/index.html.twig', [
            'carousel' => $carousel,
        ]);

        // La page est identique pour tous les visiteurs : on autorise sa mise en cache
        // par le navigateur (5 min) et par un éventuel proxy/CDN (1 h).
        // L'ETag permet de répondre "304 Not Modified" sans renvoyer le HTML.
        $response->setPublic();
        $response->setMaxAge(300);
        $response->setSharedMaxAge(3600);
        $response->setEtag(md5($response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
