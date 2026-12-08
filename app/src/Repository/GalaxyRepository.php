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
     * Récupère en UNE seule requête SQL toutes les galaxies publiées
     * avec les noms de fichiers de leurs images.
     *
     * Avant : 1 + 21 + 21 + 164 = 207 requêtes (problème N+1).
     *
     * @return list<array{title: string, description: string, files: list<string>}>
     */
    public function findCarouselItems(): array
    {
        $sql = <<<'SQL'
            SELECT g.id, g.title, g.description, df.filename_disk
            FROM galaxy g
            LEFT JOIN modeles_files mf ON mf.modeles_id = g.modele
            LEFT JOIN directus_files df ON df.id = mf.directus_files_id
            WHERE g.status = 'published'
            ORDER BY g.sort ASC NULLS LAST, g.id, mf.ctid
        SQL;

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative($sql);

        $carousel = [];
        foreach ($rows as $row) {
            $id = $row['id'];
            $carousel[$id] ??= [
                'title' => $row['title'],
                'description' => $row['description'],
                'files' => [],
            ];

            if ($row['filename_disk'] !== null) {
                // On ne garde que le nom sans extension : les versions
                // optimisées sont nommées {nom}-thumb.webp / -800.webp / -1600.webp
                $carousel[$id]['files'][] = pathinfo($row['filename_disk'], PATHINFO_FILENAME);
            }
        }

        return array_values($carousel);
    }
}
