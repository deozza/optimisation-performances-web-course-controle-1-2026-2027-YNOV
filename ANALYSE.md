# Analyse des performances de la page `/carousel`

**Auteur :** NAJJAH Sana – Mastère 2 Expert Développement Web (DEVFLSTK) – Ynov Paris
**Application :** Galaxie Boissières (Symfony 7.2, Tailwind CSS, PostgreSQL)

---

## 1. Introduction : pourquoi la performance est importante

Après la refonte du site, la page `/carousel` ne reçoit presque plus de visiteurs, et le chiffre d'affaires de la boutique baisse. La performance d'une page a un effet direct sur ces deux points.

- **Expérience utilisateur et taux de rebond :** d'après Google, la probabilité qu'un visiteur quitte la page augmente de 32 % quand le temps de chargement passe de 1 à 3 secondes. Elle augmente de 90 % à 5 secondes. Un site qui charge pendant plusieurs dizaines de secondes perd donc presque tous ses visiteurs.
- **Référencement (SEO) :** depuis 2021, Google utilise les **Core Web Vitals** comme critère de classement. Ce sont trois indicateurs : LCP (affichage du contenu principal), INP (réactivité) et CLS (stabilité visuelle). Une page lente est moins bien classée, donc moins visible et moins visitée.
- **Mobile et données :** une grande partie des visiteurs navigue sur smartphone, en 4G, avec un forfait limité. Une page trop lourde est inutilisable dans ces conditions et vide leur forfait.
- **Coût et écologie :** le site est hébergé sur un seul VPS (2 cœurs, 2 Go de RAM). Chaque octet envoyé utilise sa bande passante et du CPU. Une page légère supporte plus de visiteurs en même temps et consomme moins d'énergie.

Pour une boutique, chaque seconde gagnée se traduit directement en visiteurs gardés, et donc en ventes.

---

## 2. Hypothèses : qu'est-ce qui ne va pas ?

J'ai d'abord lu le code (`CarouselController.php`, les repositories, le template Twig et la configuration), puis j'ai fait les premières mesures. Cela m'a permis de formuler les hypothèses suivantes.

### H1 – Les images sont beaucoup trop lourdes (hypothèse principale)
- Le dossier `assets/img` contient **230 photos pour 918 Mo**. Ce sont des photos d'appareil photo en JPEG, jusqu'à **6000 × 4000 px** et **19 Mo** pièce.
- La page `/carousel` affiche **121 images**, qui pèsent **737 Mo** au total.
- Les originaux sont envoyés tels quels. Les vignettes de la galerie font **56 px de haut** à l'écran (`max-h-14`), mais elles chargent quand même la photo de 6000 px.
- Aucun format moderne n'est utilisé (WebP / AVIF) et aucune version adaptée à la taille de l'écran n'existe (`srcset`).

### H2 – Toutes les images sont chargées tout de suite
- Il n'y a ni `loading="lazy"` ni `decoding="async"`. Les 121 images sont téléchargées dès l'ouverture de la page, même celles tout en bas que le visiteur ne verra peut-être jamais.
- L'image principale (élément LCP) n'est pas prioritaire : elle est en concurrence avec les 120 autres.

### H3 – Le problème des requêtes N+1 côté base de données
Le contrôleur fait des requêtes SQL dans des boucles imbriquées :

```php
$galaxies = $galaxyRepository->findAll();               // 1 requête
foreach ($galaxies as $galaxy) {
    $modele = $modelesRepository->find(...);            // 1 requête par galaxie
    $modelesFiles = $modelesFilesRepository->findBy(...); // 1 requête par galaxie
    foreach ($modelesFiles as $modelesFile) {
        $file = $directusFilesRepository->find(...);    // 1 requête par image
    }
}
```

Le nombre de requêtes augmente avec le nombre de guitares et d'images. En plus, la colonne de jointure `modeles_files.modeles_id` n'a **aucun index**.

### H4 – Le HTML et le SEO sont mal configurés
- Il manque la balise `<meta name="viewport">`, donc la page n'est pas responsive sur mobile.
- Il manque l'attribut `lang` sur la balise `<html>` et la meta description.
- Le titre est encore « Hello CarouselController! ».
- Les images n'ont pas d'attribut `alt`, ce qui pose un problème d'accessibilité et de SEO.
- La taille des vignettes n'est pas fixée (`max-h-14`), ce qui crée un risque de décalage de mise en page (CLS).

