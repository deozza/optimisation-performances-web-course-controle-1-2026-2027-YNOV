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
     * Récupère en UNE SEULE requête les fichiers de tous les modèles,
     * regroupés par modèle : [modeles_id => [['filename_disk' => ...], ...]].
     *
     * Remplace les findBy() + find() faits en boucle (problème N+1).
     */
    public function findFilesGroupedByModele(): array
    {
        $rows = $this->createQueryBuilder('mf')
            ->select('mf.modeles_id')
            // addSelect : on récupère aussi le nom du fichier image dans la même requête
            ->addSelect('f.filename_disk')
            // Pas de relation Doctrine entre les deux entités : on joint sur l'égalité des identifiants
            ->join(DirectusFiles::class, 'f', 'WITH', 'f.id = mf.directus_files_id')
            // Ordre des photos = ordre des id. L'id est un nombre stocké en texte :
            // trier d'abord par longueur évite que "10" passe avant "9".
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
