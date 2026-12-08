# Analyse des performances de la page /carousel

## 1. Introduction : pourquoi la performance compte

Le site des guitares Boissières a perdu presque tous ses visiteurs depuis
sa refonte. Avant même de regarder le code, j'ai une première idée : quand
un site met trop de temps à s'afficher, on ne l'attend pas, on part
ailleurs. Et sur une boutique, un visiteur qui part, c'est une vente en
moins.

La vitesse joue aussi sur Google : une page lente est moins bien classée,
donc moins visible, donc encore moins visitée. Il faut aussi penser au
mobile, où la connexion est souvent moins bonne qu'à la maison. Enfin, le
site tourne sur un petit serveur : plus la page est lourde, moins il peut
accueillir de visiteurs en même temps.

## 2. Hypothèses

En lisant le code et la configuration, j'ai formulé les hypothèses
suivantes, de la plus grave à la moins grave selon moi.

### H1 : les images sont beaucoup trop lourdes

Le dossier `app/assets/img` pèse 918 Mo pour 230 images. Certaines photos
font plus de 19 Mo et 6000 x 4000 pixels, alors qu'elles sont affichées
dans un cadre d'environ 700 x 640 pixels. Les miniatures sont affichées
avec 56 px de haut (`max-h-14`) mais utilisent la même image de plusieurs
Mo. Aucune image n'a de `loading="lazy"` : le navigateur télécharge tout
d'un coup, même ce qui est tout en bas de la page.

### H2 : trop de requêtes SQL (problème N+1)

Le contrôleur récupère les galaxies, puis pour chacune fait une requête
pour le modèle, une pour la liste des fichiers, puis une requête par
fichier. Le nombre de requêtes grossit avec le contenu, alors qu'une seule
requête avec des jointures suffit.

### H3 : la configuration n'est pas celle d'une production

- L'application tourne en `APP_ENV=dev`, avec le profiler Symfony actif.
- Elle est servie par `php -S`, le serveur intégré de PHP, qui ne traite
  qu'une requête à la fois. Avec plus d'une centaine d'images par page,
  les visiteurs font la queue.
- En mode dev, les images passent par Symfony (AssetMapper) au lieu
  d'être servies comme de simples fichiers statiques.
- La page renvoie `Cache-Control: no-cache, private` : rien n'est mis en
  cache.
- En mode debug, Symfony ajoute l'en-tête `X-Robots-Tag: noindex`, qui
  demande aux moteurs de recherche de ne pas indexer la page.

### H4 : le serveur est loin des clients

Le VPS est au Canada, alors que les clients d'un luthier français sont
probablement en France. Chaque aller-retour réseau traverse l'Atlantique
(environ 80 à 100 ms), et chaque image paie ce coût.

### H5 : la page est mal préparée pour Google et pour le mobile

Le `<head>` n'a ni `meta viewport`, ni `meta description`, ni attribut
`lang`. Le titre de la page est « Hello CarouselController! ». Les images
n'ont pas d'attribut `alt`. La mise en page est figée en deux colonnes,
même sur un téléphone. Ce n'est pas de la vitesse pure, mais ça pénalise
directement le référencement et donc le nombre de visiteurs.

## 3. Tests et mesures

### Outils utilisés

- **curl** : pour mesurer le temps de réponse du HTML (TTFB) et le poids
  de chaque ressource, sans le cache du navigateur.
- **Le profiler Symfony** (`/_profiler`) : pour compter les requêtes SQL
  et leur durée.
- **Les DevTools de Chrome** (onglet Network) : pour voir le nombre de
  requêtes et le poids total transféré.
- **Lighthouse** : pour obtenir les métriques Core Web Vitals (LCP, CLS,
  TBT) et les scores Performance, Accessibilité et SEO.

J'ai tout mesuré en local avec Docker. C'est un cas favorable : il n'y a
ni latence réseau ni limite de bande passante. En conditions réelles
(serveur au Canada, visiteur en 4G en France), les chiffres seraient bien
pires.

### Mesures avant optimisation

| Métrique                               | Valeur                     |
|----------------------------------------|----------------------------|
| Premier chargement (cache Symfony vide) | 10,1 s                    |
| Temps de réponse du HTML (TTFB)        | ~0,2 s                     |
| Requêtes SQL                           | 164 (4 requêtes distinctes) |
| Temps SQL cumulé                       | 79 ms                      |
| Images sur la page                     | 121, toutes chargées       |
| Poids total des images                 | 702 Mo                     |
| Poids du CSS                           | 13 Ko (non minifié)        |
| En-tête de cache                       | `no-cache, private`        |