### H5 – L'infrastructure n'est pas adaptée
- L'application tourne en **mode `dev`** (`APP_ENV=dev`) : profiler, debug et cache non optimisé.
- Elle est servie par le **serveur PHP intégré** (`php -S`), qui n'est pas fait pour la production : un seul processus, pas de compression, pas de cache HTTP.
- Aucun en-tête de cache HTTP n'est envoyé.
- Le serveur est au **Canada**, alors que la clientèle est probablement française. Chaque aller-retour réseau ajoute environ 80 à 120 ms de latence.

---

## 3. Tests et mesures

### 3.1 Outils utilisés

| Outil | Ce qu'il mesure |
|---|---|
| **Lighthouse** (Chrome DevTools) | Score de performance, LCP, FCP, CLS, TBT, Speed Index, poids total |
| **Onglet Network** de Chrome DevTools | Nombre de requêtes, poids transféré, temps de chargement complet (avec simulation « Fast 4G ») |
| **Symfony Profiler / Web Debug Toolbar** | Nombre de requêtes SQL, temps SQL, temps de rendu PHP |
| **curl** (`-w "%{time_starttransfer}"`) | Temps de réponse du serveur (TTFB) |
| **PostgreSQL** (`pg_indexes`, `EXPLAIN`) | Présence des index |
| **Commandes système** (`du`, `ls -lS`) | Poids réel des fichiers images |

> ⚠️ Le serveur PHP intégré (`php -S ... -t public/`) ne transmet pas à Symfony les URL qui ressemblent à des fichiers. Dans la version d'origine, le CSS et les images servis par AssetMapper (`/assets/...`) renvoient donc une **erreur 404**. Pour mesurer correctement, il faut compiler les assets dans `public/assets/` :
> `bin/console importmap:install` puis `bin/console asset-map:compile`.

### 3.2 Mesures avant optimisation

| Indicateur | Valeur mesurée |
|---|---|
| Nombre d'images sur la page | **121** |
| Poids des images de la page | **737 Mo** |
| Plus grosse image | **19,3 Mo** (6000 × 4000 px) |
| Poids de la première image affichée (LCP) | 1,87 Mo |
| Requêtes SQL pour afficher la page | **164** (4 requêtes différentes répétées) |
| Temps SQL total | 22,9 ms |
| Temps de réponse serveur (TTFB, cache chaud) | ≈ 37 ms |
| Requêtes SQL / temps SQL (Web Debug Toolbar, mode dev) | **164 requêtes en 271,76 ms** |
| Temps de génération serveur (Web Debug Toolbar, mode dev) | **6 563 ms** |
| Score Lighthouse Performance | **69 / 100**, score surestimé : Lighthouse affiche « The page loaded too slowly to finish within the time limit », il a donc arrêté la mesure avant la fin du chargement |
| FCP (Lighthouse) | **0,5 s** |
| LCP (Lighthouse) | **4,1 s** |
| TBT (Lighthouse) | **30 ms** |
| CLS (Lighthouse) | **0** |
| Speed Index (Lighthouse) | **14,1 s** |
| Poids total transféré | impossible à mesurer jusqu'au bout (chargement non terminé). Lighthouse estime **≈ 182 Mo** (186 325 KiB) d'économies possibles sur les images (« Improve image delivery ») et **≈ 243 Mo** (248 423 KiB) de ressources sans cache efficace (« Use efficient cache lifetimes ») |

*Conditions de mesure Lighthouse : navigation privée, mode Responsive 320 × 472 px, sans bridage réseau (« No throttling »).*

**Interprétation :**
- **737 Mo** pour une seule page, c'est environ **2 minutes de téléchargement** sur une connexion à 50 Mbit/s, et bien plus en 4G. La plupart des visiteurs partent avant la fin. Cela confirme **H1 et H2** : c'est la cause principale de la perte de visiteurs.
- Les **164 requêtes SQL** confirment le problème N+1 (**H3**). Le temps reste faible aujourd'hui parce qu'il n'y a que 21 guitares, mais il augmentera avec chaque nouveau modèle. Le serveur n'a que 2 cœurs, donc avec plusieurs visiteurs simultanés ce coût s'additionne.
- Le TTFB mesuré au curl avec le cache chaud (≈ 37 ms) est correct. Les ≈ 6,5 s de génération affichés par la Web Debug Toolbar s'expliquent surtout par l'environnement local (mode dev de Symfony et dossier partagé Windows ↔ Docker), comme le montre la section 5.1. Le problème principal vient donc du **front-end** : le poids des ressources.

---

## 4. Solutions mises en place (Pull Request)

### S1 – Optimisation des images (règle H1)
Fichier : `src/Command/OptimizeImagesCommand.php`

J'ai créé une commande Symfony, `php -d memory_limit=-1 bin/console app:images:optimize`, qui génère pour chaque photo trois versions en **WebP** (qualité 75) :

