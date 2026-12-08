# Analyse des performances de la page `/carousel`

## 1. Introduction : pourquoi la performance est importante

Le site est une vitrine commerciale : si la page met trop de temps à s'afficher, le visiteur part avant d'avoir vu les guitares, et la vente est perdue.

- **Taux de rebond** : d'après Google, la probabilité de rebond augmente de 32 % quand le temps de chargement passe de 1 s à 3 s, et de 90 % à 5 s.
- **SEO** : depuis 2021, les Core Web Vitals (LCP, CLS, INP) sont un critère de classement Google. Une page lente est moins bien référencée, donc reçoit moins de visiteurs.
- **Mobile** : une grande partie du trafic vient de téléphones en 4G, avec un débit et un forfait data limités.
- **Coût serveur** : le VPS est petit (2 cœurs, 2 Go de RAM). Chaque octet et chaque requête SQL inutiles réduisent le nombre de visiteurs qu'il peut servir en même temps.
- **Écologie** : envoyer moins de données consomme moins d'énergie.

Le constat du client (« plus de visiteurs depuis la refonte ») correspond exactement à ce que provoque une page trop lente.

## 2. Hypothèses : ce qui ne va pas

En lisant le code et la base de données, j'ai repéré ces problèmes :

| # | Problème | Où | Impact supposé |
|---|---|---|---|
| H1 | **Images originales envoyées telles quelles** (photos d'appareil photo en JPEG, jusqu'à 18 Mo et 6000 px de large) alors qu'elles sont affichées en ~700 px (et 56 px de haut pour les miniatures) | `templates/carousel/index.html.twig` | Énorme : poids de page, LCP |
| H2 | **Toutes les images sont chargées dès l'ouverture** (121 images, aucun lazy loading) | template | Bande passante saturée, LCP |
| H3 | **Problème N+1 en SQL** : 1 requête pour les galaxies, puis pour chacune 1 requête pour le modèle, 1 pour ses fichiers, puis 1 par fichier | `CarouselController.php` | Temps serveur, charge BDD |
| H4 | **Pas d'index** sur `modeles_files.modeles_id`, la colonne utilisée pour filtrer | base de données | Requêtes plus lentes quand les données grossissent |
| H5 | **Aucun cache** (ni applicatif, ni HTTP) : tout est recalculé à chaque visite | contrôleur | Charge serveur inutile |
| H6 | **Pas de dimensions sur les `<img>`, pas de `meta viewport`**, CSS non minifié | templates | Décalages de mise en page (CLS), affichage mobile |
| H7 | **918 Mo d'images dans `assets/`**, le dossier géré par l'asset mapper | `assets/img` | Un `asset-map:compile` copie ces 918 Mo dans `public/` |
| H8 | **Serveur au Canada** alors que la clientèle est probablement française | infrastructure | ~100 ms de latence en plus à chaque aller-retour |

## 3. Tests et mesures

### Outils utilisés

- **Lighthouse** (CLI, `npx lighthouse`) : score de performance et Web Vitals (FCP, LCP, TBT, CLS, Speed Index), en simulant un mobile en 4G lente.
- **Symfony Web Profiler** : nombre de requêtes SQL et temps passé en base.
- **curl** (`-w "%{time_starttransfer}"`) : TTFB, c'est-à-dire le temps de réponse du serveur.
- **DevTools Chrome → onglet Network** : poids et nombre de ressources.
- **`du` / `ls -S`** : poids des images sur le disque.

### Mesures avant optimisation

| Mesure | Valeur | Hypothèse confirmée |
|---|---|---|
| Score Lighthouse (mobile) | **73 / 100** | |
| LCP (Largest Contentful Paint) | **207,7 s** (objectif : < 2,5 s) | H1, H2 |
| Poids total de la page | **737 Mo** | H1, H2 |
| Nombre de requêtes HTTP | 125, dont 121 images | H2 |
| Image la plus lourde | 18,4 Mo | H1 |
| Requêtes SQL par affichage | **164** (4 requêtes différentes, répétées) | H3 |
| CLS | 0,022 (audit « images sans dimensions » en échec) | H6 |
| Économie possible selon Lighthouse (« Properly size images ») | 714 046 Kio | H1 |

