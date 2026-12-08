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
        $manifest = file_get_contents($this->getParameter('kernel.project_dir').'/config/carousel_images.json');

        return $this->render('carousel/index.html.twig', [
            'carousel' => $galaxyRepository->findCarousel(),
            'variants' => json_decode($manifest, true, flags: JSON_THROW_ON_ERROR),
        ]);
    }
}
