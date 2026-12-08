<?php

namespace App\Controller;

use App\Repository\DirectusFilesRepository;
use App\Repository\GalaxyRepository;
use App\Repository\ModelesFilesRepository;
use App\Repository\ModelesRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpKernel\Attribute\Cache;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    #[Cache(public: true, maxage: 3600, smaxage: 3600)]
    public function index(GalaxyRepository $galaxyRepository): Response
    {
        // On récupère toutes les données en UNE SEULE requête SQL
        $rows = $galaxyRepository->findCarouselData();

        // On regroupe les images par "titre" (pour reconstruire le carousel)
        $carousel = [];
        foreach ($rows as $row) {
            $title = $row['title'];
            
            if (!isset($carousel[$title])) {
                $carousel[$title] = [
                    'title' => $title,
                    'description' => $row['description'],
                    'files' => []
                ];
            }
            
            // On ajoute le fichier s'il existe
            if ($row['filename_disk']) {
                $carousel[$title]['files'][] = ['filename_disk' => $row['filename_disk']];
            }
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => array_values($carousel) // On transforme le tableau associatif en tableau indexé
        ]);
    }
}