Le LCP de 207 s veut dire qu'en 4G, la grande image en haut de page met plus de 3 minutes à s'afficher. Aucun visiteur n'attend aussi longtemps. **C'est la cause principale de la perte de visiteurs.**

Le serveur répond vite (TTFB ~45 ms en local) parce que la base est petite et en local. Mais 164 requêtes par visite, c'est 164 allers-retours vers PostgreSQL : avec plusieurs visiteurs en même temps sur un VPS 2 cœurs, ça devient vite un goulot d'étranglement.

## 4. Solutions mises en place

### 4.1 Images redimensionnées et converties en WebP (H1, H7)

J'ai créé une commande Symfony, `app:images:optimize` (`src/Command/OptimizeImagesCommand.php`), qui utilise GD pour générer 4 versions de chaque photo :

- `{uuid}-320.webp`, `{uuid}-640.webp` et `{uuid}-1280.webp` pour l'image principale (320 px pour les mobiles, 1280 px pour les écrans retina) ;
- `{uuid}-thumb.webp`, 112 px de haut (2 × 56 px affichés), pour les miniatures.

La commande applique aussi l'orientation EXIF, pour que les photos de téléphone ne s'affichent pas couchées.

Les originaux sont déplacés dans `media/originals/`, hors de l'asset mapper : seules les versions optimisées sont publiées.

Pour faire tourner la commande, j'ai modifié le `Dockerfile` : GD est maintenant compilé avec le support WebP et JPEG, et j'ai ajouté l'extension `exif`.

**Résultat : 918 Mo → 21 Mo sur le disque.**

### 4.2 Chargement intelligent des images (H2, H6)

- `srcset` + `sizes` : le navigateur choisit lui-même la taille adaptée à l'écran.
- `loading="lazy"` sur toutes les images sauf la première : elles ne sont téléchargées qu'à l'approche du scroll.
- `fetchpriority="high"` sur la première image, qui est l'élément LCP : elle est téléchargée en priorité.
- `decoding="async"`, attributs `width`/`height` avec les vraies dimensions des miniatures (pas de décalage de mise en page), et un `alt` en texte brut (accessibilité et SEO).
- Ajout de `<meta name="viewport">`, de `lang="fr"` et d'un vrai `<title>`.
- CSS Tailwind recompilé avec `--minify` : 12,7 Ko → 6,9 Ko.

### 4.3 Une seule requête SQL au lieu de 164 (H3, H4)

Dans `GalaxyRepository::findCarouselRows()`, une seule requête avec jointures récupère les galaxies et leurs fichiers :

```sql
SELECT g.id, g.title, g.description, f.filename_disk AS filename
FROM galaxy g
JOIN modeles_files mf ON mf.modeles_id = g.modele
JOIN directus_files f ON f.id = mf.directus_files_id
ORDER BY g.sort, mf.ctid
```

- Les galaxies sont triées par `sort`, la colonne prévue pour l'ordre d'affichage. Avant, il n'y avait pas d'`ORDER BY`, donc l'ordre n'était pas garanti.
- Les photos gardent leur ordre d'origine, donc la même photo principale qu'avant. J'ai vérifié que chaque galaxie affiche exactement les mêmes images, dans le même ordre.
- Une migration (`Version20261208100000`) ajoute un index sur `modeles_files.modeles_id`.

### 4.4 Cache applicatif et HTTP (H5)

- **Cache Symfony** (`CacheInterface`) : le résultat est gardé 1 h. La plupart des visites ne font donc **aucune requête SQL**.
- **En-têtes HTTP** : `Cache-Control: public, max-age=300, s-maxage=3600`. Le navigateur, et plus tard un CDN ou un reverse proxy, peuvent réutiliser la page.

> Après une modification dans le back-office, je peux vider le cache avec `bin/console cache:pool:clear cache.app`.

### Comment déployer

