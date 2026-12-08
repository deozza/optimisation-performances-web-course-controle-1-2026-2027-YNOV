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
        // 2 requêtes au total : les guitares, puis tous leurs fichiers d'un coup (JOIN)
        $galaxies = $galaxyRepository->findAll();
        $filesByModele = $modelesFilesRepository->findFilesGroupedByModele();
        $carousel = [];

        foreach($galaxies as $galaxy) {
            $carousel[] = [
                'title' => $galaxy->getTitle(),
                'description' => $galaxy->getDescription(),
                // Texte brut pour l'attribut alt des images : sans balises HTML ni entités (&nbsp;, &eacute;…)
                'alt' => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($galaxy->getTitle()), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
                // Plus de requête dans la boucle : on pioche dans le tableau déjà chargé
                'files' => $filesByModele[$galaxy->getModele()] ?? [],
            ];
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => $carousel
        ]);
    }
}
