# Optimisation de la page /carousel - TIOUASSIOUINE Amine - M2 Dev Full-Stack

## Probleme

La page `/carousel` envoyait 164 requetes SQL et environ 737 Mo d'images (121 photos en pleine resolution, 16 Mpx en moyenne) a chaque visite.

## Changements

### Back-end
- `GalaxyRepository::findCarouselItems()` : une seule requete avec jointures au lieu du N+1 (164 -> 1 requete).
- Filtre `status = 'published'` et tri par `sort` (l'ordre n'etait pas garanti avant).
- Mise en cache applicative des donnees (1 h) via `cache.app`.
- En-tetes HTTP : `Cache-Control: public, max-age=300, s-maxage=3600` + ETag / 304.
- Migration `Version20261207100000` : index sur les colonnes de jointure.

### Images
- Nouvelle commande `bin/console app:images:optimize` : genere des variantes WebP (160 a 1440 px) avec correction de l'orientation EXIF.
- Template : `srcset` / `sizes`, `width` / `height` (plus de CLS), `loading="lazy"` sauf la premiere image, `fetchpriority="high"` + preload de l'image LCP, `alt` renseignes.

### Infra / config
- Dockerfile : GD compile avec JPEG + WebP (il ne l'etait pas), extension exif, OPcache active.
- `asset_mapper.yaml` : les originaux JPEG/PNG sont exclus de l'AssetMapper, seules les variantes WebP sont publiees.
- `public/.htaccess` : compression et cache long sur les images si servi par Apache.
- `base.html.twig` : `lang="fr"`, viewport, meta description.

## Pour tester

```bash
docker compose up -d --build
docker compose exec optimization-php composer install
docker compose exec optimization-php bin/console doctrine:migrations:migrate -n
# images originales dans app/assets/img/, puis :
docker compose exec optimization-php bin/console app:images:optimize
```