| Version | Largeur | Utilisation |
|---|---|---|
| `{nom}-thumb.webp` | 240 px | vignettes de la galerie |
| `{nom}-800.webp` | 800 px | image principale, écrans standards |
| `{nom}-1600.webp` | 1600 px | image principale, écrans haute densité (Retina) |

- La commande applique aussi la **rotation EXIF**. 23 photos de téléphone étaient enregistrées « couchées », et sans cette correction elles s'afficheraient de travers.
- Les originaux restent dans `assets/img`, comme sauvegarde. Les versions optimisées sont dans `public/img/optimized`, où elles sont servies directement par le serveur web, sans passer par PHP.
- AssetMapper ignore désormais les originaux (`excluded_patterns` dans `config/packages/asset_mapper.yaml`). Ils ne sont donc plus copiés lors d'un `asset-map:compile` en production.
- Le `Dockerfile` installe maintenant GD avec le support **JPEG et WebP**, ainsi que l'extension **EXIF**, pour que la commande fonctionne dans le conteneur.

Résultat : **918 Mo d'originaux → 26 Mo pour les 3 tailles de toutes les images**.

### S2 – Chargement différé et priorité (règle H2)
Fichier : `templates/carousel/index.html.twig`
- `loading="lazy"` sur toutes les images sauf la première : les images hors écran ne se chargent qu'au défilement.
- `fetchpriority="high"` sur la première image, qui est l'élément LCP.
- `decoding="async"` pour ne pas bloquer l'affichage pendant le décodage des images.
- `srcset` + `sizes` : le navigateur choisit la version 800 px ou 1600 px selon l'écran.

### S3 – Suppression du N+1 et ajout d'un index (règle H3)
Fichiers : `src/Repository/GalaxyRepository.php`, `src/Controller/CarouselController.php`, `src/Entity/ModelesFiles.php`, `migrations/Version20261208000000.php`
- Une nouvelle méthode, `findCarouselItems()`, récupère tout en **une seule requête SQL** avec des `JOIN` sur `modeles_files` et `directus_files`. Les résultats sont ensuite regroupés en PHP.
- Les galaxies sont triées par leur champ `sort`, qui sert à fixer l'ordre d'affichage voulu par le propriétaire. Seules les galaxies publiées sont affichées.
- Ajout d'un **index** sur `modeles_files.modeles_id`, la colonne de jointure.
- J'ai vérifié qu'après la modification, chaque guitare affiche exactement les mêmes images, dans le même ordre, qu'avant.

### S4 – HTML, SEO et accessibilité (règle H4)
Fichiers : `templates/base.html.twig`, `templates/carousel/index.html.twig`
- Ajout de `<meta name="viewport">`, de `lang="fr"` et d'une meta description.
- Ajout d'un titre de page explicite.
- Ajout d'un attribut `alt` sur chaque image (le nom de la guitare).
- Hauteur fixe sur les vignettes (`h-14`) et attributs `width`/`height`, pour éviter les décalages de mise en page (CLS). Le CSS Tailwind a été régénéré avec `bin/console tailwind:build` pour inclure cette nouvelle classe.

### S5 – Cache HTTP (règle H5, en partie)
Fichier : `src/Controller/CarouselController.php`
- La page est envoyée avec `Cache-Control: public, max-age=600, s-maxage=600`. Le navigateur, ou un futur CDN ou reverse proxy, peut la garder en cache 10 minutes sans interroger le serveur.

---

## 5. Conclusion

### 5.1 Nouvelles mesures après optimisation

| Indicateur | Avant | Après | Gain |
|---|---|---|---|
| Poids des images de la page | 737 Mo | **1,75 Mo** (3,2 Mo sur écran Retina) | **−99,8 %** |
| Poids de l'image LCP | 1,87 Mo | **32 Ko** | −98 % |
| Images chargées à l'ouverture | 121 (737 Mo) | celles visibles à l'écran seulement : **586 Ko** au total (mesuré dans Chromium, 1440 × 1000) | −99,9 % |
| Requêtes SQL | 164 | **1** | −99 % |
| Temps SQL | 22,9 ms | **2,1 ms** | −91 % |
| TTFB (cache chaud) | ≈ 37 ms | ≈ 28 ms | −25 % |
| Cache HTTP | aucun | 10 min | — |
| Chargement complet de la page (Lighthouse) | ❌ abandonné (« page loaded too slowly ») | ✅ **page entièrement chargée** | — |
| Score Lighthouse Performance | 69* | **80** | +11 points |
| FCP | 0,5 s | **1,6 s** | non comparable (voir ci-dessous) |
| LCP | 4,1 s | **3,0 s** | −27 % |
| TBT | 30 ms | **220 ms** | non comparable (voir ci-dessous) |
| CLS | 0 | **0,05** | reste « bon » (< 0,1) |
| Speed Index | 14,1 s* | **40,5 s** | non comparable (voir ci-dessous) |
| Requêtes SQL (Symfony Profiler) | 164 en 271,76 ms | **1 en ≈ 20 à 30 ms** | −99 % de requêtes |
| Temps de génération serveur (Symfony Profiler, mode dev) | 6 563 ms | **≈ 4,8 à 6,9 s** | non significatif en local (voir ci-dessous) |

