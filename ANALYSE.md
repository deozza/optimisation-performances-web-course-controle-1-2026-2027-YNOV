# Analyse des performances de la page `/carousel`

Les mesures ci-dessous ont été réalisées localement. Elles documentent des indicateurs de comparaison, mais ne représentent pas les performances du VPS.

## Introduction

Les performances d'un site influencent l'expérience de ses visiteurs. Des temps de chargement trop longs peuvent les frustrer, les pousser à partir et réduire les chances qu'ils reviennent ou achètent. Le mainteneur signale une baisse de fréquentation après la réécriture du site; cette observation motive l'analyse, mais ne prouve pas que la lenteur en est la cause.

L'objectif est d'examiner la page `/carousel`, de vérifier les causes possibles à partir de mesures, puis de corriger les problèmes confirmés. L'application utilise Symfony et PostgreSQL. L'accès au VPS n'étant pas disponible, les mesures locales ne représentent pas nécessairement les conditions de production.

## Hypothèses

### 1. Requêtes SQL répétées dans le contrôleur

Dans `CarouselController::index`, le contrôleur charge les galaxies, puis effectue des recherches dans les repositories à l'intérieur des boucles pour obtenir les modèles, leurs fichiers et les fichiers Directus. Ce fonctionnement peut générer un nombre de requêtes qui augmente avec le nombre d'éléments.

Le profiler a confirmé ce motif sur la requête testée : 164 requêtes au total, dont 21 vers `modeles`, 21 vers `modeles_files` et 121 vers `directus_files`. Après regroupement des chargements, le profil n'en relève plus que 3. Le temps SQL cumulé est passé de 420,32 ms à 133,16 ms entre les deux profils locaux. Cette amélioration confirme l'intérêt du changement, mais ces requêtes n'expliquent pas à elles seules les 52 secondes observées lors du test HTTP initial.

### 2. Chargement initial d'un grand nombre d'images

Dans la version initiale, le template produisait une balise image pour chaque fichier associé aux entrées du carrousel, soit 121 images avec les données du test. Les balises ne précisaient pas `loading="lazy"`, ce qui pouvait entraîner le chargement d'images situées plus bas dans la page dès l'affichage initial.

Le template a été modifié pour différer les images secondaires et celles des entrées suivantes; la première image reste prioritaire. La réponse HTML contient 120 images avec `loading="lazy"` et une image principale prioritaire. Dans le navigateur local, 5 images ont été observées au premier relevé pour environ 34 MB transférés; quelques instants plus tard, 7 images représentaient environ 37,5 MB. Le chargement différé réduit donc le nombre d'images initialement demandées, mais les images proches de la zone visible sont encore très lourdes.

### 3. Fichiers d'origine utilisés comme images de présentation et miniatures

Les balises `<img>` utilisent les fichiers indiqués par `filename_disk`; les miniatures sont réduites par CSS, sans variante de taille ni `srcset` visible dans le template. La bibliothèque locale contient 230 images, pour environ 917 MiB au total; certains fichiers JPG dépassent 18 MiB.

Les mesures Network confirment qu'au moins plusieurs images réellement demandées par `/carousel` pèsent entre environ 1,4 MB et 10,7 MB chacune. La bibliothèque entière ne représente pas le poids de la page, mais les ressources observées confirment un poids élevé pour les images chargées dans la première zone. Cette hypothèse est liée à la précédente, mais porte sur le poids des ressources plutôt que sur le moment où elles sont chargées.

Une commande CLI génère maintenant des variantes WebP hors des requêtes HTTP : une image de présentation limitée à 1280 pixels et une miniature limitée à 256 pixels. La conversion ne se fait donc pas à chaque visite.

## Tests et mesures

### Mesures déjà réalisées

- **Symfony Profiler / Doctrine, en environnement local `dev` :** 164 requêtes SQL, réparties entre quatre formes de requêtes. Les accès à `galaxy`, `modeles`, `modeles_files` et `directus_files` ont été observés respectivement 1, 21, 21 et 121 fois. Le temps SQL cumulé était de 420,32 ms avant les corrections.
- **Requête HTTP locale vers `/carousel` :** réponse HTTP 200 en 52,16 secondes. Le test a été réalisé sous Windows avec Docker en mode développement. Le processus PHP a été observé en attente sur le volume partagé; cette mesure n'est donc pas une référence fiable pour le VPS et ne permet pas d'attribuer le délai à l'application ou à PostgreSQL.
- **Taille des ressources locales :** les 230 fichiers du dossier d'images représentent environ 917 MiB. Cette mesure ne correspond pas au poids des images chargées par la page.
- **Network du navigateur local, après ajout du chargement différé :** 121 éléments `<img>` sont présents, avec 1 image eager et 120 lazy. Le premier relevé comptait 5 requêtes d'images pour 34 029 662 octets transférés; un relevé ultérieur en comptait 7 pour 37 461 090 octets. Le LCP observé était de 38,384 s, avec un `responseStart` à 18,217 s. Ces durées sont locales et affectées par l'environnement Windows/Docker; elles ne constituent pas une mesure de production.
- **Génération locale des variantes :** 460 fichiers WebP générés pour 230 sources, totalisant 14 748 148 octets. Les variantes `display` totalisent 13 597 558 octets et les miniatures 1 150 590 octets. Ce total décrit les fichiers dérivés sur disque, pas le poids transféré par une visite.
- **Network du navigateur local, après génération :** la page contient toujours 121 éléments `<img>`. Après 2,5 secondes, 13 requêtes d'images avaient été chargées pour 276 980 octets transférés. Ce relevé dépend de la fenêtre visible et du chargement différé; il ne constitue pas une comparaison strictement contrôlée avec les relevés précédents.

