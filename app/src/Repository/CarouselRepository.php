<?php

namespace App\Repository;

use App\Entity\DirectusFiles;
use App\Entity\Galaxy;
use App\Entity\ModelesFiles;
use Doctrine\ORM\EntityManagerInterface;

class CarouselRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * Récupère tout le contenu du carousel en trois requêtes, quel que soit le nombre de sections.
     *
     * @return list<array{title: string, description: string, images: list<string>}>
     */
    public function findCarousel(): array
    {
        // 1. Les sections (même ordre qu'avec findAll)
        $galaxies = $this->entityManager->createQuery(
            'SELECT g.modele, g.title, g.description FROM '.Galaxy::class.' g'
        )->getArrayResult();

        // 2. Les liaisons modèle/photo de toutes les sections (sans tri, comme l'ancien findBy)
        $links = $this->entityManager->createQuery(
            'SELECT mf.modeles_id, mf.directus_files_id FROM '.ModelesFiles::class.' mf WHERE mf.modeles_id IN (:modeles)'
        )->setParameter('modeles', array_column($galaxies, 'modele'))->getArrayResult();

        // 3. Les noms de fichiers correspondants, en une fois
        $files = $this->entityManager->createQuery(
            'SELECT f.id, f.filename_disk FROM '.DirectusFiles::class.' f WHERE f.id IN (:ids)'
        )->setParameter('ids', array_column($links, 'directus_files_id'))->getArrayResult();
        $names = array_column($files, 'filename_disk', 'id');

        $images = [];

        foreach ($links as $link) {
            // Les versions optimisées portent le même nom, sans l'extension d'origine
            $images[$link['modeles_id']][] = pathinfo($names[$link['directus_files_id']], PATHINFO_FILENAME);
        }

        return array_map(static fn (array $galaxy): array => [
            'title' => $galaxy['title'],
            'description' => $galaxy['description'],
            'images' => $images[$galaxy['modele']] ?? [],
        ], $galaxies);
    }
}
