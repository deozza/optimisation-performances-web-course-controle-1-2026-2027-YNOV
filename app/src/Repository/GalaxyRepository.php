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
     * Recupere en une seule requete toutes les galaxies publiees avec leurs images.
     *
     * Avant : 1 requete pour les galaxies + 1 par modele + 1 par liste de fichiers
     * + 1 par fichier, soit 164 requetes pour 21 galaxies (probleme N+1).
     * Les entites n'ont pas de relations Doctrine, donc on passe par DBAL
     * et on ne remonte que les colonnes utiles a la page.
     *
     * @return array<int, array{title: string, description: string, files: list<array{name: string, width: int|null, height: int|null}>}>
     */
    public function findCarouselItems(): array
    {
        $sql = <<<'SQL'
            SELECT g.id, g.title, g.description, d.filename_disk, d.width, d.height
            FROM galaxy g
            INNER JOIN modeles_files mf ON mf.modeles_id = g.modele
            INNER JOIN directus_files d ON d.id = mf.directus_files_id
            WHERE g.status = 'published'
            ORDER BY g.sort ASC NULLS LAST, CAST(mf.id AS INTEGER) ASC
        SQL;

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative($sql);

        $items = [];
        foreach ($rows as $row) {
            $id = $row['id'];

            if (!isset($items[$id])) {
                $items[$id] = [
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'files' => [],
                ];
            }

            if (null === $row['filename_disk']) {
                continue;
            }

            $items[$id]['files'][] = [
                // nom sans extension, les variantes webp sont nommees <nom>-<largeur>.webp
                'name' => pathinfo($row['filename_disk'], PATHINFO_FILENAME),
                'width' => is_numeric($row['width']) ? (int) $row['width'] : null,
                'height' => is_numeric($row['height']) ? (int) $row['height'] : null,
            ];
        }

        return array_values($items);
    }
}
