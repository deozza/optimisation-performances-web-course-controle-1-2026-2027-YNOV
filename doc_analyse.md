# Analyse de performance — page `/carousel`

## 1. Introduction

L'application est une boutique de guitares artisanales. La page `/carousel` présente
les modèles disponibles avec une photo principale et plusieurs vignettes. Le
mainteneur constate une chute du trafic et du chiffre d'affaires depuis la
réécriture du site.

La performance web est importante pour plusieurs raisons :

- **Conversion** : chaque seconde de chargement supplémentaire fait perdre des
  visiteurs et des ventes. Sur mobile, une page lente est souvent quittée avant
  même d'être lue.
- **Référencement** : Google utilise les Core Web Vitals (LCP, INP, CLS) comme
  signal de qualité. Une page lourde est pénalisée.
- **Coût d'infrastructure** : le site tourne sur un VPS de 2 cœurs et 2 Go de
  RAM, situé au Canada. Chaque octet et chaque requête SQL coûtent des ressources
  et de la latence pour les visiteurs.
- **Expérience utilisateur** : images qui arrivent une par une, mise en page qui
  saute, temps d'attente avant de voir les guitares.

L'objectif de cette analyse est d'identifier les causes de la lenteur, de les
mesurer, puis de proposer et d'implémenter des correctifs.

## 2. Hypothèses

### H1 — Les images sont le premier facteur de lenteur

Le dossier `app/assets/img` contient **230 fichiers pour 918 Mo**. La page
affiche **121 images**. La plupart des photos sont des JPEG de **6000 × 4000
pixels** pesant entre 8 et 19 Mo, alors qu'elles sont affichées :

- en **640 px de haut** pour l'image principale ;
- en **56 px de haut maximum** pour les vignettes.

Le navigateur télécharge donc des images 10 à 100 fois plus grandes que leur
taille d'affichage. Aucun format moderne (WebP/AVIF), aucun `srcset`, aucun
`loading="lazy"` et aucune dimension intrinsèque ne sont utilisés.

### H2 — Problème N+1 dans le contrôleur

`CarouselController::index()` fait :

1. `galaxyRepository->findAll()` : 1 requête ;
2. pour chaque galaxie, `modelesRepository->find()` : 21 requêtes ;
3. pour chaque galaxie, `modelesFilesRepository->findBy()` : 21 requêtes ;
4. pour chaque fichier, `directusFilesRepository->find()` : 121 requêtes.

Soit **164 requêtes SQL** pour afficher une seule page. Chaque requête est
simple, mais les allers-retours répétés entre PHP et PostgreSQL s'accumulent,
surtout si la base est distante ou chargée.

### H3 — Index manquants sur les colonnes de jointure

Les colonnes utilisées pour relier les tables n'ont pas d'index :

- `galaxy.modele` ;
- `modeles_files.modeles_id` ;
- `modeles_files.directus_files_id`.

Sur les 21 lignes actuelles, PostgreSQL fait des parcours séquentiels. Avec un
catalogue plus gros, ces jointures deviennent coûteuses.

### H4 — Serveur de développement mono-thread

L'installation lance `php -S 0.0.0.0:8000 -t public/`. Le serveur web intégré à
PHP est **mono-thread** : il traite les requêtes une par une. Pendant qu'il sert
une image de 13 Mo, il ne peut pas répondre à une autre requête. Il n'y a pas
non plus d'OPcache activé, ni de compression, ni d'en-têtes de cache pour les
fichiers statiques.

### H5 — Absence de cache HTTP et de compression

La page n'envoie pas de `Cache-Control` public. Apache n'est pas configuré pour
compresser le HTML/CSS/JS ni pour mettre en cache les images. Chaque visite
retélécharge donc tout.

### H6 — Installation et configuration fragiles

Les journaux d'installation montrent :

- `Warning: Undefined array key "APP_DEBUG"` ;
- `EnvNotFoundException: Environment variable not found: "DEFAULT_URI"`.

Le fichier `.env.dist` ne définit pas ces variables. L'import de la base
demande `psql` sur l'hôte et le dump contient un propriétaire `"user"` qui
n'existe pas dans le conteneur. Ces problèmes ne sont pas la cause directe de
la lenteur, mais ils empêchent une installation reproductible et donc une mesure
fiable.

## 3. Tests et mesures

### Environnement de mesure

- Docker Compose, PHP 8.4, Symfony 7.2, PostgreSQL.
- Mesures locales sur la machine de développement (loopback). La latence réseau
  réelle n'est pas incluse : sur un vrai VPS au Canada avec des visiteurs en
  Europe, les écarts seraient encore plus grands.
