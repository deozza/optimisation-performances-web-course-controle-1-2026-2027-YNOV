<?php

namespace App\Repository;

use App\Entity\DirectusFiles;
use App\Entity\ModelesFiles;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
     * Fichiers de tous les modèles en une seule requête, regroupés par modeles_id.
     */
    public function findFilesGroupedByModele(): array
    {
        $rows = $this->createQueryBuilder('mf')
            ->select('mf.modeles_id')
            ->addSelect('f.filename_disk')
            // Pas de relation Doctrine entre les entités : jointure sur les identifiants
            ->join(DirectusFiles::class, 'f', 'WITH', 'f.id = mf.directus_files_id')
            // id numérique stocké en texte : tri par longueur pour que "10" passe après "9"
            ->orderBy('LENGTH(mf.id)')
            ->addOrderBy('mf.id')
            ->getQuery()
            ->getArrayResult();

        $filesByModele = [];
        foreach ($rows as $row) {
            $filesByModele[$row['modeles_id']][] = ['filename_disk' => $row['filename_disk']];
        }

        return $filesByModele;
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
