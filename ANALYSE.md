# Analyse de performance – page `/carousel`

**DAVERIO CAMILLE** – M2 Expert Développeur Fullstack - TP 08/12/2026

## Sommaire

- [1. Introduction](#1-introduction)
- [2. Hypothèses](#2-hypothèses)
- [3. Tests et mesures](#3-tests-et-mesures)
- [4. Solutions](#4-solutions)
- [5. Conclusion](#5-conclusion)

---

## 1. Introduction

La performance d'un site web a un impact direct sur son référencement, sur l'expérience de ses utilisateurs et, au final, sur son chiffre d'affaires.

### Référencement (SEO)

Un meilleur positionnement dans les moteurs de recherche entraîne une réaction en chaîne :

**meilleur positionnement** → plus de **visibilité** (on touche plus de monde) et plus de **crédibilité** → plus de **clics** → plus de **conversions** (achats, inscriptions, prises de contact…).

Or la performance fait partie des critères de classement : Google prend en compte la vitesse et la stabilité des pages à travers les **Core Web Vitals** :

- **LCP** (*Largest Contentful Paint*) : la vitesse de chargement ;
- **INP** (*Interaction to Next Paint*) : la réactivité aux interactions de l'utilisateur ;
- **CLS** (*Cumulative Layout Shift*) : la stabilité visuelle de la page.

Tout travail d'optimisation des performances améliore donc aussi le référencement du site.

### Expérience utilisateur et taux de rebond

Un visiteur « rebondit » lorsqu'il quitte le site sans interagir avec lui. La lenteur est l'une des principales causes de rebond : les utilisateurs ne veulent pas attendre trop longtemps qu'une page s'affiche.

Le **LCP** (*Largest Contentful Paint*), qui mesure le temps d'affichage du plus grand élément visible de la page, illustre bien ce phénomène : plus il augmente, plus le taux de rebond augmente. Il est considéré comme **bon en dessous de 2,5 secondes**.

Une mauvaise expérience a aussi un effet sur le long terme : un utilisateur déçu ne revient plus sur le site, ce qui représente une perte de clients.

## 2. Hypothèses

### Hypothèse 1 : des images trop lourdes, toutes chargées en même temps

Lors du chargement de la page, les grandes images du carousel mettent longtemps à apparaître. Deux causes sont probables :

- **les images sont trop lourdes** pour l'usage qui en est fait sur la page ;
- **toutes les images sont chargées dès l'arrivée sur la page**, y compris celles du carousel qui ne sont pas encore visibles. 
Elles se disputent alors la bande passante avec les éléments réellement affichés.

### Hypothèse 2 : trop de requêtes SQL, probablement exécutées dans une boucle

La barre de débogage de Symfony indique **164 requêtes SQL** pour afficher une seule page, ce qui est beaucoup trop. 
Ce nombre laisse penser que les requêtes sont exécutées dans une boucle, par exemple une requête par élément affiché, au lieu de récupérer toutes les données en une seule fois.

### Hypothèse 3 : une page mal optimisée pour le référencement (SEO)

Le site n'a presque plus de visiteurs depuis sa refonte. En plus de la lenteur, la page pourrait être mal référencée par les moteurs de recherche parce que les éléments que ceux-ci lisent sont absents 
ou mal renseignés : titre de la page, description, textes alternatifs des images, structure des titres.

### Hypothèse 4 : un index manquant en base de données

Les requêtes de la page filtrent la table `modeles_files` sur la colonne `modeles_id`. Si cette colonne n'est pas indexée, la base de données doit parcourir toute la table à chaque requête, et elle le fait 21 fois par affichage de la page.

## 3. Tests et mesures

### Outils utilisés

- **Lighthouse (DevTools de Chrome)** : audit automatique de la page, qui donne une note sur 100 pour la performance, l'accessibilité, les bonnes pratiques et le SEO, ainsi que les Core Web Vitals. L'audit a été lancé en mode **Mobile** : Lighthouse simule alors un téléphone et une connexion 4G lente, plus proches des conditions réelles d'un visiteur qu'une mesure en local.
- **Onglet Réseau des DevTools de Firefox** (côté navigateur) : il liste toutes les requêtes effectuées par la page et permet de voir le **poids** et le **temps de chargement** de chacune, ainsi que le temps de chargement total de la page. Il a permis de mesurer le poids des images. Les mesures ont été faites avec l'option « Désactiver le cache » cochée, pour reproduire la première visite d'un utilisateur.
- **Barre de débogage et Profiler Symfony** (côté serveur) : affichée en bas de la page en mode développement, elle donne le temps de génération de la page par le serveur, la mémoire utilisée et le **nombre de requêtes SQL**. Le Profiler permet de consulter le détail de chaque requête. Il a permis de détecter les 164 requêtes SQL et leur répétition.
- **`EXPLAIN ANALYZE` (PostgreSQL)** : placé devant une requête SQL, il affiche la façon dont la base de données l'exécute (parcours complet de la table ou utilisation d'un index) et son temps réel d'exécution. Il a permis de vérifier l'absence d'index.
- **Lecture du code HTML de la page** : pour vérifier les éléments lus par les moteurs de recherche (titre, description, attributs `alt`).

### Mesures initiales (avant corrections)

#### Audit Lighthouse (mobile, connexion 4G simulée)

| Catégorie | Note |
| --------- | ---- |
| Performance | **42** / 100 |
| Accessibilité | 85 / 100 |
| Bonnes pratiques | 100 / 100 |
| SEO | **36** / 100 |

| Métrique | Valeur | Seuil « bon » |
| -------- | ------ | ------------- |
| **LCP** (*Largest Contentful Paint*) | **187,5 s** | ≤ 2,5 s |
| FCP (*First Contentful Paint*) | 2,5 s | ≤ 1,8 s |
| TBT (*Total Blocking Time*) | 1 280 ms | ≤ 200 ms |
| CLS (*Cumulative Layout Shift*) | 0,005 | ≤ 0,1 |
| Speed Index | 6,0 s | ≤ 3,4 s |

![Lighthouse : notes](assets/rendu/avant-lighthouse-notes.png)

![Lighthouse : métriques](assets/rendu/avant-lighthouse-metriques.png)

Le LCP de 187,5 s est une **estimation** de Lighthouse : il simule le téléchargement de la première image (1,87 Mo) sur une connexion mobile lente, alors qu'elle partage la bande passante avec les 120 autres images (737 Mo au total). Le chiffre exact compte moins que l'ordre de grandeur : sur mobile, la première image n'apparaîtrait qu'après plusieurs minutes. Seul le CLS est bon (0,005) : la page ne « saute » pas pendant le chargement.

Lighthouse liste aussi les principales pistes d'amélioration. Les deux premières concernent les images : **« Improve image delivery »** (environ 230 Mo d'économie possible) et **« Use efficient cache lifetimes »** (environ 70 Mo).

![Lighthouse : diagnostics](assets/rendu/avant-lighthouse-diagnostics.png)

#### Mesures en local (Firefox et Symfony)

Mesures réalisées en local sur `http://127.0.0.1:8888/carousel`, cache du navigateur désactivé, sans limitation de la connexion.

| Métrique | Valeur | Outil |
| -------- | ------ | ----- |
| LCP (*Largest Contentful Paint*), en local | 1 383 ms | `PerformanceObserver` dans la console Firefox |
| Chargement complet de la page (`load`) | 16,84 s | DevTools Firefox – Réseau |
| HTML chargé et analysé (`DOMContentLoaded`) | 983 ms | DevTools Firefox – Réseau |
| Nombre de requêtes HTTP | 122 | DevTools Firefox – Réseau |
| Poids total transféré | 736,83 Mo | DevTools Firefox – Réseau |
| Poids d'une image du carousel | de 0,04 à 19,29 Mo (6,09 Mo en moyenne) | DevTools Firefox – Réseau et table `directus_files` |
| Temps de chargement de l'image la plus lente | 15,58 s | DevTools Firefox – Réseau |
| Temps de génération de la page par le serveur | 604 ms | Barre de débogage Symfony |
| Nombre de requêtes SQL | 164 (en 166,87 ms) | Barre de débogage Symfony |
| Mémoire PHP utilisée | 6,0 Mo | Barre de débogage Symfony |

![Onglet Réseau de /carousel, cache désactivé](assets/rendu/avant-reseau-images-sans-cache.png)

Le LCP a été mesuré avec l'API `PerformanceObserver` du navigateur. L'élément mesuré est la **première image principale** du carousel. En local, il est sous le seuil de 2,5 s, car le serveur est sur la même machine et l'image (1,87 Mo) arrive presque instantanément ; ce chiffre ne reflète pas l'expérience d'un vrai visiteur, contrairement à l'audit Lighthouse ci-dessus.

![Mesure du LCP dans la console Firefox](assets/rendu/avant-lcp.png)

### Ce que les mesures confirment

#### Hypothèse 1 : confirmée

L'onglet Réseau montre que **les images du carousel pèsent jusqu'à 19,29 Mo** (6,09 Mo en moyenne, et 43 images sur 121 dépassent 10 Mo), pour un total de **736,83 Mo** transférés. La page met **16,84 s** à se charger complètement, alors que le HTML est prêt en moins d'une seconde (983 ms) : c'est bien le téléchargement des images qui ralentit la page.

Ce poids s'explique par les **dimensions des images**, beaucoup plus grandes que leur taille d'affichage :

| | Dimensions |
| - | ---------- |
| Images téléchargées (moyenne des 121 images) | 3908 × 3305 px |
| Image la plus lourde (19,29 Mo) | 6000 × 4000 px |
| Image principale affichée | 640 px de haut |
| Miniature affichée | 56 px de haut maximum |

Les miniatures, affichées sur 56 pixels de haut, utilisent donc la même image d'origine de plusieurs milliers de pixels que l'image principale.

Enfin, les **121 images sont toutes téléchargées dès l'ouverture de la page**, y compris celles situées tout en bas, que l'utilisateur ne voit pas encore.

Lighthouse confirme que les images sont le principal problème : sa première recommandation, « Improve image delivery », estime à **environ 230 Mo** les données qui pourraient être économisées. Le LCP, mesuré sur la première image, atteint **187,5 s** en simulation mobile.

![Lighthouse : décomposition du LCP, mesuré sur la première image](assets/rendu/avant-lighthouse-lcp.png)

Le diagnostic **« Avoid enormous network payloads »** mesure un poids total de **719 709 Kio** (environ 737 Mo), ce qui recoupe la mesure de Firefox (736,83 Mo). Les fichiers les plus lourds sont tous des images JPG du carousel, de 13 à 18 Mo chacune :

![Lighthouse : poids des fichiers téléchargés](assets/rendu/avant-lighthouse-poids-reseau.png)

Les autres diagnostics de Lighthouse vont dans le même sens : **« Image elements do not have explicit width and height »** signale l'absence de dimensions sur les balises `<img>`, et le navigateur passe **12,9 s** à travailler sur le fil principal (« Minimize main-thread work »), probablement en partie pour décoder ces images de plusieurs milliers de pixels.

![Lighthouse : diagnostics](assets/rendu/avant-lighthouse-diagnostics-detail.png)

> **Pourquoi la minification du CSS et du JavaScript n'est pas une priorité**
>
> Lighthouse propose aussi de minifier le CSS et le JavaScript (« Minify CSS » et « Minify JavaScript »). Ce n'est pas une priorité ici :
>
> - **le gain est négligeable** : 10 Kio pour le CSS et 13 Kio pour le JavaScript, soit 23 Kio au total, contre environ 737 Mo d'images. Les images pèsent plus de 30 000 fois plus ;
> - **le JavaScript concerné n'existe pas en production** : la page ne charge aucun fichier JavaScript de l'application. Le seul script présent est celui de la barre de débogage de Symfony, qui n'est affichée qu'en mode développement. Une partie du CSS vient aussi de cette barre (`/_wdt/styles`).
>
> Conformément à la démarche d'optimisation, on traite d'abord ce qui a le plus d'impact mesuré : les images et les requêtes SQL.

#### Hypothèse 2 : confirmée

Le détail des requêtes dans le Profiler Symfony montre que les 164 requêtes SQL ne correspondent qu'à **4 requêtes différentes**. C'est toujours la même requête qui est répétée, avec seulement un identifiant différent :

| Requête | Table | Nombre d'exécutions |
| ------- | ----- | ------------------- |
| Liste des éléments de la galaxie | `galaxy` | 1 |
| Récupération d'un modèle par son `id` | `modeles` | 21 (une par élément de la galaxie) |
| Récupération des fichiers liés à un modèle | `modeles_files` | 21 (une par modèle) |
| Récupération d'une image par son `id` | `directus_files` | 121 (une par image) |
| **Total** | | **164** |

![Profiler Symfony, panneau Doctrine : 164 requêtes, 4 requêtes différentes](assets/rendu/avant-profiler-doctrine.png)

L'application récupère d'abord la liste des éléments, puis exécute de nouvelles requêtes **dans une boucle**, pour chaque élément et pour chaque image. C'est le **problème N+1** : au lieu de récupérer toutes les données en une ou quelques requêtes, l'application multiplie les allers-retours avec la base de données.

En local, ces requêtes ne prennent que 166,87 ms au total, car la base est sur la même machine. En production, le coût de chaque aller-retour s'ajoute, et le serveur ne dispose que de 2 cœurs et 2 Go de RAM : le problème sera plus important.

#### Hypothèse 3 : confirmée

L'analyse du code HTML de la page montre plusieurs défauts de référencement :

| Élément | Constat | Bonne pratique |
| ------- | ------- | -------------- |
| `<title>` | `Hello CarouselController!` : titre par défaut généré par Symfony | Un titre qui décrit la page et le site |
| `<meta name="description">` | Absente | Une description d'environ 140 à 155 caractères |
| Attribut `alt` des images | Absent sur les 121 images | Une description de chaque image |
| Titres `<h2>` | Contiennent des paragraphes `<p>`, ce qui n'est pas du HTML valide | Du texte directement dans le titre |

Ces éléments sont ceux que les moteurs de recherche lisent pour comprendre et classer la page. L'audit Lighthouse le confirme avec une **note SEO de 36 / 100**.

Lighthouse relève lui aussi l'absence de `meta description` et d'attributs `alt` :

![Lighthouse : meta description et attributs alt manquants](assets/rendu/avant-lighthouse-seo-contenu.png)

Cette note est cependant à nuancer, car deux des problèmes relevés sont liés au **mode développement** de Symfony et n'existent pas en production :

- **« Page is blocked from indexing »** : vient de l'en-tête HTTP `X-Robots-Tag: noindex`, que Symfony ajoute automatiquement en développement pour que les sites en construction ne soient pas indexés ;
- **« Links are not crawlable »** : les liens concernés (`a.sf-toolbar-ajax-clear`…) appartiennent à la barre de débogage de Symfony, qui n'est pas affichée en production.

![Lighthouse : problèmes d'indexation liés au mode développement](assets/rendu/avant-lighthouse-seo-indexation.png)

La note SEO réelle en production serait donc meilleure que 36, mais le titre, la description et les attributs `alt` restent à corriger.

#### Hypothèse 4 : confirmée sur le constat, impact négligeable

La liste des index de la base (`pg_indexes`) montre que seules les **clés primaires** sont indexées : la colonne `modeles_files.modeles_id` n'a pas d'index.

La commande `EXPLAIN ANALYZE` sur la requête confirme que PostgreSQL parcourt toute la table (`Seq Scan`) pour trouver les fichiers d'un modèle : il lit les 164 lignes et en écarte 157 pour n'en garder que 7.

```
Seq Scan on modeles_files  (cost=0.00..5.05 rows=7 width=77) (actual time=0.037..0.043 rows=7.00 loops=1)
  Filter: ((modeles_id)::text = '10977d37-82b3-405a-8ca8-6f6255b28d3c'::text)
  Rows Removed by Filter: 157
Execution Time: 0.055 ms
```

Avec 164 lignes, la requête reste rapide (0,055 ms). Mais le coût de ce parcours augmente avec le nombre de lignes : plus le catalogue grandira, plus la page ralentira.

## 4. Solutions

### Solution 1 : réduire la taille des images

Commit : [`9c84e3f`](https://github.com/Inarinokaze/optimisation-performances-web-course-controle-1-2026-2027-YNOV/commit/9c84e3f)

Les images doivent être redimensionnées à une taille proche de leur taille d'affichage, au lieu d'envoyer les fichiers d'origine de plusieurs milliers de pixels. Chaque image a besoin de deux versions : une pour l'image principale (640 px de haut) et une beaucoup plus petite pour les miniatures (56 px de haut).

**Mise en œuvre :**

- `bin/resize-images.sh` : script qui génère, avec ImageMagick, deux versions réduites de chaque image de `assets/img/`, au format **WebP** (plus léger que le JPEG à qualité visuelle égale) :
  - `assets/img/grand/` : plus grand côté limité à **1 280 px** (l'image est affichée sur 640 px de haut ; le double permet un affichage net sur les écrans haute densité) ;
  - `assets/img/miniature/` : plus grand côté limité à **200 px**.

  Le script applique la rotation EXIF, supprime les métadonnées inutiles (EXIF, XMP) mais conserve le profil de couleurs, et n'agrandit jamais une image plus petite que la cible. Les originaux ne sont pas modifiés.
- `templates/carousel/index.html.twig` : les images principales pointent vers `img/grand/`, les miniatures vers `img/miniature/`.

ImageMagick n'étant pas présent dans l'image Docker du projet, il a été installé dans le conteneur (commande indiquée en tête du script). Les images générées sont versionnées avec Git, comme les originaux : le site n'a pas besoin d'ImageMagick pour fonctionner, seulement pour régénérer les images.

**Vérification :** comparaison visuelle d'une image d'origine et de sa version réduite (couleurs et orientation identiques), et contrôle que les 121 images de la page répondent bien (code HTTP 200, type `image/webp`).

**Résultat :**

| Mesure | Avant | Après |
| ------ | ----- | ----- |
| Poids des 121 images de la page | 736 Mo | **1,8 Mo** |
| Première image (élément du LCP) | 1,87 Mo (3 729 × 5 612 px) | **52 Ko** (851 × 1 280 px) |
| Image la plus lourde de la page | 19,29 Mo | **212 Ko** |

La note de performance Lighthouse (mobile) passe à **99 / 100** (71 après le lazy loading, 42 au départ).

![Lighthouse après la réduction des images](assets/rendu/apres-images-lighthouse-notes.png)

| Métrique Lighthouse (mobile) | Avant | Après lazy loading | Après réduction des images |
| ---------------------------- | ----- | ------------------ | -------------------------- |
| LCP | 187,5 s | 12,2 s | **2,0 s** |
| FCP | 2,5 s | 2,7 s | **1,5 s** |
| TBT | 1 280 ms | 60 ms | **0 ms** |
| CLS | 0,005 | 0 | 0 |
| Speed Index | 6,0 s | 2,7 s | **1,5 s** |

![Lighthouse après la réduction des images : métriques](assets/rendu/apres-images-lighthouse-metriques.png)

Le LCP passe enfin **sous le seuil de 2,5 s** recommandé par Google : la première image ne pèse plus que 53 Ko. En local, le LCP mesuré avec `PerformanceObserver` passe de 1 383 ms à **635 ms**, et l'élément mesuré est bien la première image principale, chargée en priorité (`fetchpriority="high"`).

![LCP local après la réduction des images](assets/rendu/apres-images-lcp.png)

Dans l'onglet Réseau, les images visibles à l'ouverture pèsent maintenant entre 2 et 84 Ko chacune, et se chargent en moins de 150 ms.

![Onglet Réseau après la réduction des images](assets/rendu/apres-images-reseau.png)

Sur l'ensemble de la page (filtre « Tout », navigation privée, cache désactivé) : **13 requêtes, 285,62 Ko transférés, `load` à 603 ms**. Le document HTML (75 Ko) est désormais la ressource la plus lourde de la page.

![Onglet Réseau après toutes les corrections : toutes les requêtes](assets/rendu/apres-images-reseau-tout.png)

### Solution 2 : charger les images seulement quand elles deviennent visibles (`loading="lazy"`)

Commit : [`433a524`](https://github.com/Inarinokaze/optimisation-performances-web-course-controle-1-2026-2027-YNOV/commit/433a524)

L'attribut HTML `loading="lazy"` sur les balises `<img>` indique au navigateur de ne télécharger une image que lorsque l'utilisateur fait défiler la page jusqu'à elle. Au premier affichage, seules les images visibles à l'écran sont téléchargées.

La première image principale, visible dès l'ouverture de la page, ne doit pas être en `lazy` : c'est probablement l'élément mesuré par le LCP, il doit être chargé le plus tôt possible.

**Mise en œuvre** (`carousel/index.html.twig`) :

- les images principales reçoivent `loading="lazy"`, sauf la première (variable Twig `loop.first`), qui reçoit à la place `fetchpriority="high"` pour que le navigateur la télécharge en priorité ;
- toutes les miniatures reçoivent `loading="lazy"`.

Au total, 120 images sur 121 sont chargées en différé.

**Résultat :**

À l'ouverture de la page, sans défilement, **seules les images visibles à l'écran sont téléchargées** : de 1 à 8 images selon la taille de la fenêtre, au lieu de 121. Les autres ne sont chargées que lorsque l'utilisateur fait défiler la page jusqu'à elles.

![Onglet Réseau après lazy loading : seule la première image est téléchargée](assets/rendu/apres-lazy-reseau-images.png)

Mesure locale (Firefox, navigation privée, cache désactivé, fenêtre affichant 8 images) :

| Mesure | Avant | Après lazy loading |
| ------ | ----- | ------------------ |
| Images téléchargées à l'ouverture | 121 | **8** |
| Poids transféré | 736,83 Mo | **51,42 Mo** |
| Événement `load` | 16,84 s | **1,66 s** |
| `DOMContentLoaded` | 983 ms | 1,21 s |
| Image la plus lente | 15,58 s | **2,88 s** (13,96 Mo) |

![Onglet Réseau après lazy loading, sans cache](assets/rendu/apres-lazy-reseau-sans-cache.png)

L'événement `load` passe de 16,84 s à 1,66 s, car le navigateur n'attend plus les images différées pour le déclencher. Le `DOMContentLoaded` varie peu : il ne dépend que du HTML, qui n'a pas changé de manière significative. Les 8 images visibles pèsent encore 51 Mo à elles seules, dont une de près de 14 Mo.

Lighthouse (mobile, 4G simulée) :

| Métrique | Avant | Après lazy loading |
| -------- | ----- | ------------------ |
| Note Performance | 42 | **71** |
| LCP | 187,5 s | **12,2 s** |
| FCP | 2,5 s | 2,7 s |
| TBT | 1 280 ms | **60 ms** |
| CLS | 0,005 | 0 |
| Speed Index | 6,0 s | **2,7 s** |

![Lighthouse après lazy loading : notes](assets/rendu/apres-lazy-lighthouse-notes.png)

![Lighthouse après lazy loading : métriques](assets/rendu/apres-lazy-lighthouse-metriques.png)

Le LCP passe de 187,5 s à 12,2 s : la première image n'est plus en concurrence avec les 120 autres pour la bande passante, et elle est téléchargée en priorité (`fetchpriority="high"`). Le TBT chute aussi (de 1 280 ms à 60 ms), ce qui confirme qu'une grande partie du travail du navigateur servait à traiter les images. Le FCP ne change pas, ce qui est attendu : il correspond à l'affichage du premier texte, qui ne dépend pas des images.

Le LCP reste toutefois **largement au-dessus du seuil de 2,5 s**, car la première image pèse toujours plusieurs Mo.

Le lazy loading ne réduit pas le poids de chaque image : un visiteur qui fait défiler toute la page télécharge toujours les mêmes fichiers de plusieurs Mo. C'est l'objet de la solution 1 (réduire la taille des images).

### Solution 3 : récupérer toutes les données en une seule requête (`JOIN` + `addSelect`)

Commit : [`5b6324c`](https://github.com/Inarinokaze/optimisation-performances-web-course-controle-1-2026-2027-YNOV/commit/5b6324c)

Le contrôleur `src/Controller/CarouselController.php` récupère la liste des éléments de la galaxie, puis appelle les repositories **dans deux boucles imbriquées** : une requête par modèle, une par liste de fichiers, et une par image.

La solution est d'écrire une seule requête avec le QueryBuilder de Doctrine : les tables sont reliées par des `JOIN`, et `addSelect` demande à Doctrine de renvoyer aussi les données des tables jointes. Le nombre de requêtes devient fixe, quel que soit le nombre de guitares affichées.

**Mise en œuvre :**

- `src/Repository/ModelesFilesRepository.php` : nouvelle méthode `findFilesGroupedByModele()`. Une seule requête relie `modeles_files` à `directus_files` avec un `JOIN`, et `addSelect` récupère le nom du fichier image (`filename_disk`) dans la même requête. Les entités n'ont pas de relation Doctrine entre elles (les identifiants sont de simples chaînes de caractères) : la jointure se fait donc avec `JOIN ... WITH f.id = mf.directus_files_id`. Le résultat est ensuite regroupé en PHP par modèle.
- `src/Controller/CarouselController.php` : la boucle ne fait plus aucune requête, elle pioche dans le tableau déjà chargé. La requête sur la table `modeles` est supprimée : elle ne servait qu'à relire l'identifiant du modèle, déjà présent dans `galaxy.modele`. Les repositories devenus inutiles sont retirés.

```sql
SELECT m0_.modeles_id, d1_.filename_disk
FROM modeles_files m0_
INNER JOIN directus_files d1_ ON (d1_.id = m0_.directus_files_id)
ORDER BY LENGTH(m0_.id) ASC, m0_.id ASC
```

La liste des guitares reste chargée par `findAll()`, sans tri : la requête d'origine n'en avait pas non plus, et l'ordre affiché est celui du stockage en base, qu'aucune colonne ne permet de reproduire. La conserver garantit que la page reste identique (même ordre, même première image, donc un LCP comparable). On obtient donc **2 requêtes** au lieu d'une seule. Le tri des photos reproduit l'ordre d'origine : l'`id` de `modeles_files` est un nombre stocké en texte, et trier d'abord par longueur évite que « 10 » passe avant « 9 ».

**Vérification :** le HTML de la page a été comparé avant et après la modification (`diff`) : il est strictement identique.

**Résultat (Profiler Symfony) :**

| Mesure | Avant | Après |
| ------ | ----- | ----- |
| Requêtes SQL | 164 | **2** |
| Temps total des requêtes SQL | 166,87 ms | **4,76 ms** |

![Profiler Symfony après correction : 2 requêtes](assets/rendu/apres-profiler-doctrine.png)

Le temps SQL varie légèrement d'un chargement à l'autre (entre 4,76 et 7,25 ms sur les mesures effectuées), mais reste environ 25 fois plus bas qu'avant.

Le nombre de requêtes ne dépend plus du nombre de guitares ni du nombre de photos : avec 1 000 guitares, la page ferait toujours 2 requêtes.

### Solution 4 : renseigner les informations lues par les moteurs de recherche (SEO)

Commit : [`b12e0bf`](https://github.com/Inarinokaze/optimisation-performances-web-course-controle-1-2026-2027-YNOV/commit/b12e0bf)

La page doit décrire son contenu, les guitares Boissières, aux moteurs de recherche :

- **un vrai titre** dans la balise `<title>`, à la place de `Hello CarouselController!`, qui présente les guitares Boissières ;
- **une `meta description`** d'environ 140 à 155 caractères, qui résume la page : c'est le texte affiché sous le titre dans les résultats de recherche ;
- **un attribut `alt`** sur chaque image, par exemple avec le nom du modèle de guitare affiché à côté ;
- **des titres `<h2>` valides**, sans paragraphe `<p>` à l'intérieur.

Dans Symfony, le titre se définit dans le bloc `{% block title %}` du template de la page, et la description s'ajoute dans le `<head>` du template de base (`base.html.twig`).

**Mise en œuvre :**

- `base.html.twig` : ajout de `lang="fr"` sur `<html>`, de la balise `<meta name="viewport">` (affichage adapté aux téléphones) et d'un bloc `meta_description` ;
- `carousel/index.html.twig` : titre « Galaxie Boissières – Les guitares électriques Boissières », description de 153 caractères, suppression des `<p>` dans les `<h2>`, attribut `alt` sur les 121 images (« Guitare Saturne Hypérion Custom, photo 2 »…) ;
- `CarouselController.php` : préparation du texte des `alt` à partir du titre de la guitare, sans balises HTML ni entités (`&eacute;` → « é »).

**Résultat (Lighthouse mobile) :**

| Catégorie | Avant | Après |
| --------- | ----- | ----- |
| SEO | 36 | **54** |
| Accessibilité | 85 | **92** |

![Lighthouse après la correction SEO](assets/rendu/apres-seo-lighthouse-notes.png)

Les points SEO encore perdus correspondent aux deux problèmes liés au mode développement de Symfony (en-tête `noindex` et liens de la barre de débogage), qui disparaissent en production. La note de performance (47 au lieu de 42) n'est pas significative : cette correction ne touche pas aux images, et la note varie d'un audit à l'autre.

### Solution 5 (écartée) : un index sur `modeles_files.modeles_id`

Commits : [`2b11056`](https://github.com/Inarinokaze/optimisation-performances-web-course-controle-1-2026-2027-YNOV/commit/2b11056) (ajout), [`336db48`](https://github.com/Inarinokaze/optimisation-performances-web-course-controle-1-2026-2027-YNOV/commit/336db48) (annulation)

**Ce qui a été testé :** l'index a été déclaré sur l'entité `ModelesFiles` avec l'attribut Doctrine `#[ORM\Index(columns: ['modeles_id'])]`. Une migration a ensuite été générée (`php bin/console make:migration`) puis exécutée (`php bin/console doctrine:migrations:migrate`). Elle contient `CREATE INDEX idx_modeles_files_modeles_id ON modeles_files (modeles_id)`.

Passer par une migration plutôt que de créer l'index à la main garde la modification dans le code : elle est versionnée avec Git et serait appliquée de la même façon en production. À la relecture, la méthode `down()` générée contenait aussi `CREATE SCHEMA public` (bug connu de Doctrine avec PostgreSQL), qui aurait fait échouer l'annulation de la migration : une migration générée doit toujours être relue.

**Mesure après création de l'index :**

```
          indexname           |                                          indexdef
------------------------------+--------------------------------------------------------------------------------------------
 modeles_files_pkey           | CREATE UNIQUE INDEX modeles_files_pkey ON public.modeles_files USING btree (id)
 idx_modeles_files_modeles_id | CREATE INDEX idx_modeles_files_modeles_id ON public.modeles_files USING btree (modeles_id)
```

L'index existe, mais sur 164 lignes, PostgreSQL **continue de choisir le parcours complet** de la table : son estimation du coût est plus basse (5,05 contre 7,29 avec l'index), car toute la table tient dans 3 pages mémoire.

```
Seq Scan on modeles_files  (cost=0.00..5.05 rows=7 width=77) (actual time=0.017..0.020 rows=7.00 loops=1)
  Filter: ((modeles_id)::text = '10977d37-82b3-405a-8ca8-6f6255b28d3c'::text)
  Rows Removed by Filter: 157
Execution Time: 0.028 ms
```

En désactivant temporairement le parcours complet (`SET enable_seqscan = off`), PostgreSQL passe par l'index, ce qui montre qu'il est utilisable, mais pas plus rapide :

```
Bitmap Heap Scan on modeles_files  (cost=4.20..7.29 rows=7 width=77) (actual time=0.057..0.058 rows=7.00 loops=1)
  Recheck Cond: ((modeles_id)::text = '10977d37-82b3-405a-8ca8-6f6255b28d3c'::text)
  ->  Bitmap Index Scan on idx_modeles_files_modeles_id  (cost=0.00..4.20 rows=7 width=0) (actual time=0.047..0.048 rows=7.00 loops=1)
        Index Cond: ((modeles_id)::text = '10977d37-82b3-405a-8ca8-6f6255b28d3c'::text)
Execution Time: 0.073 ms
```

**Décision : l'index n'est pas conservé.** Le gain mesuré est nul, et un index a un coût : il occupe de la place et doit être mis à jour à chaque écriture dans la table. De plus, après la correction du N+1 (solution 3), la page lit toutes les lignes de `modeles_files` en une seule requête : un parcours complet est alors la bonne stratégie, avec ou sans index. Ajouter une optimisation sans gain mesurable serait de la suroptimisation. La migration a donc été annulée (`doctrine:migrations:migrate prev`) et le commit correspondant annulé avec `git revert`, ce qui garde la trace de l'essai dans l'historique.

L'hypothèse 4 est donc vraie sur le constat (il n'y a pas d'index), mais **sans impact sur les performances actuelles**. L'index reste une piste si le catalogue grandit fortement (voir les pistes d'amélioration futures).

## 5. Conclusion

### Mesures après corrections

| Métrique | Avant | Après | Gain |
| -------- | ----- | ----- | ---- |
| Note Lighthouse Performance (mobile) | 42 / 100 | **99 / 100** | +57 points |
| Note Lighthouse SEO | 36 / 100 | **54 / 100** | +18 points (*) |
| LCP Lighthouse (mobile, 4G simulée) | 187,5 s | **2,0 s** | −99 % |
| LCP en local | 1 383 ms | **635 ms** | −54 % |
| Chargement complet (`load`) | 16,84 s | **603 ms** | −96 % |
| Nombre de requêtes HTTP | 122 | **13** | −89 % |
| Poids total transféré | 736,83 Mo | **285,62 Ko** | −99,96 % |
| Poids max d'une image de la page | 19,29 Mo | **212 Ko** | −99 % |
| Temps serveur | 604 ms | **404 ms** | −33 % |
| Nombre de requêtes SQL | 164 | **2** | −99 % |

Le poids transféré à l'ouverture combine deux effets : le lazy loading (seules les images visibles sont téléchargées) et la réduction des images. Un visiteur qui fait défiler toute la page télécharge au total environ 1,8 Mo d'images, contre 736 Mo avant.

(*) Les points SEO restants sont perdus à cause du mode développement de Symfony (en-tête `noindex` et liens de la barre de débogage), absents en production.

### Pistes d'amélioration futures

**Le cache navigateur.** Les mesures ont été faites cache désactivé, pour simuler une première visite. Lors des visites suivantes, le navigateur peut réutiliser les images déjà téléchargées au lieu de les redemander au serveur. AssetMapper ajoute une empreinte au nom de chaque fichier (par exemple `e96189ba-….JPG-8_ZzhzW.webp`) : quand une image change, son nom change aussi. Les fichiers peuvent donc être mis en cache très longtemps sans risque de servir une version périmée. En développement, Symfony envoie déjà l'en-tête `Cache-Control: immutable, max-age=604800, public` (7 jours). En production, le serveur web (Nginx ou Apache) devra envoyer un en-tête équivalent, idéalement sur un an (`max-age=31536000, immutable`).

**Un CDN** (*Content Delivery Network*). Un CDN copie les fichiers statiques (images, CSS) sur des serveurs répartis dans le monde, et chaque visiteur les reçoit depuis le serveur le plus proche de chez lui. Cela réduit le temps de trajet des requêtes, donc le temps de chargement, surtout pour les visiteurs éloignés du serveur principal. Le CDN soulage aussi le serveur de l'application, qui n'a plus à envoyer les images lui-même.

**Le mode production de Symfony.** Toutes les mesures ont été faites en mode développement (`APP_ENV=dev`), qui ajoute des traitements utiles au développeur mais coûteux :

- la barre de débogage et le Profiler collectent des informations à chaque requête (une requête supplémentaire vers `/_wdt` et son CSS) ;
- l'en-tête `X-Robots-Tag: noindex`, qui interdit l'indexation par les moteurs de recherche, et les liens non explorables de la barre de débogage font perdre des points SEO à Lighthouse ;
- le code n'est pas optimisé : en production, Symfony met en cache sa configuration et les templates Twig compilés.

En production (`APP_ENV=prod`), il faudra aussi lancer `php bin/console asset-map:compile`, qui copie les fichiers dans `public/assets/` pour qu'ils soient envoyés directement par le serveur web, sans passer par PHP. Le temps serveur et la note SEO devraient encore s'améliorer, mais ils seront à mesurer à nouveau dans cet environnement.

**L'index sur `modeles_files.modeles_id`.** Écarté aujourd'hui faute de gain mesurable (voir solution 5), il serait à ajouter si le catalogue dépasse quelques milliers de lignes et si `EXPLAIN ANALYZE` montre alors un gain.