```bash
docker compose up -d --build                         # GD avec WebP + exif
docker compose exec optimization-php bin/console app:images:optimize
docker compose exec optimization-php bin/console doctrine:migrations:migrate
docker compose exec optimization-php bin/console tailwind:build --minify
# en production : APP_ENV=prod, APP_DEBUG=0, puis
docker compose exec optimization-php bin/console asset-map:compile
# tests (voir l'en-tête du fichier de test pour préparer la base de test)
docker compose exec optimization-php php bin/phpunit
```

## 5. Conclusion

### Nouvelles mesures

| Mesure | Avant (mobile) | Après (prod, mobile) | Après (prod, desktop) |
|---|---|---|---|
| Score Lighthouse | 73 | **100** | **100** |
| LCP | 207,7 s | **1,3 s** | **0,4 s** |
| FCP | 1,7 s | 1,1 s | 0,3 s |
| Speed Index | 2,7 s | 1,1 s | 0,3 s |
| TBT | 100 ms | 0 ms | 0 ms |
| CLS | 0,022 | 0,02 | 0,008 |
| Poids au chargement | 737 Mo | **192 Ko** | 300 Ko |
| Poids si on scrolle toute la page | 737 Mo | 458 Ko | 853 Ko |
| Requêtes HTTP au chargement | 125 | 44 | 44 |
| Requêtes SQL | 164 | **1** (cache vide) / **0** (cache plein) | 1 / 0 |
| TTFB (local) | ~45 ms | ~10 ms | ~10 ms |

À environnement égal (mode dev, avec la barre du profiler), le score passe déjà de 73 à 95 et le LCP de 207 s à 1,9 s. Le passage en `APP_ENV=prod` apporte le reste.

La page est environ **3 800 fois plus légère** au chargement sur mobile, et toutes les Core Web Vitals sont dans la zone « bon » (LCP < 2,5 s, CLS < 0,1, TBT ≈ 0).

Les rapports Lighthouse complets sont dans `docs/lighthouse/` : `avant-mobile.html`, `apres-prod-mobile.html` et `apres-prod-desktop.html`.

### Vérification du rendu et tests

- J'ai comparé le HTML avant et après : chaque galaxie affiche exactement les mêmes photos, dans le même ordre.
- J'ai ajouté un test fonctionnel PHPUnit (`tests/Controller/CarouselControllerTest.php`, 2 tests, 613 assertions). Il vérifie qu'il y a 1 seule requête SQL avec le cache vide et 0 avec le cache plein, que seules des images `.webp` optimisées sont servies, que la 1re image est en `fetchpriority="high"` et les autres en `loading="lazy"`, et que chaque image a un `alt`, une largeur et une hauteur. Si quelqu'un réintroduit un N+1 ou une image originale, le test échoue.

### Pistes pour aller plus loin

Ce qui reste demande un accès au serveur, que je n'ai pas :

1. **Compression gzip/brotli** sur Nginx ou Apache : Lighthouse estime 47 Ko d'économie sur le HTML et le CSS.
2. **Cache long sur les fichiers statiques** (`Cache-Control: max-age=31536000, immutable`). C'est sans risque, puisque l'asset mapper ajoute un hash dans le nom des fichiers.
3. **CDN** (Cloudflare, Bunny…) pour servir les images et le HTML depuis l'Europe, au lieu de faire l'aller-retour vers le Canada à chaque requête (H8). Sinon, déplacer le VPS en Europe.
4. **Vrai serveur web** (Nginx + PHP-FPM avec OPcache) au lieu de `php -S`, qui ne traite qu'une requête à la fois.
5. **AVIF** en plus du WebP (balise `<picture>`), pour gagner encore ~30 % sur les images.
6. **Générer les images à l'upload** (ou avec LiipImagineBundle), pour que les nouvelles photos soient optimisées automatiquement.
7. **Invalider le cache automatiquement** quand le back-office modifie une galaxie (webhook Directus → `cache:pool:clear`).
8. **Tests de charge** (k6, `ab`) pour connaître le nombre de visiteurs simultanés que le VPS 2 cœurs encaisse.
9. **Surveillance continue** : Lighthouse CI dans la CI, et suivi des Web Vitals réels des visiteurs (RUM, rapport CrUX de Google Search Console).
