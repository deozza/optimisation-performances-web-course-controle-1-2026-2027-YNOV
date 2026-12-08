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

    public function findCarouselData(): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $sql = '
            SELECT 
                g.title, 
                g.description, 
                df.filename_disk
            FROM galaxy g
            LEFT JOIN modeles m ON g.modele = m.id
            LEFT JOIN modeles_files mf ON m.id = mf.modeles_id
            LEFT JOIN directus_files df ON mf.directus_files_id = df.id
            ORDER BY g.id, mf.id
        ';

        $stmt = $conn->executeQuery($sql);
        return $stmt->fetchAllAssociative();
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
