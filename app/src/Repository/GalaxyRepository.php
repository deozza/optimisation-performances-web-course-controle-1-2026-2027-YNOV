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

    /** @return list<array{modele: string, title: string, description: string}> */
    public function findPublishedForCarousel(): array
    {
        return $this->createQueryBuilder('g')
            ->select('g.modele', 'g.title', 'g.description')
            ->where('g.status = :status')
            ->setParameter('status', 'published')
            ->orderBy('g.sort', 'ASC')
            ->addOrderBy('g.id', 'ASC')
            ->getQuery()
            ->getArrayResult();
    }
}
