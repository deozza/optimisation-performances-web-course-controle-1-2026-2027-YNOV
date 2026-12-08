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
    public function index(GalaxyRepository $galaxies, ModelesFilesRepository $files): Response
    {
        $items = $galaxies->findPublishedForCarousel();
        $modelIds = array_values(array_unique(array_column($items, 'modele')));
        $photos = $files->findCarouselPhotosByModel($modelIds);

        foreach ($items as $index => $item) {
            $items[$index]['files'] = $photos[$item['modele']] ?? [];
            $items[$index]['label'] = html_entity_decode(strip_tags($item['title']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $this->render('carousel/index.html.twig', ['carousel' => $items]);
    }
}
