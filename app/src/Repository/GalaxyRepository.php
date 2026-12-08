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
     * Récupère en UNE seule requête les galaxies et les fichiers de leur modèle
     * (remplace les 1 + N + N + M requêtes faites auparavant dans le contrôleur).
     *
     * - galaxies triées par "sort" (ordre d'affichage défini dans le back-office)
     * - fichiers dans leur ordre d'insertion (ctid), comme l'ancien findBy() sans ORDER BY,
     *   pour garder la même photo principale
     *
     * @return array<int, array{id: string, title: string, description: string, filename: string}>
     */
    public function findCarouselRows(): array
    {
        return $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT g.id, g.title, g.description, f.filename_disk AS filename
             FROM galaxy g
             JOIN modeles_files mf ON mf.modeles_id = g.modele
             JOIN directus_files f ON f.id = mf.directus_files_id
             ORDER BY g.sort, mf.ctid'
        );
    }
}
