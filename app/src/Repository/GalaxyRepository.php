<?php

namespace App\Repository;

use App\Entity\Galaxy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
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
     * Récupère tout le contenu du carousel en 2 requêtes SQL au lieu de 164.
     *
     * Avant : 1 requête pour les galaxies, puis pour chaque galaxie 1 requête sur `modeles`
     * et 1 sur `modeles_files`, puis 1 requête par image sur `directus_files` (problème N+1).
     *
     * @return list<array{title: string, alt: string, description: string, files: list<array{main: string, thumb: string, width: ?int, height: ?int}>}>
     */
    public function findCarousel(): array
    {
        $connection = $this->getEntityManager()->getConnection();

        // Requête 1 : les galaxies, en ne sélectionnant que les colonnes utilisées par la page.
        $galaxies = $connection->fetchAllAssociative(
            'SELECT title, description, modele FROM galaxy'
        );

        if ($galaxies === []) {
            return [];
        }

        // Requête 2 : toutes les images de tous les modèles d'un coup, grâce à une jointure.
        // L'ORDER BY garde l'ordre d'origine des images (la première est l'image principale).
        $rows = $connection->fetchAllAssociative(
            'SELECT mf.modeles_id, df.filename_disk, df.width, df.height
             FROM modeles_files mf
             INNER JOIN directus_files df ON df.id = mf.directus_files_id
             WHERE mf.modeles_id IN (:modeles)
             ORDER BY CAST(mf.id AS INTEGER)',
            ['modeles' => array_column($galaxies, 'modele')],
            ['modeles' => ArrayParameterType::STRING],
        );

        // On range les images dans un tableau associatif (hash map) « id du modèle => images » :
        // retrouver ensuite les images d'une galaxie est immédiat, sans reparcourir toute la liste.
        $filesByModele = [];
        foreach ($rows as $row) {
            // Les images optimisées (voir la commande app:optimize-images) gardent le même nom en .webp.
            $webp = pathinfo($row['filename_disk'], PATHINFO_FILENAME) . '.webp';

            $filesByModele[$row['modeles_id']][] = [
                'main' => '/img/' . $webp,
                'thumb' => '/img/thumbs/' . $webp,
                // Dimensions d'origine : elles donnent au navigateur le ratio de l'image
                // pour réserver la place avant son chargement (évite le CLS).
                'width' => is_numeric($row['width']) ? (int) $row['width'] : null,
                'height' => is_numeric($row['height']) ? (int) $row['height'] : null,
            ];
        }

        $carousel = [];
        foreach ($galaxies as $galaxy) {
            $carousel[] = [
                'title' => $galaxy['title'],
                // Le titre est stocké en HTML (« <p>SATURNE <strong>HYPERION</strong></p> ») :
                // on en fait un texte simple pour l'attribut alt des images.
                'alt' => trim(html_entity_decode(strip_tags($galaxy['title']), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'description' => $galaxy['description'],
                'files' => $filesByModele[$galaxy['modele']] ?? [],
            ];
        }

        return $carousel;
    }
}
