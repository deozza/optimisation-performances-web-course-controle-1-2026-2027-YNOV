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
     * Charge tout le carousel en UNE seule requête SQL (au lieu de ~167 : N+1).
     *
     * @return list<array{title: string, description: string, files: list<string>}>
     */
    public function findCarousel(): array
    {
        $rows = $this->getEntityManager()->createQuery(
            'SELECT g.id AS galaxy_id, g.title, g.description, f.filename_disk
             FROM App\Entity\Galaxy g
             JOIN App\Entity\Modeles m WITH m.id = g.modele
             LEFT JOIN App\Entity\ModelesFiles mf WITH mf.modeles_id = m.id
             LEFT JOIN App\Entity\DirectusFiles f WITH f.id = mf.directus_files_id
             ORDER BY g.sort ASC, g.id ASC, mf.id ASC'
        )->getArrayResult();

        $carousel = [];
        foreach ($rows as $row) {
            $id = $row['galaxy_id'];
            $carousel[$id] ??= [
                'title' => $row['title'],
                'description' => $row['description'],
                'files' => [],
            ];
            if (null !== $row['filename_disk']) {
                // nom sans extension : sert à retrouver les variantes WebP optimisées
                $carousel[$id]['files'][] = pathinfo($row['filename_disk'], PATHINFO_FILENAME);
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