Ces mesures confirment mes hypothèses :

- **H1 est confirmée, et c'est de loin le plus gros problème.** 702 Mo
  pour afficher une page, c'est énorme. Avec une connexion 4G correcte
  (20 Mbit/s), il faudrait environ 4 minutes 40 pour tout télécharger.
  Personne n'attend aussi longtemps.
- **H2 est confirmée.** 164 requêtes SQL, ça fait 1 pour les galaxies,
  21 pour les modèles, 21 pour les listes de fichiers et 121 pour les
  fichiers eux-mêmes. Le temps reste raisonnable en local (79 ms) parce
  que la base est petite et sur la même machine, mais il augmentera avec
  chaque guitare ajoutée.
- **H3 est confirmée** par l'en-tête `no-cache` et par le temps du premier
  chargement en mode dev.

## 4. Solutions mises en place

### Images (H1)

- J'ai redimensionné toutes les photos à 1600 pixels maximum sur le plus
  grand côté, et je les ai recompressées (qualité 75). L'image la plus
  lourde passe de 19 Mo à 600 Ko, sans différence visible à l'écran.
- J'ai créé des miniatures de 320 pixels dans `app/assets/img/thumbs/`,
  utilisées pour les petites vignettes sous chaque photo principale.
- J'ai gardé les mêmes noms de fichiers et les mêmes formats, pour ne pas
  avoir à modifier la base de données. En passant, j'ai remarqué que deux
  fichiers en `.JPG` sont en réalité du WebP.
