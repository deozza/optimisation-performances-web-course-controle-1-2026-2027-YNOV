# Analyse de performance de la page `/carousel` (Galaxie Boissières)

Antoine Richard

## Sommaire

- [1. Introduction](#1-introduction)
- [2. Hypothèses (audit du code)](#2-hypothèses-audit-du-code)
- [3. Tests et mesures](#3-tests-et-mesures)
- [4. Solutions retenues](#4-solutions-retenues)
- [5. Conclusion et pistes futures](#5-conclusion-et-pistes-futures)

## 1. Introduction

Depuis la refonte du site Galaxie Boissières, la page `/carousel` reçoit très peu de visites, ce qui finit par peser sur les ventes de la boutique. Quand une vitrine met plusieurs dizaines de secondes à s'afficher, en particulier sur mobile, la majorité des visiteurs repartent avant même d'avoir vu la première guitare.

Au-delà de l'impact direct sur les conversions, ces lenteurs posent plusieurs problèmes :

- Google pénalise les pages lentes ou instables dans son classement via les Core Web Vitals (notamment le temps d'affichage du plus grand élément, LCP, et la stabilité visuelle, CLS), ce qui réduit le trafic organique.
- Le site est hébergé sur un seul VPS modeste (2 cœurs CPU, 2 Go de RAM) situé au Canada. Envoyer des fichiers lourds ou enchaîner des dizaines de requêtes SQL sature vite cette machine.
- Faire transiter plusieurs centaines de mégaoctets d'images depuis le Canada vers des visiteurs européens consomme inutilement de la bande passante, du forfait mobile et de l'énergie.

Ce document résume l'audit du code, les mesures réalisées avant correction pour vérifier chaque hypothèse, les correctifs appliqués dans la Pull Request et les résultats obtenus après coup.

## 2. Hypothèses (audit du code)

En relisant `app/src/Controller/CarouselController.php`, les templates Twig, la configuration du projet et le dump `app/var/db.sql`, sept pistes ressortent. Elles sont classées de l'impact supposé le plus fort au plus faible.

| Priorité | Hypothèse | Constat dans le code ou la base |
|---|---|---|
| 1 | H2 : Photos brutes énormes | 121 images affichées pour 736,83 Mo au total, jusqu'à 19,28 Mo et 6000x4000 px |
| 2 | H1 : Cascade de requêtes SQL (N+1) | Environ 164 requêtes SQL exécutées à chaque affichage |
| 3 | H3 : Aucune stratégie de chargement | Pas de `lazy`, pas de `srcset`, pas de `fetchpriority`, pas d'attribut `alt` |
| 4 | H4 : Mode `dev` et serveur `php -S` | `APP_ENV=dev` par défaut, profiler actif, serveur mono-processus |
| 5 | H5 : Pas de cache HTTP ni compression | Aucun en-tête `Cache-Control` / `ETag`, pas de gzip ni brotli |
| 6 | H6 : Latence réseau Canada / Europe | Aller-retours allongés pour un public francophone et européen |
| 7 | H7 : Détails secondaires | `lang`/`viewport` absents, CSS non minifié, index manquant, `|raw` |

### H2. Des photos brutes de plusieurs mégaoctets (impact supposé très élevé)

Le dossier `app/assets/img/` contient 230 fichiers pour environ 917 Mio, dont une majorité de `.JPG` non optimisés (on ne compte que 82 fichiers `.webp` pour environ 11,6 Mio). En croisant les tables `galaxy`, `modeles_files` et `directus_files` dans `app/var/db.sql`, on constate que `/carousel` affiche 121 images (110 `.JPG`, 2 `.jpeg`, 9 `.webp`) qui totalisent 736,83 Mo. Plusieurs photos atteignent 6000x4000 px et pèsent entre 10 et 19 Mo (la plus lourde, `f9a2793d-1591-42e2-9cbc-d2d73bd5524d.JPG`, fait 19,28 Mo).

Dans `app/templates/carousel/index.html.twig`, l'image principale s'affiche dans un cadre de 640 px de haut (`h-[640px]`) et les vignettes en dessous font 56 px de haut (`max-h-14`). Pourtant, toutes pointent directement vers le fichier original via `asset('img/' ~ ...)`. Le navigateur télécharge donc parfois près de 20 Mo juste pour afficher une miniature de 56 px.

### H1. Une cascade de requêtes SQL dans le contrôleur (impact supposé élevé)

Les entités Doctrine (`Galaxy`, `Modeles`, `ModelesFiles`, `DirectusFiles`) n'ont pas de relations déclarées et stockent leurs identifiants sous forme de chaînes simples. Dans `CarouselController::index()`, tout est récupéré dans des boucles imbriquées :

- 1 `findAll()` sur `Galaxy` (21 guitares en base)
- pour chaque galaxie, 1 `find()` sur `Modeles` et 1 `findBy()` sur `ModelesFiles` (42 requêtes)
- pour chaque fichier lié, 1 `find()` sur `DirectusFiles` (121 requêtes)

Au total, afficher `/carousel` déclenche 164 requêtes SQL (1 + 21 + 21 + 121). Sur un VPS à 2 cœurs, tous ces allers-retours avec PostgreSQL ralentissent la génération du HTML (TTFB).

### H3. Aucune stratégie de chargement des images (impact supposé élevé)

Dans `app/templates/carousel/index.html.twig`, les 21 sections et les 121 balises `<img>` sont envoyées sans aucune indication de priorité ou de taille :

- pas de `loading="lazy"` ni de `decoding="async"`, donc le navigateur lance le téléchargement des 121 images dès l'ouverture, même tout en bas de la page
- pas de `fetchpriority="high"` sur la première image visible à l'écran, qui se retrouve en concurrence avec 120 autres téléchargements
- pas de `srcset` ni `sizes`, donc un téléphone reçoit la même image qu'un grand écran
- pas de dimensions explicites (`width`/`height`) sur les vignettes (l'image principale a déjà `w-full h-[640px]`, donc d'éventuels décalages visuels viendraient plutôt des vignettes)
- aucun attribut `alt` sur les images, ce qui nuit à l'accessibilité et au référencement

### H4. Mode dev et serveur PHP intégré (impact supposé moyen à élevé)

Par défaut, `app/.env.dist` configure `APP_ENV=dev`, ce qui laisse le mode debug, le Web Profiler et le chargement dynamique des assets activés. De plus, le `README.md` lance l'application avec `php -S 0.0.0.0:8000 -t public/`, un serveur mono-processus qui ne traite qu'une requête à la fois. Comme il sert aussi les 121 images de plusieurs mégaoctets, les requêtes s'empilent très vite. On notera également que l'extension PHP `gd` installée par le `Dockerfile` n'a pas de options JPEG/WebP explicites, ce qu'il faudra vérifier avant de choisir l'outil de conversion d'images.

### H5. Absence de cache HTTP et de compression (impact supposé moyen)

`CarouselController` ne renvoie aucun en-tête `Cache-Control` ni `ETag`. Alors que le catalogue bouge rarement, chaque visite recalcule toute la page et ne permet ni au navigateur ni à un proxy de mettre la réponse en cache. De plus, `php -S` ne compresse pas le HTML ni le CSS (pas de gzip/brotli).

### H6. Latence réseau liée à la localisation du serveur (impact supposé moyen)

Le serveur étant hébergé au Canada pour une boutique visant un public francophone/européen, chaque échange réseau subit environ 100 à 150 ms de latence. Sans CDN ni cache, cette distance s'ajoute au poids des images et au nombre de requêtes.

### H7. Détails secondaires (impact supposé faible)

D'autres points mineurs ressortent de la lecture du projet :

- `app/templates/base.html.twig` n'a ni `lang="fr"` sur `<html>` ni balise `<meta name="viewport" content="width=device-width, initial-scale=1">`, ce qui dégrade le rendu mobile et la note Lighthouse.
- `app/var/tailwind/app.built.css` n'est pas minifié, mais il ne pèse que 13 Ko (681 lignes).
- Il n'y a pas d'index SQL sur `modeles_files.modeles_id` ni sur `galaxy.sort`. Avec 21 galaxies et 164 liens en base, l'effet actuel devrait être minime.
- `findAll()` ne filtre pas `status = 'published'` et ne trie pas sur `sort` (les galaxies sortent dans un ordre non trié : 4, 18, 12, 6...).
- Aucun script JavaScript n'est chargé sur `/carousel`, donc le JS n'est pas en cause.
- Hors performance, `index.html.twig` utilise `|raw` sur `title` et `description`, ce qui pose un risque XSS si les données venaient d'une source non fiable.

## 3. Tests et mesures

### Protocole

- Chrome headless en navigation privée (`--incognito`), sans extensions et cache désactivé, via Lighthouse CLI en profil mobile (réseau Slow 4G avec latence d'environ 150 ms pour simuler l'accès Europe vers Canada, et bridage CPU x4).
- Retenue de la médiane sur 5 appels `curl` pour le TTFB et sur 3 audits Lighthouse par configuration, complétés par un test de charge `ab`, un `docker stats` et un `EXPLAIN ANALYZE` dans PostgreSQL.
- Mesures réalisées avant correction en `APP_ENV=dev` (configuration par défaut) puis en `APP_ENV=prod` (`APP_DEBUG=0`, `cache:warmup`, `asset-map:compile`), toujours avec le serveur `php -S 0.0.0.0:8000 -t public/` du README. Les requêtes injectées localement par l'antivirus (`kaspersky-labs.com`) ont été écartées des totaux du site. Par ailleurs, une erreur d'indentation sous `deploy` dans `docker-compose.yml` empêchait Docker d'appliquer la limite 2 CPU / 2 Go lors des relevés `docker stats`.

### Tableau des mesures

| Métrique | Avant (`dev`) | Avant (`prod`) | Après (`prod`) | Gain (vs Avant `prod`) |
|---|---|---|---|---|
| Requêtes SQL | 164 (238,51 ms) | 164 | 1 (50,96 ms en `dev`) | -99,4 % (divisé par 164) |
| TTFB (`curl`, médiane sur 5) | 12,22 s (HTML 66 482 o) | 6,14 s (HTML 32 029 o) | 5,38 s (HTML 50 218 o) | -12,4 % (-0,76 s) |
| Poids de la page (site) | ~93,0 Mio avant timeout 120 s (incomplet) | 702,76 Mio (736,89 Mo) | 503,10 Kio / 0,49 Mio au chargement (0,88 Mio si tout scrollé sur mobile) | -99,93 % au chargement (-99,87 % tout scrollé) |
| Nombre de requêtes HTTP (site) | 125 tentées (18 à 21 finies en 120 s) | 123 (1 HTML, 1 CSS, 121 img, toutes en 200 OK) | 44 au chargement (1 HTML, 1 CSS, 42 img) et 123 après scroll (toutes en 200 OK) | -64,2 % au chargement (-79 requêtes) |
| FCP (Lighthouse mobile) | ~54,1 s (incomplet) | 2,7 s | 2,7 s (2 706 ms) | Stable (limité par le TTFB) |
| LCP (Lighthouse mobile) | ~90,7 s (incomplet) | 20,6 s (jusqu'à 99,2 s) | 2,8 s (2 782 ms) | -86,4 % (divisé par 7,4) |
| CLS (Lighthouse mobile) | 0,016 (incomplet) | 0 (0 à 0,001) | 0 | Stable (aucun décalage) |
| TBT (Lighthouse mobile) | 0 ms (incomplet) | 840 ms (600 à 2 130 ms) | 0 ms (3 ms) | -99,6 % (-837 ms) |
| Score Lighthouse (mobile) | 55 (incomplet / 1 échec `NO_FCP`) | 41 (33 / 41 / 47) | 83 (82 / 83 / 84), Accessibilité 100, SEO 83 | +42 pts Perf (+28 A11y, +8 SEO) |

### Détail des relevés avant correction et validation des hypothèses

1. **H1 confirmée (164 requêtes SQL)** :
   Le Profiler Doctrine en `dev` compte exactement 164 requêtes SQL pour 238,51 ms cumulés. Même en `prod`, sans Profiler ni mode debug, le TTFB médian reste à 6,14 s (mesures entre 5,43 s et 6,83 s), contre 12,22 s en `dev` (entre 11,56 s et 21,78 s). La boucle N+1 pèse lourdement sur le temps de réponse.

2. **H2 confirmée (702,76 Mio transférés)** :
   En `prod`, Lighthouse mesure 702,76 Mio (736,89 Mo) téléchargés pour les 123 requêtes du site. Un contrôle sur `app/assets/img/` confirme les photos de 6000x4000 px allant jusqu'à 18,39 Mio (19,28 Mo). Lighthouse relève jusqu'à 99,99 % de données gaspillées sur les miniatures (par exemple 16,81 Mio chargés pour un affichage en 84x56 px) et chiffre l'économie potentielle sur les images à environ 451 Mio. De plus, `gd_info()` montre que PHP GD n'a ni support JPEG ni support WebP dans ce conteneur, il faudra donc passer par ImageMagick.

3. **H3 confirmée sur le LCP et l'accessibilité, mais nuancée sur le CLS** :
   Sans `loading="lazy"` ni `fetchpriority="high"`, les 121 images partent en même temps et concurrencent la première image principale. En `prod`, le LCP médian atteint 20,6 s (et jusqu'à 99,2 s sur un des runs), tandis que le décodage des images bloque le navigateur (TBT médian de 840 ms, jusqu'à 2 130 ms). L'absence d'attributs `alt` sur les 121 images fait aussi chuter l'Accessibilité à 72 et le SEO à 75. En revanche, le CLS mesuré en `prod` est quasiment nul (0 à 0,001), car la hauteur fixe `h-[640px]` de l'image principale stabilise l'affichage ; un léger décalage (0,016) n'apparaît qu'en `dev` quand les vignettes peinent à charger.

4. **H4 confirmée (impact majeur du mode `dev` avec `php -S`)** :
   En `dev`, le dossier `public/assets/` n'existe pas : chaque image passe par Symfony et redémarre l'application (une seule image de 82,6 Kio met 3,86 s de TTFB à vide). Avec 121 images demandées d'un coup à `php -S` (un seul processus), la file s'engorge : Lighthouse coupe au bout de 120 s après seulement 18 à 21 requêtes (un des 3 runs échoue même en `NO_FCP`), et une ouverture dans Chrome prend près de 6 minutes pour ne recevoir que 16 images. Sous charge avec `ab`, le serveur sature tout de suite : 0,07 req/s en `dev` (`-n 10 -c 5`, médiane 59,71 s) et 0,16 req/s en `prod` (`-n 20 -c 10`, médiane 57,33 s). La mémoire du conteneur reste pourtant basse (71 à 81 Mio pour PHP, ~49 Mio pour PostgreSQL) : le vrai frein est bien le traitement mono-processus.

5. **H5 et H7 confirmées à leur juste échelle** :
   `curl -I` confirme `Cache-Control: no-cache, private` même en `prod`, sans `ETag` ni compression. Sur PostgreSQL, `EXPLAIN ANALYZE` montre un `Seq Scan` sur `modeles_files` en 0,092 ms seulement (et 3,425 ms pour la requête complète avec jointures) : l'absence d'index est négligeable sur 164 lignes. Enfin, Lighthouse confirme l'absence de `lang` et de `viewport`, ainsi que 6 Kio gagnables en minifiant le CSS Tailwind.

## 4. Solutions retenues

Les mesures montrent que l'essentiel du problème vient du poids des images (H2), des 164 requêtes SQL (H1) et de l'absence de stratégie de chargement (H3), le tout amplifié par le mode `dev` et `php -S` (H4). J'ai privilégié les correctifs applicatifs qui fonctionnent dans tous les cas, quel que soit le serveur utilisé pour lancer le projet.

| Priorité | Correctif | Hypothèse | Gain attendu | Coût | Dans la PR ? |
|---|---|---|---|---|---|
| 1 | Pré-générer des WebP redimensionnés (`1200w`, `600w`, `thumb` 112 px) via ImageMagick | H2 | Très élevé (passage de ~703 Mio à quelques Mo) | Faible | Oui |
| 2 | Remplacer les 164 requêtes par 1 seule requête SQL avec `JOIN` | H1 | Élevé (164 à 1 requête, baisse du TTFB) | Faible | Oui |
| 3 | Optimiser le Twig (`lazy`, `fetchpriority="high"`, `srcset`/`sizes`, `height`, `alt`) | H2, H3 | Élevé (LCP, requêtes initiales, accessibilité, SEO) | Faible | Oui |
| 4 | Ajouter un cache HTTP public sur la route (`/carousel`) | H5 | Moyen (réponse cacheable par navigateur/proxy) | Très faible | Oui |
| 5 | Ajouter `lang="fr"` et la balise `meta viewport` | H7 | Faible sur la vitesse, utile sur mobile/Lighthouse | Très faible | Oui |
| - | Paramétrage prod (`APP_ENV=prod`, `asset-map:compile`, `tailwind:build --minify`, Apache + OPcache) | H4, H5, H7 | Très élevé (déjà visible entre `dev` et `prod`) | Faible | Documenté (hors PR) |
| - | Migration d'index SQL (`modeles_files.modeles_id`, `galaxy.sort`) | H7 | Négligeable sur 164 lignes (0,092 ms mesurés) | Faible | Non (écarté) |

### Détail des correctifs intégrés dans la PR

1. **Optimisation des images (H2)** dans `app/bin/optimize-images.sh` et `app/assets/img/opt/*.webp` :
   Comme PHP GD ne gère ni JPEG ni WebP dans le conteneur, un script bash utilisant ImageMagick génère trois variantes WebP par image : `-1200.webp` (desktop, qualité 75), `-600.webp` (mobile, qualité 75) et `-thumb.webp` (vignette 112 px de haut pour les écrans Retina x2, qualité 70), avec remise à l'endroit EXIF (`-auto-orient`) et suppression des métadonnées (`-strip`). J'ai choisi la pré-génération plutôt que le redimensionnement à la volée pour ne pas épuiser les 2 cœurs CPU du VPS. Les 230 originaux de `app/assets/img/` restent dans le dépôt sans être servis par la page, ce qui évite une PR trop lourde avec 230 suppressions de gros fichiers.

2. **Suppression du N+1 SQL (H1)** dans `app/src/Repository/GalaxyRepository.php` et `app/src/Controller/CarouselController.php` :
   La méthode `findCarouselRows()` exécute une seule requête SQL via Doctrine DBAL en joignant `galaxy`, `modeles_files` et `directus_files`. Le contrôleur regroupe ensuite les lignes par guitare en gardant la structure attendue par Twig et extrait le nom sans extension (`pathinfo`) pour pointer vers les fichiers WebP. J'ai vérifié dans `app/var/db.sql` que les 21 galaxies ont toutes `status = 'published'` et au moins un fichier lié, donc aucune guitare ne disparaît. En revanche, la requête trie maintenant par `ORDER BY g.sort NULLS LAST, g.id, mf.id::int` : l'ancien `findAll()` affichait les guitares dans leur ordre brut en base (`sort` 4, 18, 12...), alors que ce tri rétablit l'ordre prévu dans le CMS tout en gardant la même image principale (`files[0]`) pour chaque modèle. Les anciens repositories inutilisés sont laissés intacts pour ne pas gonfler la PR.

3. **Chargement des images dans Twig (H2, H3)** dans `app/templates/carousel/index.html.twig` :
   La toute première image principale reste en `loading="eager"` avec `fetchpriority="high"` pour charger le LCP en priorité. Toutes les autres images principales et toutes les vignettes passent en `loading="lazy"` et `decoding="async"`. Les images principales utilisent `srcset` (`600w` / `1200w`) et `sizes="(min-width: 1024px) 40vw, 90vw"` pour servir la bonne taille selon l'écran, et les vignettes pointent vers `-thumb.webp` avec `height="56"` (on évite de forcer une largeur fixe sur les images principales qui ont déjà `h-[640px]` et des proportions variées). J'ai aussi ajouté un `alt` basé sur le titre de la guitare et mis à jour la balise `<title>` (`Galaxie Boissières`).

4. **Cache HTTP public (H5)** dans `app/src/Controller/CarouselController.php` :
   L'attribut `#[Cache(public: true, maxage: 300, smaxage: 3600)]` rend la page cacheable 5 minutes par les navigateurs et 1 heure par un éventuel proxy ou CDN, même avec `php -S`. Comme la requête SQL unique prend 3,425 ms dans PostgreSQL, je n'ai pas ajouté de cache applicatif supplémentaire (`cache.app`) qui compliquerait inutilement l'invalidation.

5. **Métadonnées HTML (H7)** dans `app/templates/base.html.twig` :
   Ajout de `lang="fr"` sur `<html>` et de `<meta name="viewport" content="width=device-width, initial-scale=1">` dans `<head>`.

### Éléments laissés hors PR

- **Passage en production et serveur web (H4, H5, H7)** : configurer `APP_ENV=prod`, compiler les assets (`asset-map:compile`, `tailwind:build --minify`) et servir le site avec Apache/PHP-FPM + OPcache + compression HTTP au lieu de `php -S` apporte un gain énorme, mais `.env` est ignoré par Git et le README lance `php -S`. Ces réglages sont donc documentés ici sans modifier l'infrastructure imposée. Aucune nouvelle classe Tailwind n'a été ajoutée, donc `app/var/tailwind/app.built.css` reste directement utilisable.
- **Index SQL (H7)** : écarté car le `Seq Scan` mesuré ne prend que 0,092 ms sur 164 lignes et le README n'exécute pas les migrations Doctrine.
- **Sécurité (`|raw` dans Twig)** : les titres et descriptions contiennent du HTML venu de Directus (`<p>`, `<strong>`, `<a>`). Le filtre `|raw` est conservé pour ne pas casser le rendu visuel, mais un nettoyage côté serveur (par exemple avec `symfony/html-sanitizer`) reste conseillé.

## 5. Conclusion et pistes futures

### Mesures après correction et comparaison

Les tests ont été relancés exactement dans les mêmes conditions qu'avant correction (`APP_ENV=prod`, `php -S`, Lighthouse mobile sans cache sur 3 runs, 5 appels `curl`, test `ab` et vérification dans Chrome).

- **SQL et TTFB (H1)** : le Profiler Doctrine en `dev` confirme qu'il n'y a plus qu'une seule requête SQL (50,96 ms) au lieu de 164. Le TTFB médian descend de 6,14 s à 5,38 s en `prod` (et de 12,22 s à 8,51 s en `dev` une fois le cache chaud), malgré un HTML un peu plus long (50 218 o contre 32 029 o à cause des `srcset` et `alt`). Le palier restant autour de 5 s vient surtout du fait que `php -S` sans OPcache recharge Symfony à chaque appel sur le volume Docker Windows.
- **Poids des images et Web Vitals (H2, H3)** : au chargement initial, Lighthouse ne télécharge que 44 requêtes du site pour 503,10 Kio (0,49 Mio) contre 702,76 Mio auparavant, soit 99,93 % de données en moins. Même en faisant défiler toute la page sur mobile, le total (HTML + CSS + images) reste à 0,88 Mio (1,81 Mio sur ordinateur). Le LCP passe de 20,6 s à 2,8 s (-86,4 %), le TBT tombe de 840 ms à 0 ms (3 ms), le CLS reste à 0 et le score Lighthouse mobile grimpe de 41 à 83 (avec 100 en Accessibilité et 83 en SEO). Le score Performance reste surtout freiné par le temps de réponse du serveur `php -S`.
- **Cache HTTP et charge (`ab`)** : `curl -I` confirme l'en-tête `Cache-Control: max-age=300, public, s-maxage=3600` en HTTP 200. Sous charge (`ab -n 20 -c 10`), les 20 requêtes réussissent sans erreur en 108,98 s (0,18 req/s, médiane 51,71 s) avec peu de mémoire utilisée (69 Mio pour PHP, 45 Mio pour PostgreSQL), ce qui confirme que `php -S` bloque les requêtes en file indienne.
- **Vérification visuelle dans Chrome** : les 21 guitares s'affichent bien dans l'ordre `sort` (de *SATURNE TITAN CUSTOM* à *SATURNE STD*). Avant de scroller, seule la première grande image est en chargement prioritaire et les autres attendent le défilement (19 images chargées au départ, 102 différées). En bas de page, les 121 images répondent toutes en 200 OK avec un texte `alt` et aucun visuel cassé. On note seulement un léger débordement horizontal sur la guitare n° 2 (*SATURNE HYPERION CUSTOM*) qui a 9 vignettes alignées sans retour à la ligne (`flex-row` sans `flex-wrap`), déjà présent à l'origine.

### Bilan

Les optimisations de la PR règlent les deux gros problèmes de la page : le poids démesuré des photos (passé de 702,76 Mio à 503 Kio au chargement, avec 16,93 Mio pour l'ensemble des 687 fichiers WebP générés contre 917 Mio d'originaux) et la cascade de 164 requêtes SQL réduite à 1 seule. La page devient utilisable sur mobile avec un LCP à 2,8 s et un score Lighthouse à 83. En revanche, les essais `ab` rappellent qu'un serveur mono-processus comme `php -S` ne tient pas la concurrence : pour aller chercher les derniers points de performance, il faut déployer avec `APP_ENV=prod`, les assets compilés et un vrai serveur PHP (Apache/PHP-FPM avec OPcache).

### Pistes futures

Pour améliorer encore le site en production sur le VPS (2 CPU, 2 Go RAM au Canada) :

1. **Passer sur un vrai serveur PHP (H4)** : utiliser Apache/Nginx avec PHP-FPM et OPcache (déjà prévus dans le `Dockerfile`), ou un serveur PHP en mode worker comme FrankenPHP ou RoadRunner pour éviter de recharger Symfony à chaque requête.
2. **Ajouter un CDN devant le site (H5, H6)** : un CDN (Cloudflare, BunnyCDN...) profiterait directement du `s-maxage=3600` déjà en place, rapprocherait les images des visiteurs européens et activerait HTTP/2-3 ainsi que la compression Brotli/gzip.
3. **Utiliser le stockage S3 et un service d'images (H2)** : la table `directus_files` utilise déjà un stockage `s3` côté Directus. Brancher un service de redimensionnement à la volée avec cache (imgproxy, Cloudinary) et servir du format AVIF en plus du WebP éviterait de stocker les images optimisées dans Git tout en gagnant encore ~20 à 30 % de poids.
4. **Rapprocher l'hébergement et ajouter un cache Redis (H1, H6)** : héberger le serveur en Europe si la clientèle y est majoritaire, et mettre en place un cache Redis (et la migration d'index SQL écartée aujourd'hui) si le catalogue grossit fortement.
5. **Paginer ou charger les slides à la demande (H3)** : transformer la page en vrai carrousel interactif ou paginé au lieu de mettre 21 sections et 121 images dans le même HTML.
6. **Suivi qualité dans le temps (H7)** : automatiser `tailwind:build --minify` et `asset-map:compile` au déploiement, ajouter Lighthouse CI et du monitoring (Sentry, Blackfire) pour détecter les régressions, et corriger les derniers détails (remplacer `|raw` par `symfony/html-sanitizer`, ajouter `flex-wrap` sur les vignettes qui débordent, et ajouter une `meta description` et un `robots.txt` pour atteindre 100 en SEO).
