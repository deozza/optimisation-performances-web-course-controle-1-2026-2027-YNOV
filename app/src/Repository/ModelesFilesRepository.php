<?php

namespace App\Repository;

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
     * @param string[] $modeleIds
     *
     * @return array<string, string[]> file names on disk, indexed by model id
     */
    public function findFilenamesByModeles(array $modeleIds): array
    {
        $rows = $this->getEntityManager()->createQuery(
            'SELECT mf.modeles_id AS modele, f.filename_disk AS filename, LENGTH(mf.id) AS HIDDEN idLength
             FROM App\Entity\ModelesFiles mf
             INNER JOIN App\Entity\DirectusFiles f WITH f.id = mf.directus_files_id
             WHERE mf.modeles_id IN (:ids)
             ORDER BY idLength ASC, mf.id ASC'
        )
            ->setParameter('ids', $modeleIds)
            ->getArrayResult();

        $filenames = [];
        foreach ($rows as $row) {
            $filenames[$row['modele']][] = $row['filename'];
        }

        return $filenames;
    }
}