- Navigateur Chromium, viewport 1000 × 700, DPR 1.

### Outils utilisés

- **Symfony Profiler** : nombre de requêtes SQL et temps de requête.
- **curl** : temps de réponse, taille du HTML, en-têtes HTTP.
- **Chrome DevTools / performance entries** : nombre d'images, poids réellement
  transféré, `loadEventEnd`.
- **Lighthouse** : contrôle accessibilité, bonnes pratiques, SEO.
- **`du`, `identify`** : poids et dimensions des images.
- **`EXPLAIN (ANALYZE, BUFFERS)`** : plan d'exécution de la requête de jointure.

### Mesures avant correction

| Indicateur | Valeur |
|---|---:|
| Requêtes SQL pour `/carousel` | **164** |
| Temps d'exécution SQL (profiler) | **14,12 ms** |
| Balises `<img>` | **121** |
| Poids total des images téléchargées | **702,7 Mo** |
| Taille du dossier `assets/img` | **918 Mo** |
| Dimensions typiques des photos | **6000 × 4000 px** |
| Poids d'une photo principale | **8 à 19 Mo** |
| Taille du HTML (dev) | **66 Ko** |
| Temps de réponse local (dev, `php -S`) | **45 à 57 ms** |
| Compression HTTP | absente |
| Cache des images | absent |
| OPcache | absent |
| Index sur les colonnes de jointure | absents |

Détail des 164 requêtes : `1 + 21 + 21 + 121 = 164`.

Exemple de photo : `f9a2793d-…JPG` pèse **19,3 Mo** et mesure
**6000 × 4000 px**, pour un affichage de 640 px de haut.

En mode développement, AssetMapper sert aussi les fichiers `.JPG` avec un
`Content-Type: text/html` (extension en majuscules non reconnue), ce qui peut
perturber le navigateur. Les variantes WebP corrigent ce point.

### Mesures après correction

| Indicateur | Avant | Après | Gain |
|---|---:|---:|---:|
| Requêtes SQL | 164 | **1** | **-99,4 %** |
| Temps SQL (profiler) | 14,12 ms | **3,11 ms** | **-78 %** |
| Poids des images | 702,7 Mo | **1,85 Mo** | **-99,7 %** |
| Nombre d'images | 121 | 121 | — |
| Taille HTML brute | 66 Ko | 77,5 Ko | +17 % (srcset) |
| Taille HTML gzip | non compressé | **10,2 Ko** | — |
| Temps de réponse local (prod, Apache) | ~45–57 ms | **15–25 ms** | **~2×** |
| Cache images | absent | **1 an** | — |
| Compression CSS | absente | **gzip, 2 Ko** | — |
| OPcache | absent | **activé** | — |

Le poids de 1,85 Mo correspond aux 121 images réellement chargées par le
navigateur, mesurées avec `fetch(..., {cache: 'reload'})` sur les URL choisies
par `srcset`. Les variantes 1200 px sont choisies pour les images principales et
les variantes 300/600 px pour les vignettes.

La requête unique s'exécute en **0,28 ms** côté PostgreSQL
(`EXPLAIN ANALYZE`), avec 26 buffers lus.

## 4. Solutions

### 4.1 Remplacer le N+1 par une seule requête

`GalaxyRepository::findCarouselData()` exécute une jointure unique :

```sql
SELECT
    g.id AS galaxy_id,
    g.title,
    g.description,
    d.filename_disk,
    d.width AS file_width,
    d.height AS file_height
FROM galaxy g
LEFT JOIN modeles m ON m.id = g.modele
LEFT JOIN modeles_files mf ON mf.modeles_id = m.id
LEFT JOIN directus_files d ON d.id = mf.directus_files_id
ORDER BY g.sort ASC NULLS LAST, g.id ASC, mf.id ASC
```

Le contrôleur regroupe ensuite les lignes par galaxie en PHP. Une seule requête
remplace les 164 requêtes précédentes.

### 4.2 Ajouter les index de jointure

Les index sont ajoutés dans `app/var/db.sql` et dans une migration Doctrine :

```sql
CREATE INDEX IF NOT EXISTS idx_galaxy_modele ON public.galaxy (modele);
CREATE INDEX IF NOT EXISTS idx_galaxy_sort ON public.galaxy (sort);
CREATE INDEX IF NOT EXISTS idx_modeles_files_modeles_id ON public.modeles_files (modeles_id);
CREATE INDEX IF NOT EXISTS idx_modeles_files_directus_files_id ON public.modeles_files (directus_files_id);
```

### 4.3 Générer des images responsives WebP

Une commande Symfony génère trois variantes pour chaque image :

