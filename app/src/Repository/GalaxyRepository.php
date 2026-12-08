<?php

namespace App\Repository;

use App\Entity\DirectusFiles;
use App\Entity\Galaxy;
use App\Entity\ModelesFiles;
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
     * Récupère en UNE seule requête chaque galaxie avec les fichiers de son modèle.
     * Les entités n'ont pas de relation Doctrine, d'où les jointures explicites (JOIN ... WITH).
     *
     * @return array<int, array{title: string, description: string, files: list<array{filename_disk: string, width: ?string, height: ?string}>}>
     */
    public function findCarouselItems(): array
    {
        $rows = $this->createQueryBuilder('g')
            ->select('g.id', 'g.title', 'g.description', 'f.filename_disk', 'f.width', 'f.height')
            ->leftJoin(ModelesFiles::class, 'mf', 'WITH', 'mf.modeles_id = g.modele')
            ->leftJoin(DirectusFiles::class, 'f', 'WITH', 'f.id = mf.directus_files_id')
            // sort = l'ordre choisi dans le back-office ; les id de modeles_files sont des nombres stockés en texte
            ->orderBy('g.sort', 'ASC')
            ->addOrderBy('LENGTH(mf.id)', 'ASC')
            ->addOrderBy('mf.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        $carousel = [];
        foreach ($rows as $row) {
            $carousel[$row['id']] ??= [
                'title' => $row['title'],
                'description' => $row['description'],
                'files' => [],
            ];

            if (null !== $row['filename_disk']) {
                $carousel[$row['id']]['files'][] = [
                    'filename_disk' => $row['filename_disk'],
                    'width' => $row['width'],
                    'height' => $row['height'],
                ];
            }
        }

        return array_values($carousel);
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
