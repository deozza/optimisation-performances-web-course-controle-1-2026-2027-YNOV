<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class CarouselController extends AbstractController
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/assets/img/opt')] private readonly string $optimizedImagesDir,
    ) {
    }

    #[Route('/carousel', name: 'app_carousel')]
    public function index(GalaxyRepository $galaxyRepository, CacheInterface $cache): Response
    {
        // Les données changent rarement : on les garde 1h en cache applicatif
        $carousel = $cache->get('carousel_items', function (ItemInterface $item) use ($galaxyRepository): array {
            $item->expiresAfter(3600);

            $carousel = [];
            foreach ($galaxyRepository->findCarouselRows() as $row) {
                $carousel[$row['id']] ??= [
                    'title' => $row['title'],
                    // Texte brut pour l'attribut alt (le titre contient du HTML et des entités type &nbsp;)
                    'alt' => trim(html_entity_decode(strip_tags($row['title']), ENT_QUOTES | ENT_HTML5)),
                    'description' => $row['description'],
                    'files' => [],
                ];
                $carousel[$row['id']]['files'][] = $this->describeFile($row['filename']);
            }

            return array_values($carousel);
        });

        $response = $this->render('carousel/index.html.twig', [
            'carousel' => $carousel,
        ]);

        // Cache HTTP : le navigateur (ou un reverse proxy / CDN) peut réutiliser la page
        $response->setPublic();
        $response->setMaxAge(300);
        $response->setSharedMaxAge(3600);

        return $response;
    }

    /**
     * "uuid.JPG" -> "uuid" (les versions optimisées sont en "uuid-{taille}.webp")
     * + dimensions réelles de la miniature, pour réserver la bonne place (pas de CLS).
     *
     * @return array{name: string, thumbWidth: int, thumbHeight: int}
     */
    private function describeFile(string $filename): array
    {
        $name = pathinfo($filename, PATHINFO_FILENAME);
        $size = @getimagesize(sprintf('%s/%s-thumb.webp', $this->optimizedImagesDir, $name));

        return [
            'name' => $name,
            'thumbWidth' => $size[0] ?? 84,
            'thumbHeight' => $size[1] ?? 56,
        ];
    }
}
