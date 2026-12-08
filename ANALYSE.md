# Analyse des performances de la page `/carousel`

Sojivanan MANMATHAN, M2 Dev Full Stack

## 1. Introduction : pourquoi la performance compte

Je travaille ici sur la page `/carousel`, qui est la vitrine de la boutique. Le mainteneur me dit que depuis la réécriture du site il n'a presque plus de visiteurs, et que ses ventes s'en ressentent. Quand une page est trop lente, les gens partent avant d'avoir vu le moindre produit. Google a mesuré en 2017 que le risque d'abandon sur mobile augmente de 32 % quand le chargement passe de 1 à 3 secondes.

Je sais aussi que la vitesse joue sur le référencement, puisque Google tient compte des Core Web Vitals (LCP, INP, CLS). Et ici le serveur est petit (2 cœurs, 2 Go de RAM) et situé au Canada : je ne peux pas me permettre de gaspiller ses ressources, et un visiteur européen paie déjà la distance à chaque aller-retour.

## 2. Mes hypothèses

En lisant le code, j'ai repéré ceci :

- **H1. Je trouve les images beaucoup trop lourdes.** Elles sont servies dans leur taille d'origine, jusqu'à 6000 × 6000 px et 19 Mo, même pour des miniatures de 56 px de haut.
- **H2. Je constate que tout est chargé d'un coup.** Les 121 images partent dès l'ouverture, y compris celles qu'on ne voit pas encore.
- **H3. Je vois trop de requêtes SQL.** Dans `CarouselController.php`, une requête est faite pour chaque modèle, puis une pour chaque fichier (le problème « N+1 »).
- **H4. Je pense que la configuration n'est pas faite pour la production.** L'application tourne en mode développement avec `php -S`, qui ne traite qu'une requête à la fois.
- **H5. Je soupçonne AssetMapper, qui gère les photos.** En mode développement, il doit parcourir environ 918 Mo d'images.
- **H6. Je ne trouve ni compression ni cache** pour la page.
- **H7. Je trouve le HTML incomplet** : pas de `viewport`, pas de `alt`, pas de `lang`, pas de dimensions sur les images.

Je n'ai pas accès au serveur de production. Pour H4 et H6, je me base donc sur la configuration présente dans le dépôt.

## 3. Tests et mesures

### Mes outils

- **Lighthouse 12** (mobile et desktop) pour le score, les temps d'affichage et le poids de la page.
- **Le profiler Symfony et le journal PostgreSQL** pour compter les requêtes SQL.
- **ApacheBench** (`ab -n 200 -c 20`) pour simuler 20 visiteurs en même temps.
- **curl** pour les temps de réponse et les en-têtes HTTP.

### Comment j'ai mesuré

J'ai mesuré les versions « avant » et « après » sur la même machine, dans des conteneurs Docker, avec les fichiers placés à l'intérieur des conteneurs, pour les comparer dans les mêmes conditions.

Je garde en tête quelques limites :

- Pour que Lighthouse arrive à mesurer la version d'origine, j'ai précompilé ses fichiers (`asset-map:compile`). Cela l'avantage plutôt.
- Je teste en local, donc la latence vers le Canada n'est pas comptée. Lighthouse simule un réseau et un processeur plus lents.
- Je n'ai lancé Lighthouse qu'une fois par profil : il faut lire les chiffres comme des ordres de grandeur.

### Ce que j'ai trouvé avant correction

| Métrique | Mobile | Desktop | Seuil « bon » |
|---|---|---|---|
| Score performance | 40 | 58 | ≥ 90 |
| Largest Contentful Paint | 399,5 s | 32,8 s | ≤ 2,5 s |
| Total Blocking Time | 5 140 ms | 370 ms | ≤ 200 ms |
| Poids de la page | 737 Mo | 737 Mo | |

Je vois que les images représentent presque tout le poids de la page, ce qui confirme H1 et H2. J'ai compté 164 requêtes SQL pour un seul affichage (1 + 21 + 21 + 121), ce qui confirme H3. Avec 20 visiteurs simultanés, j'observe que le serveur plafonne à 5,9 requêtes par seconde (H4).