### Résultats après les premières corrections

- Le nombre de requêtes SQL est passé de 164 à 3; le profil après changement montre une requête sur `galaxy`, une sur `modeles_files` et une sur `directus_files`.
- Le temps SQL cumulé rapporté par le profiler est passé de 420,32 ms à 133,16 ms. Ces deux mesures proviennent de requêtes locales différentes et doivent être interprétées comme un indicateur, pas comme un benchmark contrôlé.
- La page répond toujours en HTTP 200. Une requête locale après changement a pris 28,34 secondes, contre 52,16 secondes avant; l'environnement Windows/Docker et le mode `dev` rendent cette comparaison non concluante.
- Après génération des variantes, la page répond toujours en HTTP 200. Le profiler de cette requête affiche 3 requêtes SQL exécutées en 36,59 ms. Le temps HTTP reste variable localement : une autre requête a pris 12,68 secondes et le toolbar Symfony a affiché 9,069 secondes.
- Le HTML renvoyé contient 120 images différées et une image principale avec priorité élevée. Le relevé Network après génération compte 13 images pour 276 980 octets. Le nombre d'images et le poids transféré ne sont pas directement comparables aux relevés antérieurs, car le navigateur peut charger un nombre différent d'images selon la fenêtre visible.

### Mesures à réaliser

Dans les outils de développement du navigateur, onglet **Network**, relever pour `/carousel` :

- le nombre d'images demandées au chargement initial;
- le poids transféré, en particulier celui des images;
- les dimensions intrinsèques des images et leurs dimensions d'affichage;
- le temps de chargement et, si l'outil le permet, le Largest Contentful Paint (LCP).

Répéter ces mesures après les corrections, avec les mêmes données, le même navigateur, la même taille de fenêtre et les mêmes réglages de cache. Utiliser Symfony Profiler pour comparer le nombre et la durée des requêtes SQL. Ne pas comparer directement le temps HTTP local observé ici au temps de réponse du VPS.

## Solutions proposées et corrections apportées

Les corrections doivent correspondre aux constats confirmés et préserver l'affichage de la page.

1. **Requêtes SQL répétées — implémenté :** les identifiants sont collectés puis les fichiers associés sont chargés par lots, au lieu de faire des appels de repository dans les boucles. Le nombre de requêtes du profil est passé de 164 à 3.
2. **Chargement différé des images — implémenté :** les images secondaires et les images principales des entrées suivantes sont chargées avec `loading="lazy"`; la première image principale reste eager et prioritaire.
3. **Variantes d'images adaptées — implémenté :** `app/bin/generate-image-variants.php` produit une variante WebP `display` (1280 pixels maximum, qualité 80) et une variante `thumbnail` (256 pixels maximum, qualité 75) pour chaque fichier JPG, PNG ou WebP de `app/assets/img`. Le template sert ces variantes au lieu des originaux. Les extensions GD (JPEG/WebP) et EXIF sont activées dans le Dockerfile; les données EXIF d'orientation JPEG sont appliquées lors de la conversion.

Les fichiers générés sont ignorés par Git; il faut générer les variantes après installation ou mise à jour des images et avant de servir la page :

```powershell
docker compose build optimization-php
docker compose run --rm -T --no-deps optimization-php php -d memory_limit=512M bin/generate-image-variants.php
```

Le relevé Network après génération montre une baisse importante du transfert local, mais les différences de conditions entre les relevés empêchent d'en déduire un pourcentage de gain précis.

## Conclusion

Le profil confirme un nombre important de requêtes SQL répétées. Leur regroupement a réduit le nombre de requêtes de 164 à 3. Le chargement différé limite les images demandées au premier relevé, et les variantes WebP générées hors requête remplacent les images d'origine dans le template. Le relevé Network après génération indique 276 980 octets pour 13 images chargées, contre des relevés antérieurs de 34 à 37,5 MB pour 5 à 7 images; ces valeurs ne proviennent pas d'un test strictement contrôlé et ne permettent pas d'annoncer un pourcentage de gain fiable. Les temps HTTP et LCP locaux sont trop affectés par Windows/Docker pour servir de référence de production.

Après les changements, reprendre les mêmes mesures avec une fenêtre et un état du cache identiques : nombre et durée des requêtes SQL, nombre d'images chargées, octets transférés et LCP. Comme le VPS n'est pas accessible, il faudra signaler que les résultats locaux ne remplacent pas une mesure en production. À l'avenir, une génération automatique des variantes lors du déploiement, un suivi de performance en production et des mesures régulières permettraient de mieux détecter et prévenir les régressions.
