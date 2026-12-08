# Analyse et optimisation de la page `/carousel`

## Introduction

Depuis la refonte du site, le client constate une baisse importante du nombre de visiteurs et de ses ventes.

La performance peut expliquer une partie du problème. Un site lent augmente le risque de perdre des visiteurs, notamment sur mobile. Google prend également en compte les Core Web Vitals (LCP, CLS, INP) dans son référencement.

Le site tourne sur un VPS de 2 cœurs et 2 Go de RAM situé au Canada. Les ressources sont limitées et la localisation du serveur augmente la latence pour les utilisateurs européens.

L'objectif est donc d'optimiser la page sans modifier l'infrastructure actuelle.

## Hypothèses

J'ai commencé par analyser le `CarouselController`, le template Twig et le `base.html.twig`.

**Les images :** le site utilise directement les photos originales de `assets/img`. Certaines font 6000 × 4000 pixels et pèsent presque 20 Mo, alors qu'elles sont affichées avec une hauteur de 640 px pour les grandes images et 56 px pour les miniatures. Toutes sont chargées dès l'ouverture de la page, sans lazy loading.

**La base de données :** le contrôleur utilise un `findAll()` sur les galaxies, puis effectue plusieurs requêtes dans une boucle pour récupérer les modèles et les fichiers. C'est un problème de N+1.

**Les index SQL :** aucun index n'est présent sur les colonnes utilisées pour les jointures :

- `modeles_files.modeles_id`
- `modeles_files.directus_files_id`
- `galaxy.modele`

**Le cache :** la page retourne `Cache-Control: no-cache, private`. Elle est donc recalculée à chaque requête, alors que son contenu change peu.

**Le HTML :** plusieurs éléments sont manquants : `lang`, meta description, viewport, `alt`, `width` et `height`. Le titre est également resté sur « Hello CarouselController! ».

## Tests et mesures

Pour vérifier mes hypothèses, j'ai utilisé :

- Le profiler Symfony pour les requêtes SQL, leur durée et la mémoire PHP.
- `curl -w` pour mesurer le TTFB et récupérer le poids des images.
- `magick identify` pour vérifier les dimensions des images.

Les tests sont réalisés en local avec Docker, en mode développement. L'objectif est de comparer les performances avant et après, et non de reproduire celles du serveur de production.

### Résultats avant optimisation

| Indicateur              | Résultat |
| ----------------------- | -------- |
| Requêtes SQL            | 164      |
| Temps SQL               | 21,7 ms  |
| TTFB sur 6 appels | environ 58 ms |
| Mémoire PHP             | 8 Mo     |
| Nombre d'images         | 121      |
| Poids total des images  | 737 Mo   |
| Image la plus lourde    | 19 Mo  |
| Lazy loading            | 0/121    |

Avec une connexion de 10 Mbit/s, il faudrait près de 10 minutes pour télécharger l'ensemble des images.

Les 164 requêtes SQL pour seulement 21 galaxies représentent également une charge inutile pour le serveur, surtout avec plusieurs visiteurs simultanés.

## Solutions mises en place

**Optimisation des images**

J'ai créé un script `app/bin/optimize-images.sh` utilisant ImageMagick. Il génère trois versions WebP dans `assets/img/carousel/` :

- 1600 px de large.
- 800 px de large.
- 112 px de haut pour les miniatures Retina.

J'utilise `srcset` et `sizes` pour laisser le navigateur sélectionner la version adaptée. Les images originales sont conservées.

**Lazy loading**

J'ai ajouté `loading="lazy"` sur toutes les images sauf la première grande image. Celle-ci correspond potentiellement au LCP et utilise `fetchpriority="high"` pour prioriser son chargement.

**Optimisation SQL**

J'ai créé une méthode `findCarouselRows()` dans le `GalaxyRepository`. Elle récupère toutes les données nécessaires en une seule requête avec des jointures.

Le contrôleur regroupe ensuite les résultats par galaxy. J'ai également ajouté un tri sur le champ `sort`.

**Index SQL**

J'ai ajouté une migration créant les trois index sur les colonnes utilisées dans les jointures. Cela permet d'anticiper l'augmentation du volume de données.

**Cache HTTP**

J'ai ajouté l'attribut `#[Cache]` sur le contrôleur :

- Cache navigateur : 10 minutes.
- Cache partagé : 1 heure.

**HTML et SEO**

J'ai ajouté `lang="fr"`, le viewport, une meta description, un titre adapté et les attributs `alt`, `width` et `height` sur les images.

Les dimensions sont récupérées directement depuis la table `directus_files`.

## Résultats après optimisation

| Indicateur       | Avant   | Après   | Réduction |
| ---------------- | ------- | ------- | --------- |
| Requêtes SQL     | 164     | 1       | 99 %    |
| Temps SQL        | 21,7 ms | 1,4 ms  | 93 %    |
| TTFB             | environ 58 ms   | environ 39 ms   | 33 %    |
| Mémoire PHP      | 8 Mo    | 4 Mo    | 50 %      |
| Poids des images | 737 Mo  | 3,5 Mo  | 99 %    |
| Lazy loading     | 0/121   | 120/121 | —         |

L'en-tête HTTP est passé de :

`Cache-Control: no-cache, private`

À :

`Cache-Control: max-age=600, public, s-maxage=3600`

Les 3,5 Mo comprennent toutes les versions générées. Avec les images en 800 px, le poids total est d'environ 1,2 Mo. Le lazy loading réduit également la quantité de données chargées à l'ouverture.

## Améliorations possibles

- Passer l'application en `APP_ENV=prod`.
- Compiler les assets avec `asset-map:compile` pour éviter de servir les images via PHP.
- Mettre en place un cache longue durée sur les fichiers statiques.
- Activer Gzip ou Brotli et HTTP/2.
- Mettre en place un CDN pour réduire la latence entre le Canada et l'Europe.
- Automatiser l'optimisation des images à l'upload avec LiipImagineBundle.
- Sortir les images originales du dépôt Git, qui représentent presque 1 Go.
- Mettre en place de véritables relations Doctrine à la place des colonnes texte.
- Revoir le responsive de la page, actuellement sur deux colonnes fixes.
- Ajouter une pagination si le nombre de guitares augmente.

Je n'ai pas pu intervenir sur la configuration du serveur, car je n'y ai pas accès.

## Conclusion

Le principal problème identifié était la gestion des images, suivi des requêtes SQL.

Les optimisations ont permis de :

- Diviser le poids des images par 210.
- Passer de 164 requêtes SQL à une seule.
- Diviser par deux la consommation de mémoire PHP.
- Réduire le temps de réponse d'environ un tiers.

Ces améliorations ne nécessitent aucune augmentation des ressources du VPS.
