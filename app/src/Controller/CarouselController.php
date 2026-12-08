<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use App\Repository\ModelesFilesRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    public function index(Request $request, GalaxyRepository $galaxyRepository, ModelesFilesRepository $modelesFilesRepository): Response
    {
        $galaxies = $galaxyRepository->findAll();

        // One query for every picture of the page, instead of one query per model and per file.
        $filesByModele = $modelesFilesRepository->findFilenamesByModeles(
            array_map(static fn ($galaxy) => $galaxy->getModele(), $galaxies)
        );

        $carousel = [];
        foreach ($galaxies as $galaxy) {
            $carousel[] = [
                'title' => $galaxy->getTitle(),
                'description' => $galaxy->getDescription(),
                // Base names of the variants built by app:images:optimize
                'images' => array_map(
                    static fn (string $filename) => pathinfo($filename, PATHINFO_FILENAME),
                    $filesByModele[$galaxy->getModele()] ?? []
                ),
            ];
        }

        $response = $this->render('carousel/index.html.twig', [
            'carousel' => $carousel,
        ]);

        // The page is the same for every visitor: let browsers and proxies cache it.
        $response->setPublic();
        $response->setMaxAge(300);
        $response->setEtag(hash('xxh128', $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
