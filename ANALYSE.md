# Analyse de performance de la page `/carousel` (Galaxie Boissières)

> Contrôle 1 - Optimisation des performances web - YNOV 2026-2027
> Auteur : BOUHAIC Bilel - M2 Dev FullStack

## Sommaire

1. [Introduction : pourquoi la performance est importante](#1-introduction--pourquoi-la-performance-est-importante)
2. [Hypothèses : ce qui ne va pas dans l'application](#2-hypothèses--ce-qui-ne-va-pas-dans-lapplication)
3. [Tests et mesures](#3-tests-et-mesures)
4. [Solutions mises en place](#4-solutions-mises-en-place)
5. [Conclusion : nouvelles mesures et pistes futures](#5-conclusion--nouvelles-mesures-et-pistes-futures)
6. [Annexe : fichiers modifiés et procédure de test](#6-annexe--fichiers-modifiés-et-procédure-de-test)

---

## 1. Introduction : pourquoi la performance est importante

Le mainteneur constate que, depuis la refonte du site, il n'y a presque plus de visiteurs et que le chiffre d'affaires de la boutique baisse. La performance est très probablement en cause, car elle agit directement sur :

- **Le taux de rebond et la conversion.** Les études de Google montrent que la probabilité qu'un visiteur mobile quitte la page augmente de 32 % quand le temps de chargement passe de 1 à 3 secondes, et de 90 % quand il passe de 1 à 5 secondes. Une boutique lente perd ses clients avant même qu'ils voient les produits.
- **Le référencement (SEO).** Depuis 2021, Google utilise les **Core Web Vitals** comme critère de classement :
  - **LCP** (Largest Contentful Paint) : temps d'affichage du plus gros élément visible, à garder sous 2,5 s ;
  - **INP** (Interaction to Next Paint) : réactivité aux interactions, à garder sous 200 ms ;
  - **CLS** (Cumulative Layout Shift) : stabilité visuelle, à garder sous 0,1.
  Un site lent est moins bien classé, donc reçoit moins de visiteurs. Cela explique la chute du trafic.
- **Le coût et l'accessibilité.** Une page lourde coûte cher aux visiteurs en forfait mobile, et elle est inutilisable avec une connexion lente ou un appareil modeste.
- **Le coût serveur et l'écologie.** Le serveur (VPS de 2 cœurs et 2 Go de RAM) a des ressources limitées. Chaque octet et chaque requête SQL inutile consomment du CPU, de la bande passante et de l'énergie.

## 2. Hypothèses : ce qui ne va pas dans l'application

Après lecture du code source (`CarouselController`, template Twig, entités), de la base de données (`var/db.sql`) et des fichiers images, voici les hypothèses, classées par impact estimé.

### H1 - Images beaucoup trop lourdes (impact critique)

- La page affiche **121 images** pour 21 guitares (une grande image et des miniatures par guitare).
- Ce sont les **photos originales de l'appareil photo** : jusqu'à **6000 × 6000 px** et **19 Mo** pour une seule image.
- Au total, la page fait télécharger **737 Mo** d'images.
- Une miniature affichée en 56 px de haut (`max-h-14`) télécharge pourtant la photo complète de plusieurs Mo.
- Aucun format moderne (WebP/AVIF), aucun `srcset` (même image pour mobile et desktop), aucun `loading="lazy"` (les 121 images sont téléchargées dès l'ouverture, même celles en bas de page), aucun attribut `width`/`height` (risque de décalage de mise en page, donc de CLS).

### H2 - Problème de requêtes « N+1 » en base de données (impact fort côté serveur)

Le contrôleur fait une boucle qui interroge la base à chaque tour :

```php
$galaxies = $galaxyRepository->findAll();                 // 1 requête
foreach ($galaxies as $galaxy) {
    $modele = $modelesRepository->find(...);               // 1 requête par galaxie
    $modelesFiles = $modelesFilesRepository->findBy(...);  // 1 requête par galaxie
    foreach ($modelesFiles as $modelesFile) {
        $file = $directusFilesRepository->find(...);       // 1 requête par fichier
    }
}
```

Avec les données fournies : 1 + 21 × 2 + 121 = **164 requêtes SQL** pour afficher une seule page. Chaque requête coûte un aller-retour vers PostgreSQL et l'hydratation d'objets Doctrine complets (25 colonnes pour `directus_files`), alors qu'on n'utilise que le nom du fichier. La requête sur `modeles` ne sert même à rien, car l'identifiant est déjà dans `galaxy.modele`.

### H3 - Absence d'index sur les colonnes de jointure (impact moyen, croissant avec les données)

Seules les clés primaires sont indexées. `modeles_files.modeles_id`, `modeles_files.directus_files_id` et `galaxy.modele` ne le sont pas. Chaque `findBy(['modeles_id' => ...])` provoque donc un parcours complet de la table (*Seq Scan*). Avec 164 lignes, c'est encore rapide, mais le coût augmente avec le catalogue.

### H4 - Configuration serveur non adaptée à la production (impact fort)

- `.env.dist` définit `APP_ENV=dev`. En mode dev, Symfony active le profiler et la web debug toolbar, recompile et vérifie les fichiers à chaque requête, et **sert les assets (dont les images) via PHP** (AssetMapper en mode dev) au lieu de fichiers statiques.
- Le serveur est lancé avec `php -S` (serveur intégré de PHP), qui est **mono-processus** : il traite une requête à la fois. Les 121 images de plusieurs Mo passent l'une après l'autre dans PHP, ce qui bloque tous les autres visiteurs.
- OPcache n'est pas activé dans le `Dockerfile`, donc le code PHP est recompilé à chaque requête.
- Aucun en-tête de cache HTTP (`Cache-Control`, `ETag`) : le navigateur retélécharge tout à chaque visite.

### H5 - Hébergement éloigné des utilisateurs (impact moyen)

Le VPS est au Canada, alors que la boutique (guitares Boissières) vise vraisemblablement une clientèle française. Un aller-retour Paris-Montréal prend environ 80 à 100 ms. Multiplié par les connexions TCP/TLS et les 121 requêtes d'images, cela ajoute plusieurs secondes. Il n'y a pas de CDN.

### H6 - Problèmes mineurs de qualité front-end

- Pas de `<meta name="viewport">` : sur mobile, la page est rendue en 980 px puis dézoomée, ce qui pénalise le score Lighthouse mobile.
- Pas d'attribut `lang`, pas de `alt` sur les images (accessibilité et SEO), titre générique « Hello CarouselController! », pas de meta description.

## 3. Tests et mesures

### 3.1 Outils utilisés

| Outil | Ce qu'il mesure | Hypothèse vérifiée |
|---|---|---|
| **Google Lighthouse** (Chrome DevTools, onglet Lighthouse, mode navigation, mobile et desktop) | Score de performance, LCP, FCP, CLS, TBT, Speed Index, poids total | H1, H4, H6 |
| **Chrome DevTools, onglet Network** (cache désactivé, throttling « Fast 4G ») | Nombre de requêtes, poids transféré, temps de chargement complet, waterfall | H1, H4, H5 |
| **WebPageTest** (localisation Paris, mobile 4G) | Mesure réelle depuis la France, TTFB, waterfall | H5 |
| **Symfony Profiler**, panneau Doctrine (`/_profiler`, en mode dev) | Nombre de requêtes SQL, temps passé en base | H2 |
| **`EXPLAIN ANALYZE`** dans `psql` | Plan d'exécution (Seq Scan ou Index Scan) | H3 |
| **Scripts d'analyse** (taille des fichiers sur disque et dimensions issues de `directus_files`) | Poids réel des images affichées | H1 |

### 3.2 Mesures « avant » (code d'origine)

Mesures obtenues par analyse du code, de la base et des fichiers :

| Indicateur | Valeur avant | Comment c'est mesuré |
|---|---|---|
| Requêtes SQL pour afficher `/carousel` | **164** | Comptage dans le code et la base (1 + 21 × 2 + 121), à confirmer dans le Symfony Profiler |
| Nombre d'images chargées | **121** (toutes au chargement) | Nombre de lignes `modeles_files` liées aux 21 galaxies |
| Poids des images chargées | **737 Mo** | Somme des tailles des fichiers affichés |
| Plus grosse image | **19,3 Mo**, jusqu'à 6000 px de large | `ls -S assets/img` et colonnes `width`/`height` |
| Temps théorique de téléchargement en 4G lente (1,6 Mbit/s, profil Lighthouse) | **environ 1 h** | 737 Mo × 8 / 1,6 Mbit/s |
| Temps théorique sur la fibre (100 Mbit/s) | **environ 1 min** | 737 Mo × 8 / 100 Mbit/s |
| Plan SQL sur `modeles_files` | Seq Scan | `EXPLAIN ANALYZE SELECT * FROM modeles_files WHERE modeles_id = '...'` |

Mesures réelles, réalisées sur l'application lancée (PHP 8.3, PostgreSQL 16, base `var/db.sql`, assets compilés avec `asset-map:compile`, Lighthouse 12 en Chrome headless, throttling simulé par défaut) :

| Mesure | Mobile | Desktop |
|---|---|---|
| Score Lighthouse Performance | **44 / 100** | **75 / 100** |
| LCP (Largest Contentful Paint) | **621,5 s** (plus de 10 minutes) | **65,8 s** |
| FCP (First Contentful Paint) | 1,1 s | 0,3 s |
| Total Blocking Time | 3 120 ms | 40 ms |
| CLS | 0,006 | 0,003 |
| Poids total transféré | **703 Mo** (719 694 Kio) | **703 Mo** |
| Nombre de requêtes HTTP | 125 | 125 |

Côté serveur (Symfony Profiler, panneau Doctrine) :

| Mesure | Valeur avant |
|---|---|
| Requêtes SQL | **164** (4 requêtes différentes répétées en boucle) |
| Temps passé en base | **59,6 ms** |
| Temps de génération de la page (TTFB, médiane sur 20 appels, en local) | **82 ms** |

> Le LCP mobile de plus de 10 minutes confirme que le poids des images est le problème principal : le FCP est bon (1,1 s, le texte s'affiche vite), mais la grande image de la première guitare met une éternité à arriver.

> Remarque : avec la commande du README (`php -S 0.0.0.0:8000 -t public/`) et sans `asset-map:compile`, le serveur intégré de PHP répond **404** à toutes les URL d'assets (CSS et images), car il ne transmet pas à Symfony les requêtes qui ressemblent à des fichiers. La compilation des assets est donc nécessaire, et elle fait aussi partie de la mise en production (section 4.7).

Ces chiffres confirment les hypothèses : **le poids des images (H1) explique à lui seul l'essentiel de la lenteur**, puis le serveur en mode dev mono-processus (H4) et les 164 requêtes SQL (H2) aggravent le temps de réponse serveur (TTFB).

## 4. Solutions mises en place

### 4.1 Images : redimensionnement, WebP, `srcset` et lazy loading (H1)

1. **Génération de versions optimisées.** Chaque image affichée est convertie en **WebP** (qualité 75) dans 5 largeurs : 160, 320, 640, 1024 et 1600 px, dans `assets/optimized/<nom>-<largeur>.webp`. La rotation EXIF est appliquée pour que les photos restent dans le bon sens. Les 605 fichiers ont été générés et sont inclus dans la PR. La commande Symfony `php bin/console app:images:optimize` permet de les régénérer quand de nouvelles photos sont ajoutées.
2. **`srcset` + `sizes`.** Le navigateur choisit lui-même la plus petite image suffisante : 640 px sur mobile, 1024 ou 1600 px sur grand écran ou écran Retina. Les miniatures utilisent les versions 160 et 320 px.
3. **`loading="lazy"`** sur toutes les images sauf la première grande image. Celles qui sont en bas de page ne sont téléchargées qu'au défilement.
4. **Optimisation du LCP.** La première grande image (l'élément LCP) n'est **pas** en lazy loading, elle reçoit `fetchpriority="high"` et elle est préchargée dans le `<head>` (`<link rel="preload" as="image" imagesrcset=...>`).
5. **`width` et `height`** sur chaque `<img>`, calculés à partir des dimensions stockées en base, pour que le navigateur réserve la place et éviter les décalages (CLS). Ajout de `decoding="async"`.

### 4.2 Une seule requête SQL au lieu de 164 (H2)

Nouvelle méthode `GalaxyRepository::findForCarousel()` : une seule requête avec des jointures, qui ne sélectionne que les colonnes utiles.

```sql
SELECT g.id AS galaxy_id, g.title, g.description, f.filename_disk, f.width, f.height
FROM galaxy g
LEFT JOIN modeles_files mf ON mf.modeles_id = g.modele
LEFT JOIN directus_files f ON f.id = mf.directus_files_id
WHERE g.status = 'published'
ORDER BY g.sort ASC NULLS LAST, g.id, CAST(mf.id AS INTEGER)
```

Les lignes sont ensuite regroupées par galaxie en PHP. Avantages :
- 1 aller-retour vers PostgreSQL au lieu de 164 ;
- pas d'hydratation d'objets Doctrine complets (on lit des tableaux) ;
- suppression de la requête inutile sur `modeles` ;
- bonus fonctionnel : seules les galaxies publiées s'affichent, dans l'ordre défini par le champ `sort`, et une galaxie sans photo ne fait plus planter la page (le code d'origine accédait à `files[0]` sans vérifier).

Le contrôleur ne dépend plus que de `GalaxyRepository`.

### 4.3 Index en base de données (H3)

Migration `Version20261208120000` (et fichier équivalent `var/sql/indexes.sql` pour une base importée directement avec `psql`) :

- `modeles_files (modeles_id, directus_files_id)` : index composite qui couvre la jointure ;
- `modeles_files (directus_files_id)` ;
- `galaxy (status, sort)` : pour le filtre et le tri ;
- `galaxy (modele)`.

Les index sont aussi déclarés sur les entités (`#[ORM\Index]`) pour que le mapping Doctrine reste cohérent avec le schéma.

### 4.4 Cache HTTP (H4)

Le contrôleur ajoute `Cache-Control: public, max-age=300, s-maxage=3600` et un **ETag**. Une visite répétée dans les 5 minutes ne recontacte pas le serveur. Ensuite, le navigateur reçoit un `304 Not Modified` sans contenu si la page n'a pas changé. Un proxy ou un CDN placé devant peut garder la page 1 heure.

### 4.5 Serveur PHP : OPcache (H4)

Le `Dockerfile` active **OPcache** (bytecode PHP gardé en mémoire) et le *realpath cache*. Il compile aussi GD avec JPEG/WebP et EXIF, nécessaires à la commande d'optimisation des images.

### 4.6 Front-end (H6)

Ajout de `<meta name="viewport">`, `lang="fr"`, d'un vrai `<title>`, d'une meta description et de textes `alt` (titre de la guitare sans balises HTML).

### 4.7 Passage en production (H4), procédure recommandée

Ces étapes ne modifient pas le code, mais elles sont indispensables sur le serveur :

```bash
# Dans .env.local sur le serveur
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=<une valeur aléatoire>

composer install --no-dev --optimize-autoloader
php bin/console importmap:install              # dépendances JS de l'importmap
php bin/console tailwind:build --minify        # CSS Tailwind minifié
php bin/console asset-map:compile              # assets copiés en fichiers statiques versionnés dans public/assets
php bin/console doctrine:migrations:migrate    # création des index
php bin/console cache:clear && php bin/console cache:warmup
```

Il faut aussi remplacer `php -S` par un vrai serveur web (Apache, déjà présent dans l'image Docker, ou Nginx + PHP-FPM) capable de traiter plusieurs requêtes en parallèle, de servir les fichiers statiques sans passer par PHP, de compresser en gzip/Brotli, d'utiliser HTTP/2 et d'envoyer `Cache-Control: max-age=31536000, immutable` sur `/assets/` (les noms de fichiers contiennent un hash, donc on peut les garder en cache un an sans risque).

## 5. Conclusion : nouvelles mesures et pistes futures

### 5.1 Mesures après correction

Mêmes conditions de mesure qu'en section 3.2.

**Lighthouse**

| Mesure | Mobile avant | Mobile après | Desktop avant | Desktop après |
|---|---|---|---|---|
| Score Performance | 44 | **97** (dev) / **99** (prod) | 75 | **100** |
| LCP | 621,5 s | **2,6 s** (dev) / **2,0 s** (prod) | 65,8 s | **0,4 s** |
| FCP | 1,1 s | 1,4 s | 0,3 s | 0,3 s |
| Total Blocking Time | 3 120 ms | **0 ms** | 40 ms | **0 ms** |
| CLS | 0,006 | 0,02 | 0,003 | 0,008 |
| Poids transféré | 703 Mo | **798 Kio** | 703 Mo | **468 Kio** |
| Requêtes HTTP au chargement | 125 | 46 (lazy loading) | 125 | 46 |

**Serveur et base de données**

| Mesure | Avant | Après | Gain |
|---|---|---|---|
| Requêtes SQL (Profiler) | 164 | **1** | -99,4 % |
| Temps passé en base | 59,6 ms | **3,1 ms** | ÷ 19 |
| TTFB médian (20 appels, local) | 82 ms | **33 ms** | ÷ 2,5 |
| Poids de la plus grosse image téléchargée | 19,3 Mo | 166 Ko max (1024 px WebP), 61 Ko en moyenne | ≈ -99 % |
| Poids de toutes les images de la page (grande image en 1024 px, miniatures en 160 px) | 737 Mo | **1,6 Mo** | ÷ 450 |
| Cache navigateur | aucun (`no-cache, private`) | `public, max-age=300` + ETag (réponse `304` vérifiée) | |
| Index | clés primaires seulement | 4 index créés par la migration | |

Toutes les hypothèses sont confirmées. La page passe de « inutilisable sur mobile » (LCP de 10 minutes, 703 Mo) à un score de 97-99 sur mobile et 100 sur desktop, avec un poids divisé par environ 900. Sur la table `modeles_files` (164 lignes), PostgreSQL peut encore préférer un Seq Scan parce que la table est minuscule, ce qui est normal. Les index servent surtout quand le catalogue grandit.

> Ces mesures sont faites en local : la latence réelle Canada-France (H5) s'ajoutera en production. C'est l'objet des pistes ci-dessous.

### 5.2 Pistes pour aller plus loin

1. **CDN** (Cloudflare, Bunny, etc.) devant le site pour servir les images et la page depuis l'Europe. Cela supprime la latence transatlantique (H5). Autre option : **déplacer le VPS en France**, plus près des clients.
2. **Service d'images à la volée** (Directus, qui stocke déjà les fichiers sur S3, sait générer des miniatures ; ou LiipImagineBundle, imgproxy) : on n'aurait plus à pré-générer les fichiers.
3. **Format AVIF** en plus du WebP via `<picture>` (environ 20 à 30 % plus léger).
4. **Retirer les originaux de 900 Mo du dépôt Git** et les stocker sur un stockage objet. Le dépôt et les déploiements seront bien plus rapides.
5. **Cache applicatif** (Redis ou cache Symfony) du résultat de la requête, ou cache HTTP inverse (Symfony HttpCache, Varnish), pour ne plus solliciter PostgreSQL du tout sur cette page.
6. **Mise en page responsive** : actuellement, les deux colonnes restent côte à côte même sur mobile. Il faut une colonne unique sur petit écran.
7. **Vrai carrousel** : n'afficher qu'une guitare à la fois, avec chargement des suivantes à la demande, au lieu de 21 sections empilées.
8. **Surveillance continue** : Lighthouse CI dans la chaîne d'intégration, et suivi des Core Web Vitals réels (CrUX, Google Search Console) pour détecter toute régression.

---

## 6. Annexe : fichiers modifiés et procédure de test

### Fichiers modifiés ou ajoutés

| Fichier | Changement |
|---|---|
| `app/src/Controller/CarouselController.php` | Une seule requête, cache HTTP + ETag |
| `app/src/Repository/GalaxyRepository.php` | Nouvelle méthode `findForCarousel()` (jointures) |
| `app/src/Entity/Galaxy.php`, `app/src/Entity/ModelesFiles.php` | Déclaration des index |
| `app/migrations/Version20261208120000.php` | Migration de création des index |
| `app/var/sql/indexes.sql` | Mêmes index en SQL brut |
| `app/templates/base.html.twig` | viewport, lang, blocs meta/preload |
| `app/templates/carousel/index.html.twig` | srcset, sizes, lazy, fetchpriority, preload LCP, width/height, alt |
| `app/src/Command/OptimizeImagesCommand.php` | Commande `app:images:optimize` |
| `app/assets/optimized/*.webp` | 605 images optimisées (20 Mo au total) |
| `app/config/packages/asset_mapper.yaml` | Exclusion des photos originales de l'AssetMapper (évite de copier 900 Mo dans `public/assets`) |
| `README.md` | Étapes d'installation complétées (migration, compilation des assets) |
| `Dockerfile` | GD (JPEG/WebP), EXIF, OPcache |
| `ANALYSE.md` | Ce document |

### Procédure de mesure

```bash
docker compose up -d --build
docker compose exec optimization-php composer install
docker compose exec optimization-php bin/console d:d:c
psql postgres://postgres:password@localhost/guitareboissieres -f app/var/db.sql
docker compose exec optimization-php bin/console doctrine:migrations:migrate -n
docker compose exec optimization-php bin/console importmap:install
docker compose exec optimization-php bin/console asset-map:compile
docker compose exec optimization-php php -S 0.0.0.0:8000 -t public/
```

1. Ouvrir `http://127.0.0.1:8888/carousel` dans Chrome en navigation privée.
2. DevTools, onglet Network : cocher « Disable cache », relever le nombre de requêtes et le poids transféré.
3. DevTools, onglet Lighthouse : catégorie Performance, mobile puis desktop, et relever le score, le LCP et le CLS.
4. Barre de debug Symfony, icône base de données : relever le nombre de requêtes SQL.
5. Faire la même chose sur la branche d'origine (`main`) pour la colonne « Avant » (il faut aussi y lancer `asset-map:compile`, sinon les images répondent en 404).
