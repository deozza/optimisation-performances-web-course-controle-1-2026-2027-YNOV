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
     * Fetches everything the carousel needs in ONE query instead of
     * 1 + N (modeles) + N (modeles_files) + M (directus_files) queries.
     *
     * Only the columns actually rendered are selected, and rows are returned as
     * plain arrays (no entity hydration / unit-of-work overhead).
     *
     * Files keep the order in which they were attached to the model
     * (modeles_files.id is a numeric string: ordering by length then value
     * gives the natural numeric order without risking a cast error).
     *
     * @return list<array{galaxy_id: string, title: string, description: string, filename_disk: ?string}>
     */
    public function findCarouselRows(): array
    {
        $sql = <<<'SQL'
            SELECT g.id AS galaxy_id,
                   g.title,
                   g.description,
                   df.filename_disk
            FROM galaxy g
            INNER JOIN modeles m ON m.id = g.modele
            LEFT JOIN modeles_files mf ON mf.modeles_id = m.id
            LEFT JOIN directus_files df ON df.id = mf.directus_files_id
            ORDER BY g.sort ASC NULLS LAST, g.id ASC, LENGTH(mf.id) ASC, mf.id ASC
            SQL;

        return $this->getEntityManager()->getConnection()->fetchAllAssociative($sql);
    }
}