\* Mesure AVANT incomplète : Lighthouse n'a pas pu finir de charger la page dans le temps imparti. Les images encore en téléchargement n'ont pas été comptées, donc le score de 69 est surestimé.

*Conditions identiques avant et après : Chrome en navigation privée, mode Responsive 320 × 472 px, sans bridage réseau.*

**Lecture honnête des résultats :**

1. **Le Speed Index AVANT (14,1 s) n'est pas comparable** à celui d'APRÈS. Lighthouse a abandonné la mesure AVANT avant la fin du chargement : il n'a mesuré qu'une partie de la page. APRÈS, la page se charge entièrement et Lighthouse mesure tout le chargement.
2. **FCP, TBT et Speed Index sont faussés par l'environnement local**, et non par l'application elle-même :
   - le **mode dev de Symfony** (debug, profiler, Web Debug Toolbar) est beaucoup plus lent que la production ;
   - le **dossier partagé Windows ↔ Docker** rend chaque lecture de fichier très lente : la génération de la page prend environ 5 à 7 s **avant comme après**, alors que la page ne fait plus qu'une seule requête SQL ;
   - **`php -S` ne traite qu'une requête à la fois** : les images, le CSS et la Web Debug Toolbar (chargée en dernier) attendent chacun leur tour.

   En production (`APP_ENV=prod`, OPcache, Nginx + PHP-FPM, fichiers non partagés), ces temps seraient bien plus bas.
3. **Les gains fiables** sont ceux qui ne dépendent pas de l'environnement :
   - le **poids des images** : 737 Mo → 1,75 Mo, soit −99,8 % ;
   - le **LCP** : 4,1 s → 3,0 s, avec une image LCP de 1,87 Mo → 32 Ko ;
   - la page qui **se charge désormais entièrement** ;
   - les **requêtes SQL** : 164 → 1.

Les mesures confirment les hypothèses. Le poids des images était le problème principal : en le divisant par plus de 400, la page devient utilisable, y compris sur mobile. Côté serveur, la page ne fait plus qu'une seule requête SQL, quel que soit le nombre de guitares.

### 5.2 Pistes pour aller plus loin
1. **Passer en production :** `APP_ENV=prod`, `composer install --no-dev --optimize-autoloader`, `asset-map:compile`, et activer **OPcache**.
2. **Remplacer `php -S`** par **Nginx + PHP-FPM**, avec la compression **Brotli/Gzip**, HTTP/2 ou HTTP/3, et des en-têtes `Cache-Control: max-age=31536000, immutable` pour les images.
3. **Utiliser un CDN** (Cloudflare, Bunny…) avec un point de présence en Europe, pour supprimer la latence due au serveur au Canada. Une autre option est de déplacer le VPS en Europe.
4. **Ajouter le format AVIF** (environ 20 à 30 % plus léger que WebP) avec un `<picture>` et un repli en WebP.
5. **Automatiser l'optimisation à l'upload :** générer les versions WebP dès qu'une image est ajoutée dans le back-office (par exemple avec LiipImagineBundle ou une tâche Messenger), au lieu de lancer la commande à la main.
6. **Paginer ou transformer la page en vrai carrousel** : n'afficher que quelques guitares à la fois au lieu des 21 sur une seule page.
7. **Mettre en cache le résultat SQL** (cache de résultats Doctrine ou cache Symfony), ou mettre toute la page derrière un reverse proxy (Varnish / Symfony HttpCache).
8. **Rendre la mise en page responsive :** sur mobile (320 px), les colonnes texte/image restent côte à côte et le titre prend tout l'écran. Il faudrait empiler les blocs sur petit écran (`flex-col md:flex-row`) et adapter la taille des titres (`text-3xl md:text-5xl`).
9. **Surveiller la performance en continu :** Lighthouse CI dans la CI GitHub, et un budget de performance (par exemple : page < 2 Mo, LCP < 2,5 s).
