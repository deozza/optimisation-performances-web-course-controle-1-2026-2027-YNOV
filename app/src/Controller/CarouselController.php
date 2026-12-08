<?php

namespace App\Controller;

use App\Repository\DirectusFilesRepository;
use App\Repository\GalaxyRepository;
use App\Repository\ModelesFilesRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    public function index(
        GalaxyRepository $galaxyRepository,
        ModelesFilesRepository $modelesFilesRepository,
        DirectusFilesRepository $directusFilesRepository,
    ): Response
    {
        $galaxies = $galaxyRepository->findAll();
        $modeleIds = [];

        foreach ($galaxies as $galaxy) {
            $modeleId = $galaxy->getModele();
            if ($modeleId !== null) {
                $modeleIds[$modeleId] = $modeleId;
            }
        }

        $modelesFiles = $modeleIds === []
            ? []
            : $modelesFilesRepository->findBy(['modeles_id' => array_values($modeleIds)]);
        $fileIdsByModele = [];
        $directusFileIds = [];

        foreach ($modelesFiles as $modelesFile) {
            $modeleId = $modelesFile->getModelesId();
            $directusFileId = $modelesFile->getDirectusFilesId();
            $fileIdsByModele[$modeleId][] = $directusFileId;

            if ($directusFileId !== null) {
                $directusFileIds[$directusFileId] = $directusFileId;
            }
        }

        $directusFiles = $directusFileIds === []
            ? []
            : $directusFilesRepository->findBy(['id' => array_values($directusFileIds)]);
        $directusFilesById = [];

        foreach ($directusFiles as $directusFile) {
            $directusFilesById[$directusFile->getId()] = $directusFile;
        }

        $carousel = [];

        foreach ($galaxies as $galaxy) {
            $carouselItem = [
                'title' => $galaxy->getTitle(),
                'description' => $galaxy->getDescription(),
            ];
            $files = [];
            $modeleId = $galaxy->getModele();

            if ($modeleId !== null) {
                foreach ($fileIdsByModele[$modeleId] ?? [] as $directusFileId) {
                    $files[] = $directusFileId === null
                        ? null
                        : ($directusFilesById[$directusFileId] ?? null);
                }
            }

            $carouselItem['files'] = $files;
            $carousel[] = $carouselItem;
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => $carousel,
        ]);
    }
}
