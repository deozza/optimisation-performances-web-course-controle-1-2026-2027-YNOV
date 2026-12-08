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
        $imageDirectory = $this->getParameter('kernel.project_dir').'/assets/img/';
        $carousel = [];

        foreach ($galaxyRepository->findCarouselItems() as $item) {
            $images = [];
            foreach ($item['files'] as $file) {
                $originalName = $file['filename_disk'];
                $webpName = pathinfo($originalName, PATHINFO_FILENAME).'.webp';
                $imageName = is_file($imageDirectory.$webpName) ? $webpName : $originalName;
                $images[] = 'img/'.$imageName;
            }

            $carousel[] = [
                'title' => $item['title'],
                'description' => $item['description'],
                'images' => $images,
            ];
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => $carousel,
        ]);
    }
}
