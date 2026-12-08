<?php

namespace App\Repository;

use App\Entity\ModelesFiles;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ModelesFiles>
 */
class ModelesFilesRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ModelesFiles::class);
    }

    /**
     * Fichiers de plusieurs modèles en une seule requête, regroupés par modèle.
     *
     * @param string[] $modeleIds
     *
     * @return array<string, list<array{filename_disk: string}>>
     */
    public function findFilesByModeles(array $modeleIds): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT mf.modeles_id, f.filename_disk
             FROM modeles_files mf
             INNER JOIN directus_files f ON f.id = mf.directus_files_id
             WHERE mf.modeles_id IN (?)
             ORDER BY mf.id::integer',
            [$modeleIds],
            [ArrayParameterType::STRING]
        );

        $files = [];
        foreach ($rows as $row) {
            $files[$row['modeles_id']][] = ['filename_disk' => $row['filename_disk']];
        }

        return $files;
    }

//    /**
//     * @return ModelesFiles[] Returns an array of ModelesFiles objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('m')
//            ->andWhere('m.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('m.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?ModelesFiles
//    {
//        return $this->createQueryBuilder('m')
//            ->andWhere('m.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
