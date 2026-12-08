Dossier Rédigé par Thibaut Figueira.
M2 Dev full stack Ynov Paris.

# Analyse des performances de la page `/carousel`

*Le readme a été modifié pour inclure l'optimisation des images.*

## 1. Introduction

La performance d'une page web influence directement l'expérience utilisateur, le référencement et le taux de conversion. Une page lente fait fuir les visiteurs avant même qu'ils voient le contenu. Pour la Galaxie Boissières, la page `/carousel` est la vitrine des guitares : si elle charge lentement, les visiteurs partent et la boutique perd des ventes.

## 2. Hypothèses

La page `/carousel` affiche une photo principale et des miniatures pour chaque guitare. Un temps de latence énorme est constater, constat verifier par un test lightouse (voir ci-dessous).
Les hypothèses sur les causes du mauvais score sont les suivantes :


- **Images trop lourdes** : les photos sont servies dans leur taille d'origine, sans variantes adaptées à l'écran.
- **Chargement de toutes les images en même temps** : les images hors écran sont chargées dès l'ouverture de la page.
- **Image principale non prioritaire** : le navigateur ne sait pas que la première photo est la plus importante (LCP).
- **Dimensions absentes** : sans `width` et `height`, la mise en page se décale pendant le chargement (CLS).
- **Travail lourd côté serveur** : la conversion des images ne doit pas se faire à chaque visite.

## 3. Tests et mesures

### Outil

Mesures faites avec **Lighthouse** (onglet DevTools de Chrome), en mode navigation, sur `http://127.0.0.1:8888/carousel`.

### Résultats avant correctifs

Capture : `lighthouse-prefix.png`.

| Catégorie | Score |
|---|---|
| Performance | **42** |
| Accessibilité | 85 |
| Bonnes pratiques | 100 |
| SEO | 36 |

| Métrique | Valeur |
|---|---|
| First Contentful Paint (FCP) | 2,5 s |
| Largest Contentful Paint (LCP) | 187,5 s |
| Total Blocking Time (TBT) | 1 280 ms |
| Cumulative Layout Shift (CLS) | 0,005 |
| Speed Index (SI) | 6,0 s |

Le LCP de 187,5 s est anormalement élevé : il est donné tel quel par Lighthouse et mérite d'être vérifié (nouvelle mesure en conditions propres).

### Résultats après correctifs

Capture : `lighthouse-postfix.png`.

| Catégorie | Score |
|---|---|
| Performance | **90** |
| Accessibilité | 96 |
| Bonnes pratiques | 100 |
| SEO | 58 |

| Métrique | Valeur |
|---|---|
| First Contentful Paint (FCP) | 0,3 s |
| Largest Contentful Paint (LCP) | 0,5 s |
| Total Blocking Time (TBT) | 0 ms |
| Cumulative Layout Shift (CLS) | 0 |
| Speed Index (SI) | 5,8 s |

### Synthèse

| Catégorie | Avant | Après |
|---|---|---|
| Performance | 42 | 90 |
| Accessibilité | 85 | 96 |
| Bonnes pratiques | 100 | 100 |
| SEO | 36 | 58 |

## 4. Solutions

Les correctifs appliqués dans le projet sont les suivants :

1. **Variantes d'images préparées à l'avance** : `composer carousel:images` (script `app/bin/build-carousel-images.php`) génère des versions JPEG, WebP et EXIF de chaque photo dans `app/public/media/carousel/`. Les visites ne déclenchent plus aucune conversion.
2. **Images adaptées à l'écran** : `srcset` et `sizes` dans `app/templates/carousel/index.html.twig` permettent au navigateur de choisir la version 480 px ou 960 px selon la taille d'affichage.
3. **Miniatures légères** : les miniatures utilisent une variante WebP de 160 px affichée en 80 × 56.
4. **Image principale prioritaire** : la première photo porte `fetchpriority="high"`.
5. **Chargement différé** : les autres images portent `loading="lazy"` et `decoding="async"`.
6. **Dimensions explicites** : `width` et `height` sur les images évitent le décalage de mise en page (CLS).

7. **SEO** :
   - `app/public/robots.txt` autorise l'indexation (`User-agent: *` / `Allow: /`). Lighthouse signalait « Page is blocked from indexing » et « robots.txt is not valid » (délai dépassé) avant ce fichier.
   - Une meta description propre à la page `/carousel` est ajoutée via le bloc `meta_description` (`app/templates/base.html.twig` et `app/templates/carousel/index.html.twig`). Lighthouse signalait « Document does not have a meta description ».


Le score de performance passe de **42 à 90**, le LCP de 187,5 s à 0,5 s et le TBT de 1 280 ms à 0 ms. L'accessibilité passe de **85 à 96**, les bonnes pratiques restent à 100 et le SEO passe de **36 à 58** grâce au robots.txt et à la meta description.

