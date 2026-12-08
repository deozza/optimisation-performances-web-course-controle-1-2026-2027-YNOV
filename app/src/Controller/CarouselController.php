<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    #[Cache(public: true, maxage: 60, smaxage: 300)]
    public function index(GalaxyRepository $galaxyRepository): Response
    {
        // One single query loads galaxies, models, model/file links and files.
        // The previous implementation issued one query per galaxy and per file
        // (164 SQL queries for the current dataset).
        $rows = $galaxyRepository->findCarouselData();
        $carousel = [];

        foreach ($rows as $row) {
            $galaxyId = $row['galaxy_id'];

            if (!isset($carousel[$galaxyId])) {
                $carousel[$galaxyId] = [
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'files' => [],
                ];
            }

            if (null !== $row['filename_disk']) {
                $carousel[$galaxyId]['files'][] = [
                    'filename_disk' => $row['filename_disk'],
                    'width' => $row['file_width'],
                    'height' => $row['file_height'],
                ];
            }
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => array_values($carousel),
        ]);
    }
}
