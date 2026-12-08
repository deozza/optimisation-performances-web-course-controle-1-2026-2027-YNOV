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
     * Recupere tout ce qu'il faut pour le carousel en une seule requete
     * (avant : 1 requete par galaxy + 1 par modele + 1 par fichier)
     *
     * @return array<int, array<string, mixed>>
     */
    public function findCarouselRows(): array
    {
        $sql = "
            SELECT g.id AS galaxy_id, g.title, g.description,
                   f.filename_disk, f.width, f.height
            FROM galaxy g
            INNER JOIN modeles_files mf ON mf.modeles_id = g.modele
            INNER JOIN directus_files f ON f.id = mf.directus_files_id
            ORDER BY g.sort ASC, CAST(mf.id AS INTEGER) ASC
        ";

        return $this->getEntityManager()->getConnection()->fetchAllAssociative($sql);
    }
}
