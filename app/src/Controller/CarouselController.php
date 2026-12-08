<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use App\Repository\ModelesFilesRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    public function index(GalaxyRepository $galaxyRepository, ModelesFilesRepository $modelesFilesRepository): Response
    {
        $galaxies = $galaxyRepository->findAll();
        $filesByModele = $modelesFilesRepository->findFilesGroupedByModele();
        $carousel = [];

        foreach($galaxies as $galaxy) {
            $carousel[] = [
                'title' => $galaxy->getTitle(),
                'description' => $galaxy->getDescription(),
                // Titre sans HTML ni entités, pour l'attribut alt
                'alt' => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($galaxy->getTitle()), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
                'files' => $filesByModele[$galaxy->getModele()] ?? [],
            ];
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => $carousel
        ]);
    }
}
