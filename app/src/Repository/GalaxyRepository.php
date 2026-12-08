<?php

namespace App\Repository;

use App\Entity\Galaxy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Galaxy>
 */
class GalaxyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Galaxy::class);
    }

    /**
     * Récupère en UNE seule requête SQL toutes les données nécessaires au carrousel.
     *
     * Avant : 1 requête pour les galaxies + 1 par modèle + 1 par liste de fichiers
     * + 1 par fichier (problème "N+1"), soit 164 requêtes avec le jeu de données fourni.
     * Après : 1 requête avec des jointures, et seulement les colonnes utiles
     * (pas d'hydratation d'entités Doctrine complètes).
     *
     * @return list<array{title: string, description: string, alt: string, files: list<array{filename_disk: string, basename: string, width: ?int, height: ?int}>}>
     */
    public function findForCarousel(): array
    {
        $sql = <<<'SQL'
            SELECT g.id AS galaxy_id,
                   g.title,
                   g.description,
                   f.filename_disk,
                   f.width,
                   f.height
            FROM galaxy g
            LEFT JOIN modeles_files mf ON mf.modeles_id = g.modele
            LEFT JOIN directus_files f ON f.id = mf.directus_files_id
            WHERE g.status = 'published'
            ORDER BY g.sort ASC NULLS LAST, g.id, CAST(mf.id AS INTEGER)
            SQL;

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative($sql);

        // Regroupement des lignes (une ligne par fichier) en un élément par galaxie.
        $carousel = [];
        foreach ($rows as $row) {
            $id = $row['galaxy_id'];
            $carousel[$id] ??= [
                'title' => $row['title'],
                'description' => $row['description'],
                // Texte alternatif des images : titre sans balises HTML ni entités (&nbsp;, &eacute;...).
                'alt' => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($row['title']), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
                'files' => [],
            ];

            if (null !== $row['filename_disk']) {
                $carousel[$id]['files'][] = [
                    'filename_disk' => $row['filename_disk'],
                    // Nom sans extension : sert à retrouver les versions optimisées (WebP).
                    'basename' => pathinfo($row['filename_disk'], PATHINFO_FILENAME),
                    'width' => null !== $row['width'] ? (int) $row['width'] : null,
                    'height' => null !== $row['height'] ? (int) $row['height'] : null,
                ];
            }
        }

        return array_values($carousel);
    }
}