J'ai aussi vérifié les autres hypothèses. En mode développement, une seule photo de 1,9 Mo met environ 0,5 s à être servie, car elle passe par AssetMapper (H5). La page est renvoyée avec `Cache-Control: no-cache, private` et sans compression (H6). Lighthouse signale l'absence de balise `viewport` (H7).

En revanche, pour un seul visiteur, je mesure que le serveur répond en 170 ms environ. J'en conclus que le problème principal n'est pas la base de données mais bien le poids des images.

## 4. Mes solutions

### Les images (H1, H2, H5)

J'ai écrit une commande, `app:images:optimize`, qui crée dans `public/media` des versions WebP en 240, 480, 960 et 1440 px de large, en respectant l'orientation des photos. Je garde les originaux intacts.

Dans le template, j'utilise `srcset` pour que le navigateur choisisse la bonne taille. Seule la première image est chargée en priorité, les autres attendent qu'on s'en approche (`loading="lazy"`). J'ai aussi exclu `assets/img` d'AssetMapper et ajouté au Dockerfile la prise en charge de JPEG, WebP et EXIF.

### La base de données (H3)

J'ai remplacé la boucle de requêtes par une seule requête avec jointure. La page passe de 164 requêtes à 2. J'ai vérifié que les 121 images s'affichent toujours dans le même ordre.

### Le serveur (H4, H6)

J'ai remplacé `php -S` par Apache, passé l'application en mode production et activé la compression gzip. J'ai ajouté du cache : 1 an pour les assets dont le nom change à chaque modification, 30 jours pour les images, et 5 minutes avec un ETag pour la page.

### L'affichage (H7)

J'ai ajouté les balises manquantes et les textes alternatifs, et la page passe sur une seule colonne sur mobile.

## 5. Conclusion

### Mes nouvelles mesures

| Métrique | Mobile avant | Mobile après | Desktop avant | Desktop après |
|---|---|---|---|---|
| Score performance | 40 | 99 | 58 | 100 |
| First Contentful Paint | 1,1 s | 0,8 s | 0,3 s | 0,2 s |
| Largest Contentful Paint | 399,5 s | 2,0 s | 32,8 s | 0,5 s |
| Speed Index | 5,8 s | 1,0 s | 1,4 s | 0,5 s |
| Total Blocking Time | 5 140 ms | 0 ms | 370 ms | 0 ms |
| Cumulative Layout Shift | 0 | 0 | 0,003 | 0 |

| Métrique | Avant | Après |
|---|---|---|
| Poids au chargement (mobile) | 737 Mo | 375 Ko |
| Images chargées à l'ouverture (mobile) | 121 | 24 |
| Requêtes SQL | 164 | 2 |
| Temps de réponse du serveur | environ 170 ms | environ 50 ms |
| Requêtes par seconde (20 visiteurs) | 5,9 | 246 |
| 95 % des réponses en moins de | 4 740 ms | 88 ms |

Même en faisant défiler toute la page sur desktop, les images ne pèsent plus qu'environ 1,7 Mo. C'est sur les images que j'ai gagné le plus. La correction SQL et le passage en production servent surtout à encaisser plusieurs visiteurs en même temps.

### Ce que je ferais ensuite

- Mettre un **CDN** devant le VPS, pour rapprocher le site des visiteurs hors d'Amérique du Nord.
- Passer en **HTTPS avec HTTP/2 ou HTTP/3**.
- **Convertir les photos automatiquement** à leur ajout. C'est la limite de ma solution : pour l'instant il faut relancer la commande, sinon une nouvelle image n'apparaît pas.
- Tester le format **AVIF**, encore plus léger.
- Intégrer le **CSS critique** dans le HTML.
- Ajouter un **cache applicatif**, un **index** sur `modeles_files.modeles_id` et une **pagination** quand le catalogue grossira.
- Revoir le **schéma de la base** (vraies clés étrangères, types adaptés).
- Filtrer le HTML affiché avec `|raw`. Ce n'est pas de la performance, mais c'est un risque de sécurité.
- Suivre les Core Web Vitals auprès des vrais visiteurs.
