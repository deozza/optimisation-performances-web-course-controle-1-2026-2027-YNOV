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
    #[Cache(maxage: 600, smaxage: 3600, public: true)]
    public function index(GalaxyRepository $galaxyRepository): Response
    {
        $carousel = [];

        foreach ($galaxyRepository->findCarouselRows() as $row) {
            $id = $row['galaxy_id'];

            if (!isset($carousel[$id])) {
                $carousel[$id] = [
                    'title' => $row['title'],
                    'description' => $row['description'],
                    // texte brut pour les attributs alt des images
                    'name' => trim(html_entity_decode(strip_tags($row['title']), ENT_QUOTES | ENT_HTML5)),
                    'files' => [],
                ];
            }

            if (null !== $row['filename_disk']) {
                $carousel[$id]['files'][] = [
                    'filename_disk' => $row['filename_disk'],
                    'width' => $row['width'],
                    'height' => $row['height'],
                ];
            }
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => array_values($carousel),
        ]);
    }
}
