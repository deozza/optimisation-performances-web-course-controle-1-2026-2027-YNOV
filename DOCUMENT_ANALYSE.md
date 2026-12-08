# Analyse de performance – page `/carousel`

> Boutique Guitares Boissières – Symfony 7 / Tailwind / PostgreSQL
> Hébergement : 1 VPS (2 cœurs, 2 Go de RAM) situé au Canada

---

## 1. Introduction – pourquoi la performance est importante

Après la refonte du site, le trafic de la page `/carousel` est devenu quasi inexistant et le chiffre d'affaires baisse. En ouvrant la page, on comprend vite pourquoi : en local, sans aucun réseau entre le serveur et moi, **elle met plus d'une minute et demie à s'afficher**.

La performance a un impact direct sur le business :

- **Les visiteurs partent.** Au-delà de 3 secondes d'attente, une grande partie des internautes quittent la page. Une page qui met plus d'une minute ne sera jamais vue, et aucune guitare ne sera vendue.
- **Google pénalise les pages lentes.** Les Core Web Vitals (LCP, CLS, INP) comptent dans le classement. Une page lente descend dans les résultats de recherche, ce qui fait encore moins de trafic : c'est un cercle vicieux qui colle à la chute observée.
- **Le serveur est petit.** Avec 2 cœurs et 2 Go de RAM, quelques visites simultanées qui l'occupent chacune une minute et demie suffisent à le saturer.
- **Le mobile.** Télécharger des centaines de Mo d'images en 4G est impossible, et ça coûte cher en forfait.

---

## 2. Hypothèses – qu'est-ce qui ne va pas avec l'application ?

J'ai lu `CarouselController.php`, les templates Twig, les entités et `db.sql`, puis j'ai classé les problèmes du plus grave au moins grave.

**H1 – Les images sont beaucoup trop lourdes (problème principal).**
`assets/img` contient **230 photos pour 918 Mo**. Ce sont surtout des JPG bruts d'appareil photo (Sony A7 III, ≈ 6000 × 4000 px) qui pèsent **6,6 Mo en moyenne et jusqu'à 19 Mo**. Ils sont affichés dans un bloc de **640 px de haut**, ou en **miniatures de 56 px**. Comme le dit le cours : _« pourquoi utiliser une image 4k alors que le container fait 500px ? »_ En plus, les **121 images** de la page sont chargées immédiatement, sans `loading="lazy"`.

**H2 – Les images passent par PHP au lieu d'être servies comme de simples fichiers.**
Chaque image est appelée avec `{{ asset('img/...') }}`, qui passe par **AssetMapper**. En mode dev, celui-ci lit chaque fichier pour calculer son empreinte (hash), et lire 121 fichiers de plusieurs Mo prend énormément de temps. De plus, `public/` ne contient que `index.php` : **chaque image est envoyée par Symfony**, alors que le serveur `php -S` ne traite qu'une requête à la fois.

**H3 – Le problème N+1.**

```php
$galaxies = $galaxyRepository->findAll();                 // 1 requête
foreach ($galaxies as $galaxy) {                          // 21 galaxies
    $modele = $modelesRepository->find(...);              // +1 requête par galaxie (inutile : on a déjà l'id)
    $modelesFiles = $modelesFilesRepository->findBy(...); // +1 requête par galaxie
    foreach ($modelesFiles as $modelesFile) {
        $file = $directusFilesRepository->find(...);      // +1 requête par image
    }
}
```

Une requête dans une boucle, elle-même dans une boucle, donne **164 requêtes** (1 + 21 + 21 + 121) pour une seule page. Le cours conseille de _réduire les boucles imbriquées_ et de _préférer une jointure_. Chaque requête récupère aussi **toutes les colonnes** (l'équivalent d'un `SELECT *`) alors que la page n'en utilise que 3.

**H4 – La base de données n'est pas optimisée.**
Il n'y a **aucun index** sur les colonnes de recherche (`modeles_files.modeles_id`, `modeles_files.directus_files_id`, `galaxy.modele`), **aucune clé étrangère**, et de **mauvais types** : tout est en `varchar(255)`, même les dates, les tailles et les dimensions.

