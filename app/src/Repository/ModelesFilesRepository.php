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
     * @param list<string> $modelIds
     * @return array<string, list<string>>
     */
    public function findCarouselPhotosByModel(array $modelIds): array
    {
        if ($modelIds === []) {
            return [];
        }

        // Link IDs in the dump are sequence numbers stored as strings ("2" before "10").
        $rows = $this->getEntityManager()->getConnection()->executeQuery(<<<'SQL'
            SELECT mf.modeles_id, f.filename_disk
            FROM modeles_files mf
            JOIN directus_files f ON f.id = mf.directus_files_id
            WHERE mf.modeles_id IN (?) AND f.filename_disk IS NOT NULL
            ORDER BY mf.modeles_id, LENGTH(mf.id), mf.id
            SQL, [$modelIds], [ArrayParameterType::STRING]);

        $photos = [];
        foreach ($rows->iterateAssociative() as $row) {
            $photos[$row['modeles_id']][] = $row['filename_disk'];
        }
        return $photos;
    }
}