- Seule la première grande image (celle visible à l'ouverture) est
  chargée en priorité (`fetchpriority="high"`). Toutes les autres sont en
  `loading="lazy"` : le navigateur ne les télécharge que quand on
  s'approche d'elles en scrollant.
- J'ai ajouté `width` et `height` sur chaque image. Le navigateur connaît
  ainsi la taille de l'image avant de la recevoir, ce qui évite que la
  page « saute » pendant le chargement (CLS).

### Requêtes SQL (H2)

J'ai remplacé les boucles du contrôleur par une seule requête avec des
jointures (`GalaxyRepository::findCarouselRows()`). Le contrôleur ne fait
plus qu'une boucle en PHP pour regrouper les images par guitare. Les
guitares sont maintenant triées selon le champ `sort` prévu par le CMS
(avant, l'ordre n'était pas défini).

### Cache HTTP (H3)

La page renvoie maintenant `Cache-Control: public, max-age=600,
s-maxage=3600`. Un visiteur qui revient dans les 10 minutes n'a plus
besoin de redemander la page, et un cache partagé (reverse proxy ou CDN)
peut la garder une heure. Le contenu change rarement (c'est une vitrine),
donc ce délai ne pose pas de problème.

### Référencement et mobile (H5)

- Ajout de `lang="fr"`, de `meta viewport` et d'une `meta description`.
- Un vrai titre de page : « La Galaxie Boissières - Guitares sur mesure ».
- Un attribut `alt` sur chaque image, généré à partir du nom de la guitare.
- La mise en page passe en une seule colonne sur mobile (classes
  `md:` de Tailwind), et le CSS est maintenant minifié (13 Ko à 7 Ko).

### Ce que je n'ai pas pu corriger

Je n'ai accès qu'au code et à la base, pas au serveur. Je n'ai donc pas pu
toucher à H3 (mode dev, `php -S`) ni à H4 (localisation du serveur). Ce
sont mes recommandations pour la suite (voir la conclusion).

## 5. Conclusion

### Mesures après optimisation

| Métrique                         | Avant            | Après                |
|----------------------------------|------------------|----------------------|
| Requêtes SQL                     | 164              | 1                    |
| Temps SQL cumulé                 | 79 ms            | 3,6 ms               |
| Poids total des images           | 702 Mo           | 6,9 Mo               |
| Images chargées à l'ouverture    | 121              | 1 (+ celles visibles) |
| Poids de l'image principale      | jusqu'à 19 Mo    | 250 Ko               |
| Poids du CSS                     | 13 Ko            | 7 Ko                 |
| Cache HTTP de la page            | `no-cache`       | `public, max-age=600` |
| Temps de réponse du HTML (TTFB)  | ~0,2 s           | ~0,1 s               |

Même si un visiteur scrolle jusqu'en bas et charge toutes les images, il
télécharge 100 fois moins de données qu'avant. À l'ouverture de la page,
il ne télécharge plus que le HTML, le CSS, la première photo et les
quelques vignettes visibles : un peu plus de 340 Ko au lieu de 702 Mo. Avec la même connexion 4G, la page s'affiche en
une fraction de seconde au lieu de plusieurs minutes.

### Mesures Lighthouse (mobile, réseau simulé)

| Métrique                  | Avant    | Après    |
|---------------------------|----------|----------|
| Score Performance         | 56       | 89       |
| First Contentful Paint    | 4,8 s    | 1,5 s    |
| LCP                       | 67,5 s   | 3,4 s    |
| Speed Index               | 16,0 s   | 4,3 s    |
| CLS                       | 0,016    | 0        |
| Total Blocking Time       | 0 ms     | 40 ms    |
| Poids total téléchargé    | 720 Mo   | 1,6 Mo   |
| Score Accessibilité       | 84       | 92       |
| Score Bonnes pratiques    | 93       | 100      |
| Score SEO                 | 36       | 54       |

Le LCP (le temps d'affichage du plus gros élément visible) passe de plus
d'une minute à 3,4 secondes. Le poids réellement téléchargé à l'ouverture
de la page est divisé par plus de 400.

En creusant les audits qui échouent encore, j'ai fait une découverte
importante : presque tout ce qui reste vient du mode dev de Symfony, pas
de la page elle-même.

- **Le score SEO est plafonné parce que la page interdit son indexation.**
  En mode debug, Symfony ajoute l'en-tête `X-Robots-Tag: noindex` à toutes
  les réponses. Si le site tourne en production dans cette configuration,
  Google ne référence tout simplement pas la page. À mon avis, c'est une
  cause très probable de la disparition des visiteurs après la refonte.
- **Les derniers problèmes d'accessibilité** (liens sans nom, contraste
  insuffisant) viennent tous de la barre de debug Symfony, injectée en bas
  de la page.
- **Le temps de réponse du serveur** (2,1 s mesuré par Lighthouse) et
  l'absence de compression gzip sont liés au mode dev, au profiler qui
  enregistre chaque requête, et au serveur `php -S`.

Lighthouse signale aussi qu'on pourrait encore gagner environ 1,1 Mo en
servant des images adaptées à la taille de l'écran (`srcset`). C'est la
prochaine étape que je recommande pour les images (voir plus bas).

### Pistes pour aller plus loin

- **Passer en production, en priorité absolue** : `APP_ENV=prod` supprime
  l'en-tête `noindex` qui empêche Google d'indexer la page, ainsi que la
  barre de debug. Il faut aussi compiler les assets avec
  `bin/console asset-map:compile` et activer OPcache. J'ai testé la
  compilation en local : une image est alors servie en environ 2 ms au
  lieu de 15 à 80 ms en passant par Symfony.
- **Remplacer `php -S`** par un vrai serveur web (Nginx + PHP-FPM, ou le
  Apache déjà présent dans l'image Docker), qui peut traiter plusieurs
  requêtes en parallèle et servir les images directement, avec HTTP/2 et
  la compression gzip ou brotli.
- **Rapprocher le site des clients** : héberger le serveur en Europe, ou
  au moins mettre un CDN devant pour les images.
- **Aller plus loin sur les images** : générer des versions WebP ou AVIF
  et plusieurs tailles avec `srcset` / `sizes`, pour que le téléphone
  reçoive une image plus petite que l'ordinateur. Idéalement, il faudrait
  générer ces versions automatiquement à l'upload (par exemple avec
  LiipImagineBundle) plutôt qu'à la main.
- **Nettoyer la base** : déclarer de vraies relations Doctrine entre
  galaxies, modèles et fichiers, ajouter des index et des clés étrangères
  sur `modeles_files`, et utiliser de vrais types (dates, entiers) au lieu
  de `varchar(255)` partout. Avec 164 lignes, l'index ne change rien
  aujourd'hui, mais il comptera quand le catalogue grossira.
- **Un vrai carrousel ou une pagination** : afficher 3 ou 4 guitares à la
  fois au lieu de 21 réduirait encore le HTML et le nombre d'images.
- **Surveiller dans le temps** : lancer Lighthouse dans la CI ou suivre
  les Core Web Vitals des vrais visiteurs (Search Console), pour repérer
  une régression avant qu'elle ne fasse fuir les clients.
