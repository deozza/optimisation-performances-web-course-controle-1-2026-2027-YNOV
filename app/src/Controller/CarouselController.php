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
    #[Cache(public: true, maxage: 300, smaxage: 3600)]
    public function index(GalaxyRepository $galaxyRepository): Response
    {
        $carousel = [];

        foreach ($galaxyRepository->findCarouselRows() as $row) {
            $id = $row['galaxy_id'];

            if (!isset($carousel[$id])) {
                $carousel[$id] = [
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'files' => [],
                ];
            }

            $carousel[$id]['files'][] = [
                'filename_disk' => $row['filename_disk'],
                'base' => pathinfo($row['filename_disk'], PATHINFO_FILENAME),
            ];
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => array_values($carousel),
        ]);
    }
}
