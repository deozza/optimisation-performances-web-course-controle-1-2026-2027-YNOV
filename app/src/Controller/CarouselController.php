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
    #[Cache(public: true, maxage: 600, smaxage: 3600)]
    public function index(GalaxyRepository $galaxyRepository): Response
    {
        $rows = $galaxyRepository->findCarouselRows();
        $carousel = [];

        // une ligne par image, on regroupe par galaxy
        foreach ($rows as $row) {
            $id = $row['galaxy_id'];

            if (!isset($carousel[$id])) {
                $carousel[$id] = [
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'files' => [],
                ];
            }

            $carousel[$id]['files'][] = [
                // nom sans extension, les versions webp sont dans assets/img/carousel
                'name' => pathinfo($row['filename_disk'], PATHINFO_FILENAME),
                'width' => (int) $row['width'],
                'height' => (int) $row['height'],
            ];
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => array_values($carousel),
        ]);
    }
}
