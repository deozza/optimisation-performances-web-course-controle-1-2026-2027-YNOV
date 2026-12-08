# Analyse des performances de la page `/carousel` <!-- omit in toc -->

**Auteur :** Mustapha Boukhatem
**Application :** Galaxie Boissières (Symfony 7.2, Tailwind CSS, PostgreSQL), hébergée sur un VPS au Canada (2 vCPU, 2 Go de RAM)

## Sommaire <!-- omit in toc -->

- [1. Introduction : pourquoi la performance est importante](#1-introduction--pourquoi-la-performance-est-importante)
- [2. Hypothèses : ce qui ne va pas dans l'application](#2-hypothèses--ce-qui-ne-va-pas-dans-lapplication)
- [3. Tests et mesures](#3-tests-et-mesures)
  - [3.1 Outils utilisés](#31-outils-utilisés)
  - [3.2 Mesures initiales (avant correction)](#32-mesures-initiales-avant-correction)
  - [3.3 Ce que les mesures confirment](#33-ce-que-les-mesures-confirment)
- [4. Solutions mises en place](#4-solutions-mises-en-place)
  - [4.1 Images : variantes WebP redimensionnées et responsive](#41-images--variantes-webp-redimensionnées-et-responsive)
  - [4.2 Chargement des images côté navigateur](#42-chargement-des-images-côté-navigateur)
  - [4.3 Base de données : suppression du N+1 et index](#43-base-de-données--suppression-du-n1-et-index)
  - [4.4 Cache applicatif et cache HTTP](#44-cache-applicatif-et-cache-http)
  - [4.5 Serveur : PHP, Apache, CSS](#45-serveur--php-apache-css)
  - [4.6 Qualité du HTML (SEO, accessibilité, mobile)](#46-qualité-du-html-seo-accessibilité-mobile)
- [5. Conclusion](#5-conclusion)
  - [5.1 Nouvelles mesures](#51-nouvelles-mesures)
  - [5.2 Pistes d'amélioration futures](#52-pistes-damélioration-futures)
- [Annexe : reproduire les mesures](#annexe--reproduire-les-mesures)

---

## 1. Introduction : pourquoi la performance est importante

Le mainteneur constate que, depuis la réécriture du site, la page `/carousel` n'a presque plus de visiteurs et que le chiffre d'affaires de la boutique baisse. Ces deux constats sont directement liés à la performance :

- **Taux de rebond.** D'après les études de Google, la probabilité qu'un visiteur mobile quitte la page augmente de 32 % quand le temps de chargement passe de 1 à 3 s, et de 90 % quand il passe de 1 à 5 s. Une page qui met plusieurs dizaines de secondes à s'afficher perd quasiment tous ses visiteurs.
- **Conversion et chiffre d'affaires.** Chaque seconde gagnée améliore le taux de conversion : Amazon, Walmart et Deloitte (« Milliseconds make millions ») ont mesuré des gains de ventes de l'ordre de 1 à 10 % par tranche de 100 ms à 1 s gagnée.
- **Référencement (SEO).** Depuis 2021, les Core Web Vitals (LCP, INP, CLS) font partie des critères de classement de Google. Une page lente descend dans les résultats de recherche, donc reçoit moins de visiteurs, ce qui explique en partie la chute d'audience.
- **Coût d'hébergement et capacité.** Le site tourne sur un seul petit VPS (2 vCPU, 2 Go de RAM). Chaque octet envoyé et chaque requête SQL inutile réduisent le nombre de visiteurs que le serveur peut servir en même temps.
- **Accessibilité et écologie.** Une page lourde exclut les utilisateurs mobiles, ceux qui ont une connexion lente ou un forfait limité, et consomme de l'énergie (réseau, serveur, terminal) sans raison.

## 2. Hypothèses : ce qui ne va pas dans l'application

La lecture du code source (`CarouselController`, template `carousel/index.html.twig`, entités, configuration Docker) et de la base de données permet de formuler les hypothèses suivantes, de la plus à la moins impactante :

| # | Hypothèse | Où dans le code | Impact attendu |
|---|-----------|-----------------|----------------|
| H1 | **Les images sont les fichiers originaux de l'appareil photo** (JPEG jusqu'à 6000×4000 px et 19 Mo), envoyées telles quelles alors qu'elles sont affichées sur ~800 px de large, ou même en vignettes de **56 px de haut**. | `assets/img/` (918 Mo), `<img src="{{ asset('img/' ~ file.filename_disk) }}">` | Poids de page énorme, LCP très élevé |
| H2 | **Toutes les images sont téléchargées immédiatement** (pas de `loading="lazy"`), y compris celles très bas dans la page, et sans `srcset`/`sizes` : le mobile télécharge la même image que l'écran 4K. | template Twig | Bande passante saturée, LCP retardé |
| H3 | **Problème N+1 sur les requêtes SQL** : 1 requête pour les galaxies, puis pour **chaque** galaxie 1 requête `modeles` et 1 requête `modeles_files`, puis 1 requête `directus_files` **par image**. | `CarouselController::index()` (`find()` / `findBy()` dans des boucles) | TTFB élevé, charge sur PostgreSQL |
| H4 | **Aucun index** sur les colonnes de jointure (`modeles_files.modeles_id`, `modeles_files.directus_files_id`) : chaque recherche parcourt toute la table. | `var/db.sql` : seules les clés primaires sont indexées | Requêtes de plus en plus lentes à mesure que les données grossissent |
| H5 | **Aucun cache** : ni cache applicatif (la page est recalculée à chaque visite alors que son contenu change rarement), ni cache HTTP (`Cache-Control: no-cache, private` par défaut). | contrôleur | Calcul inutile à chaque requête |
| H6 | **Les images ne sont pas `width`/`height`** : la mise en page saute pendant le chargement. | template Twig | CLS (Cumulative Layout Shift) élevé |
| H7 | **Configuration serveur non optimisée** : pas de compression gzip, pas d'en-têtes de cache longs pour les fichiers statiques, OPcache non réglé. GD est compilé **sans support JPEG ni WebP** : impossible de traiter les images côté PHP. | `Dockerfile` | Transferts plus lourds, CPU gaspillé |
| H8 | **Page non adaptée au mobile** : pas de balise `<meta name="viewport">`, mise en page en `flex-row` fixe, pas d'attribut `lang` ni de `meta description`, images sans `alt`. | `base.html.twig` | Mauvais score Lighthouse (SEO, accessibilité), mauvaise expérience mobile |
| H9 | **Distance géographique** : serveur au Canada, clientèle française (site en français). Chaque aller-retour réseau (RTT) coûte environ 90 à 110 ms. Avec 121 images en HTTP/1.1 (6 connexions parallèles par domaine), cela fait ~20 vagues de requêtes successives, soit environ 2 s de latence pure. | infrastructure | Latence élevée, aggravée par le nombre de requêtes |

## 3. Tests et mesures

### 3.1 Outils utilisés

| Outil | Ce qu'il mesure |
|-------|-----------------|
| **`curl -w`** (`time_starttransfer`, `size_download`) | TTFB (temps de réponse du serveur), poids du HTML et de chaque image |
| **Logs PostgreSQL** (`log_statement = 'all'`) | Nombre exact de requêtes SQL exécutées par affichage de la page |
| **`EXPLAIN ANALYZE`** (psql) | Plan d'exécution des requêtes (seq scan ou index scan) |
| **Symfony Web Profiler** (`/_profiler`, onglet Doctrine) | Nombre de requêtes, temps de rendu, mémoire (en environnement dev) |
| **Chrome DevTools**, onglet *Network* (throttling « Fast 4G » / « Slow 4G ») | Nombre de requêtes, poids total transféré, cascade de chargement |
| **Lighthouse** (Chrome DevTools ou `npx lighthouse`) / **PageSpeed Insights** | Score de performance, Core Web Vitals : LCP, FCP, CLS, TBT |
| **WebPageTest** (lieu de test : Paris) | Mesure réelle depuis la France, pour l'impact de la distance avec le Canada |

Les mesures ci-dessous ont été réalisées en local (Docker), dans les mêmes conditions avant et après correction. Le TTFB « prod » est mesuré avec `APP_ENV=prod APP_DEBUG=0`, en moyenne sur 5 requêtes après une première requête de mise en chauffe.

### 3.2 Mesures initiales (avant correction)

| Métrique | Valeur mesurée |
|----------|----------------|
| Nombre d'images dans la page | **121** (21 grandes images + 100 vignettes) |
| **Poids total des images** téléchargées | **702,7 Mo** (736 830 765 octets) |
| Poids des images de la 1re section (au-dessus de la ligne de flottaison) | **35,7 Mo** pour 7 images |
| Poids de l'image LCP (1re grande image) | 1,8 Mo (JPEG 3729×5612 affiché en ~730×640) |
| Image la plus lourde | 19,3 Mo (une vignette de 56 px de haut peut peser plus de 10 Mo) |
| **Requêtes SQL par affichage** | **165** (1 `galaxy` + 21 `modeles` + 21 `modeles_files` + 121 `directus_files` + 1 `SET NAMES`) |
| TTFB, environnement dev | ~170 ms (2,1 s à froid) |
| **TTFB, environnement prod** | **~145 ms** (1,7 s à froid) |
| En-tête `Cache-Control` de la page | `no-cache, private` |
| Images en `loading="lazy"` | 0 / 121 |
| Format des images | 142 JPEG, 82 WebP, 1 PNG… servis en taille originale |
| Plan SQL sur `modeles_files` | `Seq Scan` (aucun index sur `modeles_id`) |

Temps de téléchargement théorique des 702,7 Mo d'images (hors latence) :

| Connexion | Avant |
|-----------|-------|
| 4G moyenne (20 Mbit/s) | **≈ 4 min 55 s** |
| Fibre (100 Mbit/s) | ≈ 59 s |
| Seule la 1re section (35,7 Mo) en 4G | ≈ 15 s |

Côté serveur, même avec une bande passante de 1 Gbit/s (125 Mo/s), le VPS ne peut servir qu'une visite complète toutes les ~5,6 s, **soit une dizaine de visiteurs par minute** au maximum.

### 3.3 Ce que les mesures confirment

- **H1, H2 confirmées** : le poids des images représente plus de 99,9 % du poids de la page. Le LCP dépend directement du téléchargement d'une image de 1,8 Mo, qui est en concurrence avec 120 autres images lancées en même temps. C'est **la cause principale** de la fuite des visiteurs.
- **H3 confirmée** : 165 requêtes SQL pour afficher 21 éléments, un N+1 typique. Le temps serveur (~145 ms en prod) est surtout passé en allers-retours PHP ↔ PostgreSQL et en hydratation d'entités Doctrine.
- **H4 confirmée** par `EXPLAIN` : parcours séquentiel de `modeles_files`. L'impact est encore faible avec 164 lignes, mais il augmentera avec le volume de données.
- **H5 confirmée** : `Cache-Control: no-cache, private`, et la page est recalculée à chaque requête.
- **H7 confirmée** : `gd_info()` dans le conteneur indique `JPEG Support => false`, `WebP Support => false`.

## 4. Solutions mises en place

Toutes les solutions ci-dessous sont implémentées dans la Pull Request.

### 4.1 Images : variantes WebP redimensionnées et responsive

*(gain principal, corrige H1)*

- **Nouvelle commande `bin/console app:images:optimize`** (`src/Command/OptimizeImagesCommand.php`) :
  - génère pour chaque photo des versions **WebP** de **160, 320, 640, 960 et 1600 px** de large (sans jamais agrandir une image plus petite) dans `public/media/{largeur}/{uuid}.webp` ;
  - **applique l'orientation EXIF** (23 photos de l'appareil sont stockées pivotées) avant d'enregistrer le WebP, qui ne contient plus d'EXIF ;
  - redimensionne avant de pivoter, et ne décode le fichier original qu'une seule fois, pour limiter le CPU et la mémoire ;
  - est **incrémentale** : les variantes déjà générées sont conservées, il suffit de la relancer quand de nouvelles photos sont ajoutées ;
  - écrit un **manifeste** (`var/media/manifest.php`) avec les dimensions réelles. C'est un fichier PHP, donc mis en cache par OPcache : sa lecture ne coûte presque rien à chaque requête.
- Résultat : **917 Mo d'originaux → 32 Mo pour l'ensemble des variantes**, toutes tailles confondues.
- **Fonction Twig `responsive_image()`** (`src/Twig/ResponsiveImageExtension.php`) : elle renvoie `src`, `srcset`, `width` et `height`. Si une image n'a pas encore été optimisée, elle **retombe sur le fichier original**, donc la page ne casse jamais.
- Les fichiers sont servis **directement par le serveur web** (`public/media/`), sans passer par PHP ni par AssetMapper.
- Le **Dockerfile** est corrigé pour compiler GD avec JPEG et WebP (`docker-php-ext-configure gd --with-jpeg --with-webp`) et ajouter l'extension `exif`.

### 4.2 Chargement des images côté navigateur

*(corrige H2 et H6)*

- `srcset` + `sizes` : le navigateur choisit la bonne taille selon l'écran et la densité de pixels. Les vignettes, affichées en 96×56 px, ne proposent que les variantes 160 et 320 px.
- `loading="lazy"` sur toutes les images **sauf la première grande image** : les 20 sections suivantes ne sont téléchargées que lorsque l'utilisateur fait défiler la page.
- Image LCP : `fetchpriority="high"` + `<link rel="preload" as="image" imagesrcset=…>` dans le `<head>`, pour que son téléchargement démarre avant même que le CSS soit appliqué.
- `width` / `height` sur chaque image : le navigateur réserve la place avant le chargement, ce qui supprime les décalages de mise en page (CLS).
- `decoding="async"` : le décodage des images ne bloque pas le thread principal.
- Les vignettes ont une taille fixe (`w-24 h-14`) au lieu de `w-full max-h-14`.

### 4.3 Base de données : suppression du N+1 et index

*(corrige H3 et H4)*

- **Une seule requête SQL** avec jointures (`GalaxyRepository::findCarouselRows()`) au lieu de 165. Elle ne sélectionne **que les 4 colonnes affichées**, et le résultat est récupéré en tableaux PHP via DBAL, sans hydratation d'entités ni unit of work Doctrine.
- L'ordre des photos d'un modèle est conservé à l'identique (tri numérique sur `modeles_files.id`), donc l'image principale de chaque guitare ne change pas. Les galaxies sont désormais triées par leur champ `sort` (ordre défini dans le CMS), alors qu'avant leur ordre dépendait du stockage physique.
- **Migration `Version20261208100000`** : index sur `modeles_files(modeles_id)`, `modeles_files(directus_files_id)` et `galaxy(sort)`. Les index sont aussi déclarés dans les entités (`#[ORM\Index]`) pour que le mapping Doctrine reste cohérent avec le schéma.

### 4.4 Cache applicatif et cache HTTP

*(corrige H5)*

- **Service `CarouselProvider`** : les données du carrousel sont mises en cache dans `cache.app` pendant 1 h. Pendant ce temps, **0 requête SQL** est exécutée. Pour invalider le cache après une modification du contenu : `bin/console cache:pool:delete cache.app carousel.v1`.
- **En-têtes HTTP** de la page : `Cache-Control: public, max-age=300, s-maxage=3600, stale-while-revalidate=60`. Le navigateur, un reverse proxy ou un CDN peuvent ainsi réutiliser la page.
- **ETag** + réponse **`304 Not Modified`** : un visiteur qui revient sur la page ne retélécharge pas le HTML s'il n'a pas changé.

### 4.5 Serveur : PHP, Apache, CSS

*(corrige H7)*

- `docker/php/performance.ini` : **OPcache** réglé (128 Mo, 20 000 fichiers) et `realpath_cache` agrandi. Symfony charge des centaines de fichiers PHP à chaque requête : OPcache évite de les recompiler. En production, il faut en plus mettre `opcache.validate_timestamps=0`.
- `public/.htaccess` + modules Apache `headers`, `expires` et `deflate` activés dans le Dockerfile :
  - **compression gzip** du HTML, CSS et JS : le HTML de la page passe d'environ 68 Ko à environ 16 Ko ;
  - **cache navigateur d'un an (`immutable`)** sur les images et les assets : les noms de fichiers sont versionnés (hash AssetMapper, UUID des images) ;
  - les fichiers existants sont servis sans passer par `index.php`.
- **CSS Tailwind minifié** (`tailwind:build --minify`) : 13,0 Ko → 7,0 Ko.

### 4.6 Qualité du HTML (SEO, accessibilité, mobile)

*(corrige H8)*

- `<html lang="fr">`, `<meta name="viewport">`, `<title>` et `<meta name="description">` pertinents.
- Attribut `alt` sur toutes les images, généré à partir du titre de la guitare.
- Mise en page responsive : colonnes empilées sur mobile (`flex-col md:flex-row`), image principale de 400 px de haut sur mobile et 640 px sur ordinateur.
- Hiérarchie de titres corrigée : un seul `<h1>`, le sous-titre n'est plus un `<h2>`.

## 5. Conclusion

### 5.1 Nouvelles mesures

| Métrique | Avant | Après | Gain |
|----------|-------|-------|------|
| **Poids total des images** (page entièrement parcourue, écran 1x) | 702,7 Mo | **1,54 Mo** | **÷ 456** (−99,8 %) |
| Poids des images de la 1re section (chargement initial) | 35,7 Mo | **66 Ko** | **÷ 550** |
| Image LCP | 1,8 Mo (JPEG) | 39 Ko (WebP 960 px) | ÷ 47 |
| Images téléchargées au chargement initial | 121 | ~8 (le reste en lazy loading) | −93 % |
| **Requêtes SQL par affichage** | 165 | **1** (cache vide) / **0** (cache chaud) | −99,4 % à −100 % |
| **TTFB en prod** (`APP_ENV=prod`) | ~145 ms | **~12 ms** | ÷ 12 |
| TTFB en dev | ~170 ms | ~16 ms | ÷ 10 |
| Visite répétée (ETag) | 200, HTML complet | **304**, 0 octet | — |
| `Cache-Control` de la page | `no-cache, private` | `public, max-age=300, s-maxage=3600` | cacheable par un CDN |
| CSS | 13,0 Ko | 7,0 Ko | −46 % |
| Taille du HTML (non compressé / gzip) | 32 Ko / ~14 Ko | 68 Ko / ~16 Ko | +2 Ko gzippé, à cause des `srcset` (compromis largement rentable) |

Temps de téléchargement théorique des images après correction :

| Connexion | Avant | Après |
|-----------|-------|-------|
| 4G (20 Mbit/s), page entière | ≈ 4 min 55 s | **≈ 0,65 s** |
| 4G (20 Mbit/s), 1re section | ≈ 15 s | **≈ 0,03 s** |
| Capacité du VPS à 1 Gbit/s | ~10 visites/min | **~75 visites/s** |

Ces mesures confirment les hypothèses : le problème principal était le **poids des images** (H1, H2), suivi du **N+1 SQL** (H3). Les deux sont corrigés.

### 5.2 Pistes d'amélioration futures

1. **CDN** (Cloudflare, Bunny, Fastly…) devant le VPS. C'est la principale amélioration restante, car le serveur est au Canada et les clients en France. Les images (cache d'un an) et la page (`s-maxage=3600`) seraient servies depuis un point de présence européen : la latence passerait d'environ 100 ms à environ 10 ms par aller-retour, et le VPS serait déchargé.
2. **HTTP/2 ou HTTP/3** (via le CDN ou Nginx/Caddy) : multiplexage des requêtes d'images sur une seule connexion.
3. **Format AVIF** en plus du WebP, avec `<picture>`, pour gagner encore 20 à 30 % sur les images.
4. **Générer les variantes à l'upload** dans Directus (ou utiliser son endpoint de transformation `/assets/{id}?width=…&format=webp`) plutôt que via une commande, et **invalider le cache** du carrousel automatiquement à chaque modification (webhook Directus → `cache:pool:delete`).
5. **Serveur de production** : Nginx + PHP-FPM au lieu du serveur intégré PHP (`php -S`), qui est mono-processus et réservé au développement. Utiliser aussi `composer install --no-dev --classmap-authoritative`, `composer dump-env prod`, `asset-map:compile`, `APP_ENV=prod` et `opcache.validate_timestamps=0`, avec l'OPcache *preloading* (`config/preload.php`).
6. **Cache de page complet** : Symfony HttpCache ou Varnish, pour servir la page sans démarrer Symfony.
7. **Redis ou APCu** pour `cache.app` au lieu du système de fichiers.
8. **Ne plus exposer les originaux** via AssetMapper (`excluded_patterns`) une fois toutes les variantes générées : `asset-map:compile` ne copierait plus 918 Mo à chaque déploiement.
9. **Pagination ou « voir plus »** : n'afficher que les premières guitares et charger les suivantes à la demande, pour réduire la taille du HTML.
10. **Surveillance continue** : Lighthouse CI dans la CI avec un budget de performance (par exemple LCP < 2,5 s et poids < 1 Mo), et du RUM (Real User Monitoring) pour suivre les Core Web Vitals des vrais visiteurs (rapport CrUX dans la Search Console).
11. **Modèle de données** : de vraies relations Doctrine (`ManyToOne` / `ManyToMany`) au lieu d'identifiants stockés en `varchar`, et des colonnes typées (`timestamp`, `int`) au lieu de `varchar(255)` partout.

---

## Annexe : reproduire les mesures

```bash
# Poids et TTFB de la page
curl -s -o page.html -w "ttfb=%{time_starttransfer}s size=%{size_download}\n" http://127.0.0.1:8888/carousel

# Poids total des images de la page
grep -oE '<img src="[^"]*"' page.html | sed 's/<img src="//;s/"$//' \
  | while read u; do curl -s -o /dev/null -w "%{size_download}\n" "http://127.0.0.1:8888$u"; done \
  | awk '{s+=$1} END {print s/1048576 " MB"}'

# Compter les requêtes SQL d'un affichage
psql postgres://postgres:password@localhost/postgres -c "ALTER SYSTEM SET log_statement='all'" -c "SELECT pg_reload_conf()"
curl -s -o /dev/null http://127.0.0.1:8888/carousel
docker logs --since 10s postgres 2>&1 | grep -c "execute"

# Plan d'exécution
psql postgres://postgres:password@localhost/guitareboissieres \
  -c "EXPLAIN ANALYZE SELECT * FROM modeles_files WHERE modeles_id = '10977d37-82b3-405a-8ca8-6f6255b28d3c'"

# Revalidation HTTP (doit renvoyer 304)
ETAG=$(curl -sI http://127.0.0.1:8888/carousel | grep -i etag | cut -d' ' -f2 | tr -d '\r')
curl -s -o /dev/null -w "%{http_code}\n" -H "If-None-Match: $ETAG" http://127.0.0.1:8888/carousel
```
