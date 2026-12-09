# Analyse de performance — page `/carousel`

## 1. Introduction : pourquoi la performance compte
Une page lente fait fuir les visiteurs (taux de rebond), dégrade le référencement (Core Web Vitals : LCP, CLS) et
réduit directement le chiffre d'affaires de la boutique. Ici le serveur est un petit VPS (2 CPU, 2 Go) situé au
Canada : chaque octet et chaque requête inutile coûte cher, surtout pour des visiteurs européens (latence élevée).

## 2. Hypothèses
1. **Images non optimisées** : JPG jusqu'à 19 Mo (6000×4000) servis tels quels, y compris pour des miniatures de 56 px de haut.
2. **Aucun lazy loading** ni dimensions (`width`/`height`) sur les `<img>` : les 121 images partent au chargement, risque de CLS.
3. **Requêtes N+1** dans `CarouselController` : 1 `find` par galaxie + 1 `findBy` + 1 `find` par fichier.
4. **Pas d'index** sur `modeles_files.modeles_id`, `modeles_files.directus_files_id`, `galaxy.modele`.
5. **Mode `dev`** actif (`APP_ENV=dev`) : profiler, barre de debug injectée dans le HTML, pas de cache compilé.
6. **Aucun cache HTTP** sur la page.

## 3. Tests et mesures (avant)
Outils : `curl -w "%{time_total}"`, comptage des transactions PostgreSQL (`pg_stat_database.xact_commit` avant/après une requête),
somme des octets téléchargés pour chaque image de la page, `du`.

| Métrique | Avant |
|---|---|
| Images sur la page | 121 (21 grandes + 100 miniatures) |
| Poids des images | **702 Mo** |
| Requêtes SQL pour une page | **~167** |
| Temps de réponse HTML (local) | ~68 ms |
| Poids du HTML | 66 Ko (dont barre de debug Symfony) |
| Cache HTTP | aucun |
| Poids de `assets/img` | 918 Mo |

Le HTML est rapide en local : le goulot est le **poids des images**, aggravé par la latence Canada → Europe.
(`EXPLAIN ANALYZE` : chaque requête est rapide, 0,04 ms, mais 167 allers-retours s'additionnent et le seq scan grossira avec les données.)

## 4. Solutions mises en œuvre
- **Une seule requête SQL** : `GalaxyRepository::findCarousel()` (jointures DQL) remplace la boucle N+1 du contrôleur.
- **Images** : commande `php bin/console app:optimize-images` (GD) qui génère pour chaque original une variante
  `-lg.webp` (1000 px) et `-thumb.webp` (160 px) dans `assets/optimized/`. Le Dockerfile compile désormais GD avec JPEG/WebP et `exif`
  (correction d'orientation). Les originaux sont exclus d'AssetMapper (`excluded_patterns`) : ils ne sont plus compilés ni servis.
- **Template** : `loading="lazy"` + `decoding="async"` sauf la 1re image (`fetchpriority="high"`, c'est le LCP), `width`/`height`, `alt`,
  et suppression du crash si une galaxie n'a aucun fichier.
- **Index** : migration `Version20261209120000` sur les 3 colonnes de jointure.
- **Production** : `APP_ENV=prod`, `APP_DEBUG=0` dans `docker-compose.yml` (plus de barre de debug, cache compilé),
  assets compilés (`tailwind:build --minify`, `asset-map:compile`).
- **Cache HTTP** : `Cache-Control: public, max-age=300` sur `/carousel`.

Commandes à rejouer après un clone :
```bash
docker compose up -d --build
docker compose exec optimization-php composer install
docker compose exec optimization-php bin/console doctrine:migrations:migrate -n
docker compose exec optimization-php bin/console app:optimize-images
docker compose exec optimization-php bin/console tailwind:build --minify
docker compose exec optimization-php bin/console asset-map:compile
```

## 5. Conclusion : mesures après
| Métrique | Avant | Après |
|---|---|---|
| Poids des images chargées | 702 Mo | **1,6 Mo** (−99,8 %) |
| Images chargées au 1er affichage | 121 | ~1 grande + celles proches du viewport (lazy) |
| Requêtes SQL | ~167 | **4 transactions mesurées** (1 requête applicative) |
| Temps de réponse HTML (local) | ~68 ms | ~15 ms |
| Poids du HTML | 66 Ko | 41 Ko |
| Poids de `assets/` servis | 918 Mo | 12 Mo |

Limites : mesures faites en local (pas de latence réseau réelle, pas de Lighthouse), et rendu visuel des WebP non vérifié image par image.

### Pistes futures
- Mettre un CDN / reverse proxy (Cloudflare, Varnish) devant le VPS, idéalement avec un point de présence en Europe.
- `srcset`/`sizes` avec plusieurs largeurs, AVIF en complément du WebP.
- Activer OPcache + preload, remplacer `php -S` (mono-processus) par Apache/PHP-FPM ou FrankenPHP.
- Brotli/gzip côté serveur web, HTTP/2, `Cache-Control` long (`immutable`) sur les assets versionnés.
- Pagination ou chargement progressif des galaxies, cache applicatif (Symfony Cache) de `findCarousel()`.
- Pipeline d'upload qui génère les variantes automatiquement (au lieu de la commande manuelle).
- Mesure continue avec Lighthouse CI / WebPageTest depuis l'Europe.
