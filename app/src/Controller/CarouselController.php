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
        $modeleIds = array_map(fn ($galaxy) => $galaxy->getModele(), $galaxies);
        $files = $modelesFilesRepository->findFilesByModeles($modeleIds);

        $carousel = [];
        foreach ($galaxies as $galaxy) {
            $carousel[] = [
                'title' => $galaxy->getTitle(),
                'description' => $galaxy->getDescription(),
                'files' => $files[$galaxy->getModele()],
            ];
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => $carousel
        ]);
    }
}
