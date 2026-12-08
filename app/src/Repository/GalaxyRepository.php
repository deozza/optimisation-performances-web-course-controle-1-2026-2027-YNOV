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
     * Loads the whole carousel in a single query.
     *
     * The previous code used findAll() then, for every galaxy, find() on the
     * model and findBy() on the files, then find() for every file. That is the
     * classic N+1 query problem: 164 queries for the current data set.
     *
     * @return list<array{
     *     galaxy_id: string,
     *     title: string,
     *     description: string,
     *     filename_disk: ?string,
     *     file_width: ?string,
     *     file_height: ?string
     * }>
     */
    public function findCarouselData(): array
    {
        $sql = <<<'SQL'
            SELECT
                g.id AS galaxy_id,
                g.title,
                g.description,
                d.filename_disk,
                d.width AS file_width,
                d.height AS file_height
            FROM galaxy g
            LEFT JOIN modeles m ON m.id = g.modele
            LEFT JOIN modeles_files mf ON mf.modeles_id = m.id
            LEFT JOIN directus_files d ON d.id = mf.directus_files_id
            ORDER BY g.sort ASC NULLS LAST, g.id ASC, mf.id ASC
            SQL;

        return $this->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative($sql);
    }
}
