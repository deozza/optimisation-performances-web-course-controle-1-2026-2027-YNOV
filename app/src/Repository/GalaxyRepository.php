<?php

namespace App\Repository;

use App\Entity\DirectusFiles;
use App\Entity\Galaxy;
use App\Entity\Modeles;
use App\Entity\ModelesFiles;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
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
     * Everything the /carousel page needs, in ONE query.
     *
     * The controller used to run 1 + 2 x galaxies + 1 x images queries (164 for 21 galaxies) and
     * to hydrate full entities (26 columns per file) to read a single file name. This query joins
     * the 4 tables and only selects the 4 columns that are displayed.
     *
     * @return list<array{title: string, description: string, alt: string, files: list<string>}>
     */
    public function findCarouselItems(): array
    {
        $rows = $this->createQueryBuilder('g')
            ->select('g.id', 'g.title', 'g.description', 'f.filename_disk AS filename')
            // modeles_files.id is a numeric string: sorting by length first keeps "2" before "10",
            // i.e. the upload order of the photos (the first one is the main picture).
            ->addSelect('LENGTH(mf.id) AS HIDDEN fileRank')
            ->innerJoin(Modeles::class, 'm', Join::WITH, 'm.id = g.modele')
            ->leftJoin(ModelesFiles::class, 'mf', Join::WITH, 'mf.modeles_id = m.id')
            ->leftJoin(DirectusFiles::class, 'f', Join::WITH, 'f.id = mf.directus_files_id')
            ->orderBy('g.sort', 'ASC')
            ->addOrderBy('g.id', 'ASC')
            ->addOrderBy('fileRank', 'ASC')
            ->addOrderBy('mf.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        $items = [];
        foreach ($rows as $row) {
            $items[$row['id']] ??= [
                'title' => $row['title'],
                'description' => $row['description'],
                'alt' => self::toPlainText($row['title']),
                'files' => [],
            ];

            if (null !== $row['filename']) {
                $items[$row['id']]['files'][] = $row['filename'];
            }
        }

        return array_values($items);
    }

    /** "<p>Saturne&nbsp;<strong>STD</strong></p>" => "Saturne STD" (for the alt attributes). */
    private static function toPlainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
}