**H5 – SEO et structure de la page.**
Le `<title>` est « Hello CarouselController! », le titre par défaut de Symfony. Il n'y a ni `meta description`, ni `lang` sur `<html>`, ni `alt` sur les images, ni `width`/`height` (ce qui provoque des décalages, le CLS), ni `robots.txt`.

**H6 – L'infrastructure.**
Le serveur est **au Canada** alors que les clients sont en France (environ 100 ms de latence par requête), et il n'y a ni CDN ni cache.

**H7 – Le CSS n'est pas minifié (problème mineur).**
Le seul fichier CSS de la page, généré par Tailwind (`var/tailwind/app.built.css`, 13,7 ko), garde tous ses espaces, sauts de ligne et indentations. Le cours recommande de _minifier les fichiers CSS et JS_. Le gain attendu reste faible à côté du poids des images.

---

## 3. Tests et mesures

### Outils utilisés

| Outil                                 | Ce qu'il mesure                                                       | Hypothèses |
| ------------------------------------- | --------------------------------------------------------------------- | ---------- |
| **Symfony Profiler / barre de debug** | Temps serveur, temps Twig, requêtes SQL, mémoire                      | H2, H3     |
| **Chrome DevTools – onglet Réseau**   | Nombre de requêtes, poids téléchargé, type et durée de chaque fichier | H1, H2, H7 |
| **Google Lighthouse**                 | Scores Performance / SEO, Core Web Vitals (LCP, CLS, TBT)             | H1, H5     |
| **`EXPLAIN ANALYZE`** (PostgreSQL)    | Plan d'exécution, utilisation ou non d'un index                       | H4         |

### Mesures « avant » (local, environnement dev, cache navigateur désactivé)

**Symfony Profiler.** Le temps total est de **102 569 ms**, dont **93 918 ms de rendu Twig** (92 %). Symfony ne met que 3 139 ms à démarrer : c'est bien le rendu de la page qui pose problème, ce qui confirme H2. Twig ne rend pourtant que 5 templates : c'est ce qui est fait à l'intérieur (les 121 `asset()` sur des images de plusieurs Mo) qui coûte cher.

![Barre de debug Symfony avant optimisation](captures/barre-symfony-avant.png)

![Profiler Symfony – onglet Performance avant optimisation](captures/profiler-performance-avant.png)

![Profiler Symfony – onglet Twig avant optimisation](captures/profiler-twig-avant.png)

**Onglet Doctrine.** On compte **164 requêtes, mais seulement 4 différentes** : 1 sur `galaxy`, 21 sur `modeles`, 21 sur `modeles_files` et 121 sur `directus_files`. C'est la signature du N+1 (H3).

![Profiler Symfony – onglet Doctrine avant optimisation](captures/profiler-doctrine-avant.png)

