<?php

namespace App\Repository;

use App\Entity\Galaxy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Galaxy> */
class GalaxyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Galaxy::class);
    }

    public function findCarousel(): array
    {
        $sql = <<<'SQL'
            SELECT g.title, g.description, (
                SELECT json_agg(f.filename_disk ORDER BY length(mf.id), mf.id)
                FROM modeles_files mf
                JOIN directus_files f ON f.id = mf.directus_files_id
                WHERE mf.modeles_id = g.modele AND f.filename_disk IS NOT NULL
            ) AS files
            FROM galaxy g
            SQL;

        $items = $this->getEntityManager()->getConnection()->fetchAllAssociative($sql);
        foreach ($items as &$item) {
            $item['files'] = json_decode($item['files'] ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        }

        return $items;
    }
}