```bash
docker compose exec optimization-php bin/console app:images:optimize
```

- largeurs : **300 px, 600 px, 1200 px** ;
- format : **WebP**, qualité 75 ;
- orientation EXIF corrigée ;
- sortie dans `app/assets/img/optimized/`.

Le template utilise ensuite `srcset`, `sizes`, `loading="lazy"`,
`decoding="async"`, `fetchpriority` et les dimensions intrinsèques. La première
image est chargée en `eager`/`high`, les autres en `lazy`. Un filtre Twig
`image_variant()` renvoie la variante si elle existe, sinon l'original.

Exemple :

```twig
<img
    src="{{ asset(image_variant(hero.filename_disk, 600)) }}"
    srcset="{{ asset(image_variant(hero.filename_disk, 600)) }} 600w,
            {{ asset(image_variant(hero.filename_disk, 1200)) }} 1200w"
    sizes="(min-width: 1024px) 42vw, 100vw"
    loading="{{ loop.first ? 'eager' : 'lazy' }}"
    fetchpriority="{{ loop.first ? 'high' : 'auto' }}"
    decoding="async">
```

La propriété CSS `content-visibility: auto` évite aussi le calcul de mise en
page des sections hors écran.

### 4.4 Servir l'application avec Apache, pas avec `php -S`

Le `Dockerfile` et le `docker-compose.yml` ont été corrigés :

- Apache sert `public/` comme racine du site ;
- le port `8888` pointe vers le port `80` d'Apache ;
- les fichiers statiques (images, CSS, JS) sont servis directement par Apache,
  sans passer par PHP ;
- `mod_deflate` compresse HTML/CSS/JS ;
- `mod_expires` ajoute un cache d'un an sur les assets ;
- OPcache est activé ;
- un `.htaccess` Symfony est ajouté dans `public/`.

### 4.5 Ajouter un cache HTTP sur la page

Le contrôleur porte l'attribut :

```php
#[Cache(public: true, maxage: 60, smaxage: 300)]
```

Le navigateur peut réutiliser la page pendant 60 secondes et un éventuel
reverse proxy pendant 300 secondes. Cela réduit les hits PHP/PostgreSQL sur une
page dont le contenu change rarement.

### 4.6 Rendre l'installation reproductible

- `APP_DEBUG` et `DEFAULT_URI` sont ajoutés à `.env.dist`.
- Le dump SQL appartient à `postgres` au lieu de `"user"`.
- Le README importe la base via le conteneur PostgreSQL, sans `psql` sur l'hôte.
- Le volume PostgreSQL pointe vers `/var/lib/postgresql/data` (chemin correct).
- Les étapes de production (`tailwind:build`, `asset-map:compile`,
  `cache:warmup`) sont documentées.

## 5. Conclusion

### Nouvelles mesures de validation

Les mesures après correction confirment les hypothèses :

- **164 → 1 requête SQL** ;
- **702,7 Mo → 1,85 Mo d'images**, soit environ **380 fois moins** ;
- **14,12 ms → 3,11 ms** de temps SQL ;
- HTML compressé à **10,2 Ko** ;
- images WebP servies par Apache avec un cache d'un an ;
- temps de réponse local en production **15–25 ms**.

La page est donc beaucoup plus légère et beaucoup moins dépendante de la base
de données. Sur le VPS cible (2 cœurs, 2 Go), cela réduit fortement la pression
sur PHP, PostgreSQL et la bande passante.

### Améliorations futures

- **CDN** devant les images et les assets statiques, avec cache à l'edge.
- **AVIF** en plus du WebP, avec `<picture>` et fallback WebP.
- **Service d'images** (Cloudinary, imgproxy, Thumbor) pour redimensionner à la
  demande et servir le bon format selon le navigateur.
- **Pagination ou chargement progressif** des sections du carrousel au lieu de
  rendre les 21 sections d'un coup.
- **HTTP/2 ou HTTP/3** et **Brotli** au niveau du serveur.
- **Cache Redis** pour les données du carrousel et les sessions.
- **Reverse proxy/Varnish** pour le cache de page complet.
- **PHP-FPM + Nginx** à la place de `mod_php`, pour de meilleures performances
  sous charge.
- **Surveillance réelle** : RUM (Real User Monitoring), Core Web Vitals,
  Blackfire/Tideways pour profiler en production.
- **Optimisation de la base** : index composites, `ANALYZE`, éventuellement
  réplica de lecture si le catalogue grandit.
- **Préchargement** des images du premier écran et `preconnect` vers le CDN.
- **Compression des images à l'upload** : refuser ou redimensionner les photos
  de 6000 × 4000 px dès l'import dans Directus.
