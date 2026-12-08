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
     * Récupère en une seule requête toutes les galaxies avec leurs images,
     * au lieu d'une requête par modèle et par fichier (problème N+1).
     *
     * @return array<int, array<string, mixed>>
     */
    public function findCarouselRows(): array
    {
        return $this->getEntityManager()->createQuery(
            'SELECT g.id AS galaxy_id, g.title, g.description,
                    f.filename_disk, f.width, f.height
             FROM App\Entity\Galaxy g
             LEFT JOIN App\Entity\ModelesFiles mf WITH mf.modeles_id = g.modele
             LEFT JOIN App\Entity\DirectusFiles f WITH f.id = mf.directus_files_id
             ORDER BY g.sort ASC, mf.id ASC'
        )->getArrayResult();
    }

    //    /**
    //     * @return Galaxy[] Returns an array of Galaxy objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('g')
    //            ->andWhere('g.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('g.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Galaxy
    //    {
    //        return $this->createQueryBuilder('g')
    //            ->andWhere('g.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