**Onglet Réseau.** La page fait **125 requêtes, dont 121 images**, pour **191 Mo téléchargés** (99,9 % d'images). Plusieurs images dépassent **10 Mo**, chacune met **de 42 s à près de 2 min** à arriver, et le chargement complet dépasse **3 minutes**. Les images arrivent avec le type **`text/html`** : la preuve qu'elles passent par PHP/Symfony au lieu d'être servies en statique (H1, H2).

![Chrome DevTools – onglet Réseau avant optimisation](captures/reseau-images-avant.png)

**Lighthouse.** **L'analyse échoue** avec l'erreur `NO_FCP` : aucun contenu ne s'affiche dans le temps imparti. La page est si lente que l'outil de Google abandonne, et le robot d'indexation de Google aussi, d'où la perte de référencement. Lighthouse rappelle qu'en 3G, 1 Mo prend au moins 5 s à télécharger : avec 191 Mo, il faudrait **plus de 15 minutes** sur mobile.

![Lighthouse – échec de l'analyse avant optimisation (NO_FCP)](captures/lighthouse-avant.png)

**`EXPLAIN ANALYZE`** sur la recherche des images d'un modèle (requête lancée 21 fois par page) :

```
 Seq Scan on modeles_files  (cost=0.03..5.08 rows=6 width=77) (actual time=0.277..0.473 rows=5.00 loops=1)
   Rows Removed by Filter: 159
 Execution Time: 1.912 ms
```

`Seq Scan` veut dire que PostgreSQL lit **toute la table** faute d'index : pour trouver 5 lignes, il en lit 164 et en jette 159 (H4). Avec si peu de lignes, ce n'est pas la cause actuelle de la lenteur, mais le coût grandira avec la table. L'index est donc une correction **préventive**.

> **Remarque.** En rechargeant la page, Symfony n'affiche plus que ≈ 7,4 s, car AssetMapper a mis en cache les empreintes des images. Les 102 s correspondent au premier affichage après chaque déploiement. Même avec ce cache, il faut toujours **plus de 3 minutes et 191 Mo** côté navigateur, et les **164 requêtes** restent. **Les images sont donc la priorité n°1.**

---

## 4. Solutions – corrections de programmation

### 4.1 Images : redimensionner, convertir en WebP, lazy loading (H1)

J'ai créé une **commande Symfony**, [`src/Command/OptimizeImagesCommand.php`](app/src/Command/OptimizeImagesCommand.php), qui traite les 230 photos d'un coup. Pour chacune, elle génère deux WebP (qualité 75), sans toucher aux originaux :

- `public/img/<nom>.webp` : l'image principale, petit côté ramené à **1000 px** ;
- `public/img/thumbs/<nom>.webp` : la miniature, petit côté ramené à **200 px**.

```
$ docker compose exec optimization-php php bin/console app:optimize-images --force
 230/230 [▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓] 100%
 [OK] 230 images traitées : 961.7 Mo avant -> 14.8 Mo après (images + miniatures).
```

**Les images passent de 961,7 Mo à 14,8 Mo, soit 65 fois moins.**

Dans le template, j'ai ajouté `loading="lazy"` sur toutes les images sauf la première (chargée en priorité avec `fetchpriority="high"`), ainsi que `width`/`height` pour éviter le CLS.

**Difficultés rencontrées :**

- L'extension `gd` de PHP ne savait lire ni le JPEG ni le WebP (`gd_info()` renvoyait `false`). J'ai corrigé le [`Dockerfile`](Dockerfile) (`libjpeg62-turbo-dev` et `docker-php-ext-configure gd --with-jpeg --with-webp`), puis reconstruit le conteneur.
- Deux fichiers nommés `.JPG` étaient en réalité des WebP. La commande détecte maintenant le vrai format avec `getimagesize` au lieu de se fier à l'extension.
- **23 photos ressortaient couchées.** L'appareil photo les enregistre « couchées », avec une indication de rotation (orientation EXIF 6 ou 8) que les navigateurs appliquent mais que GD ignore. Comme l'extension PHP `exif` n'est pas installée, la commande lit elle-même cette valeur et tourne l'image avant de la redimensionner. Une option **`--force`** permet de régénérer toutes les images.

**Vérifications finales :** `lint:twig` (« All 2 Twig files contain valid syntax ») et `php -l` sur les 6 fichiers PHP modifiés (« No syntax errors detected ») : aucune erreur.

### 4.2 Servir les images en statique (H2)

Les images optimisées sont dans `public/img/` et appelées directement (`/img/xxx.webp`) : le serveur les envoie sans démarrer Symfony. Dans [`config/packages/asset_mapper.yaml`](app/config/packages/asset_mapper.yaml), j'ai exclu `assets/img` (`excluded_patterns`), pour qu'AssetMapper ne lise plus les 918 Mo d'originaux et ne les copie pas en production.

### 4.3 Supprimer le N+1 (H3)

Dans [`src/Repository/GalaxyRepository.php`](app/src/Repository/GalaxyRepository.php), la méthode **`findCarousel()`** récupère toute la page en **2 requêtes** :

1. `SELECT title, description, modele FROM galaxy` : uniquement les colonnes utiles ;
2. `SELECT ... FROM modeles_files mf INNER JOIN directus_files df ON df.id = mf.directus_files_id WHERE mf.modeles_id IN (...)` : toutes les images d'un coup, grâce à la jointure.

Les images sont ensuite rangées dans un **tableau associatif (hash map)** « modèle → images », comme recommandé dans le cours. [`CarouselController.php`](app/src/Controller/CarouselController.php) ne contient plus aucune boucle. J'ai gardé 2 requêtes plutôt qu'une pour conserver exactement le même ordre d'affichage qu'avant.

### 4.4 Index en base de données (H4)

Une **migration Doctrine**, [`migrations/Version20261208100000.php`](app/migrations/Version20261208100000.php), crée les 3 index. Ils sont aussi déclarés dans les entités (`#[ORM\Index]`) pour que le code et la base restent synchronisés.

```
$ docker compose exec optimization-php php bin/console doctrine:migrations:migrate --no-interaction
 [OK] Successfully migrated to version: DoctrineMigrations\Version20261208100000
```

Vérification avec la même requête `EXPLAIN ANALYZE` (avec `SET enable_seqscan = off`, sinon PostgreSQL préfère lire les 164 lignes d'une si petite table) :

```
   ->  Bitmap Index Scan on idx_modeles_files_modeles_id  (cost=0.00..4.19 rows=6 width=0) (actual time=0.163..0.163 rows=7.00 loops=1)
 Execution Time: 0.689 ms
```

On passe d'un **`Seq Scan`** avec 159 lignes lues pour rien (1,9 ms) à un **`Index Scan` sur notre index** (0,7 ms).

### 4.5 SEO et structure (H5)

| Élément                    | Avant                         | Après                                                                 |
| -------------------------- | ----------------------------- | --------------------------------------------------------------------- |
| `<title>`                  | « Hello CarouselController! » | « Galaxie Boissières – Guitares sur mesure »                          |
| `meta description`         | absente                       | ≈ 140 caractères décrivant la page                                    |
| `<html lang>` / `viewport` | absents                       | `lang="fr"` + `meta viewport` (mobile)                                |
| `alt` des images           | absent                        | nom de la guitare (« SATURNE HYPERION CUSTOM – photo 2 »…)            |
| `robots.txt`               | absent                        | [`public/robots.txt`](app/public/robots.txt) autorisant l'exploration |

Ces modifications sont dans [`base.html.twig`](app/templates/base.html.twig) et [`carousel/index.html.twig`](app/templates/carousel/index.html.twig).

### 4.6 Minification du CSS (H7)

```
$ docker compose exec optimization-php php bin/console tailwind:build --minify
Done in 1028ms.
```

`var/tailwind/app.built.css` passe de **13 695 à 6 894 octets**. Le gain est faible, car le CSS n'était pas le problème, mais c'est une bonne pratique du cours. L'exécutable Tailwind téléchargé (43 Mo) est ajouté au `.gitignore`. La compression Gzip/Brotli, elle, se configure sur le serveur web et non dans le code (voir la conclusion).

---

## 5. Conclusion

### Nouvelles mesures : avant / après

Mesures refaites avec les mêmes outils et dans les mêmes conditions (local, dev, cache navigateur désactivé, Lighthouse en mode Bureau).

| Indicateur                       | Avant                 | Après                       | Gain                    |
| -------------------------------- | --------------------- | --------------------------- | ----------------------- |
| Temps serveur total (Symfony)    | 102 569 ms            | **6 494 ms**                | ÷ 16                    |
| Temps de rendu Twig              | 93 918 ms             | **211 ms**                  | ÷ 445                   |
| Requêtes SQL                     | 164 (272 ms)          | **2** (≈ 51 ms)             | − 162                   |
| Mémoire (pic)                    | 6,0 Mo                | **4,0 Mo**                  | − 33 %                  |
| Requêtes HTTP                    | 125                   | **17**                      | ÷ 7 (lazy loading)      |
| Poids téléchargé                 | ≈ 191 Mo              | **398 ko**                  | ÷ 480                   |
| Type des images                  | `text/html` (via PHP) | **`webp`** (statique)       |                         |
| Lighthouse Performance           | échec (NO_FCP)        | **90 / 100**                |                         |
| LCP / FCP                        | échec                 | **0,7 s / 0,5 s**           | objectif LCP < 2,5 s ✅ |
| CLS / TBT                        | échec                 | **0,005 / 0 ms**            | objectif CLS < 0,1 ✅   |
| Accessibilité / Bonnes pratiques | échec                 | **96** et **100** (sur 100) |                         |
| Lighthouse SEO                   | échec                 | **58 / 100**                | voir ci-dessous         |

![Barre de debug Symfony après optimisation](captures/barre-symfony-apres.png)

![Profiler Symfony – onglet Performance après optimisation](captures/profiler-performance-apres.png)

![Chrome DevTools – onglet Réseau après optimisation](captures/reseau-apres.png)

![Lighthouse – scores après optimisation](captures/lighthouse-apres-scores.png)

![Lighthouse – métriques après optimisation](captures/lighthouse-apres-metriques.png)

**Le problème principal est réglé.** La page passe de 191 Mo et plus de 3 minutes de chargement à **398 ko**, et le plus gros élément visible s'affiche en **0,7 s**. Lighthouse, qui ne pouvait même pas analyser la page, lui donne **90/100**.

**Ce qui reste ne vient plus du code, mais de l'environnement de développement :**

- **Les 6,5 s côté serveur** : 3,4 s sont le seul démarrage de Symfony en mode `dev` (profiler, barre de debug, fichiers partagés entre Windows et Docker), alors que notre code (SQL + Twig) prend ≈ 0,3 s. En production, ce démarrage tombe à quelques dizaines de ms.
- **Le Speed Index de 15 s** : le serveur de test `php -S` ne traite qu'une requête à la fois, et les petites images attendent derrière les requêtes de la barre de debug Symfony. Nginx les servirait en parallèle.
- **Le SEO à 58** : `X-Robots-Tag: noindex` est ajouté volontairement par Symfony en mode debug, et les « liens non explorables » sont ceux de la barre de debug. Les deux disparaissent en production. Le seul problème SEO qui venait du projet (`robots.txt` absent) est corrigé, ce qui a fait passer le score de 50 à 58.

![Lighthouse – détail SEO après optimisation](captures/lighthouse-apres-seo.png)

### Que pourrait-on faire à l'avenir ?

- **Un vrai serveur de production** : Nginx + PHP-FPM, OPcache, `APP_ENV=prod`, avec la **compression Gzip/Brotli** et des en-têtes **`Cache-Control`** (Lighthouse estime ≈ 436 Kio économisables). C'est ce qui ferait disparaître les derniers points faibles mesurés.
- **Héberger en Europe** et ajouter un **CDN** (Cloudflare, Fastly) pour les fichiers statiques. Le cours indique un gain d'environ 100 ms par requête.
- **Optimiser les images dès l'upload** (LiipImagineBundle, Imagemagick, kraken.io) et servir des tailles adaptées à l'écran avec **`srcset` / `sizes`** (Lighthouse estime encore ≈ 158 Kio).
- **Mettre en cache** la page ou le résultat de la requête (Symfony Cache / Redis), puisque le carousel change rarement.
- **Revoir le modèle de données** : vrais types (dates, entiers), clés étrangères et relations Doctrine.
- **Aller plus loin en SEO et en accessibilité** : `sitemap.xml`, HTTPS, données structurées JSON-LD (`Product`), hiérarchie de titres propre, contraste des couleurs.
- **Surveiller en continu** : Lighthouse dans la CI, Google Search Console, et Plausible ou Matomo pour suivre la remontée du trafic.
