# Analyse des performances – page /carousel

Bonefons Alexandre · M2 Fullstack · 8 décembre 2026

## Introduction

Les performances d'une application sont importantes parce qu'elles jouent sur toute l'expérience utilisateur : une page qui charge vite permet de faire plus de choses en moins de temps, et surtout donne envie de rester. À l'inverse, un visiteur qui attend plusieurs secondes devant une page blanche repart, et ne revient pas.

C'est exactement le problème ici. Depuis la refonte du site, le propriétaire n'a presque plus de visiteurs, ce qui fait baisser le chiffre d'affaires de sa boutique. La vitesse compte aussi pour le référencement : Google prend en compte les Core Web Vitals (LCP, CLS, INP) dans son classement, donc un site lent est aussi un site moins visible.

Le contexte technique : une application Symfony 7 avec Tailwind et une base PostgreSQL, le tout hébergé sur un seul VPS (2 cœurs, 2 Go de RAM) situé au Canada, alors que le site est en français et vise plutôt des clients en France. Je me concentre sur la page `/carousel`.

### Méthode

J'ai commencé l'analyse seul, en ouvrant la page avec l'inspecteur du navigateur et Lighthouse, et j'ai formulé mes premières hypothèses. Ensuite, j'ai demandé à Claude de confirmer ces hypothèses et de compléter l'analyse, notamment sur la lecture du code et le comptage des requêtes SQL, puis de m'aider à mettre en place les corrections.

## Hypothèses

J'ai formulé mes hypothèses sans regarder le code, uniquement en ouvrant la page et l'inspecteur du navigateur, comme le ferait quelqu'un qui découvre le site. Ma première hypothèse, c'est que les images ne sont pas optimisées, ni au niveau du format ni au niveau de la taille : la page est presque uniquement composée de photos de guitares, et elles mettent un temps fou à s'afficher.

Vu de l'extérieur, le site a très peu de contenu (une vingtaine de guitares), donc je pensais qu'il y avait peu de chances que des requêtes complexes bloquent l'affichage. C'est seulement après, en allant voir le code, que j'ai découvert que je me trompais en partie (voir plus bas).

D'autres pistes possibles, à vérifier :

- l'absence de lazy loading et de preload sur les images ;
- le serveur utilisé (`php -S`, le serveur intégré de PHP, qui n'est pas fait pour la production) ;
- l'éloignement du serveur, au Canada, par rapport aux visiteurs français, sans CDN pour rapprocher les fichiers.

## Tests et mesures

### Outils utilisés

- les DevTools de Chrome (onglets Éléments et Network) pour inspecter les images et les requêtes ;
- Lighthouse pour les scores et les Core Web Vitals ;
- le Symfony Profiler pour compter les requêtes SQL ;
- `curl` pour mesurer le temps de réponse du serveur et le poids total des images.

### Inspection d'une image

J'ai commencé par inspecter une image du site. Elle est beaucoup trop grande à l'origine pour être affichée en tout petit : les miniatures font 56 px de haut, mais le navigateur télécharge le fichier en taille réelle. Cette image pèse 1,9 Mo à elle seule, ce qui est énorme, et elle est en JPG. Certaines images du dossier montent même jusqu'à 18 Mo.

Il n'y a ni preload, ni lazy loading, ni `width` / `height` sur les balises `<img>`. Il n'y a pas non plus de CDN, alors qu'il serait utile ici : le contenu ne change pas souvent, donc il pourrait être mis en cache au plus près des visiteurs.

Et on voit que les images ne sont pas mises en cache, ce qui veut dire qu'au refresh, ça va agir comme si c'était la première fois qu'on venait, donc un refresh très long. Lighthouse le confirme d'ailleurs avec l'alerte « Use efficient cache lifetimes ».

### Mesures

Pour mesurer dans des conditions proches de la prod (je n'ai pas accès au vrai site), j'ai passé l'application en environnement `prod` :

```bash
docker compose exec optimization-php composer dump-env prod
docker compose exec optimization-php php bin/console tailwind:build --minify
docker compose exec optimization-php php bin/console asset-map:compile
docker compose exec optimization-php php bin/console cache:clear
docker compose exec optimization-php php -S 0.0.0.0:8000 -t public/
```

J'ai lancé Lighthouse dans Chrome en navigation privée, pour éviter que les extensions faussent la note.

![Rapport Lighthouse mobile de la page /carousel](docs/lighthouse-avant-mobile.png)

*Lighthouse en mobile : 51/100, LCP de 246,6 s.*

![Rapport Lighthouse desktop de la page /carousel](docs/lighthouse-avant-desktop.png)

*Lighthouse en desktop : 75/100, LCP de 32,4 s.*

En plus de Lighthouse, j'ai relevé avec les DevTools, le Symfony Profiler et `curl` : 121 images chargées pour environ 720 Mo, 164 requêtes SQL pour une seule page (seulement 4 requêtes différentes), et un temps de réponse du HTML d'environ 120 ms en local.

Le score desktop de 75 est trompeur. Le texte en haut de page s'affiche vite, donc le FCP est bon, mais le LCP de 32 s (et plus de 4 minutes en mobile) montre que la grande image principale arrive beaucoup trop tard. Google recommande un LCP sous 2,5 s.

Le chiffre qui m'a le plus surpris, c'est le nombre de requêtes SQL. Le contrôleur fait une requête pour chaque guitare, puis une autre pour chaque image : c'est un problème N+1. En local, ça passe vite (40 ms au total), mais sur un VPS à 2 cœurs, ça charge la base à chaque visite pour rien.

En local, les 736 Mo se chargent en quelques secondes. Pour un vrai visiteur en 4G (environ 20 Mb/s), il faudrait à peu près 5 minutes, sans compter la latence entre la France et le Canada. Les logs montrent aussi que `php -S` sert les images une par une, sans aucun parallélisme.

### Ce que j'ai trouvé dans le code

Après les mesures, je suis allé voir le code pour comprendre d'où venaient les 164 requêtes. Le problème est dans `src/Controller/CarouselController.php` :

```php
$galaxies = $galaxyRepository->findAll();              // 1 requête

foreach ($galaxies as $galaxy) {
    $modele = $modelesRepository->find($galaxy->getModele());   // 1 requête par guitare
    $modelesFiles = $modelesFilesRepository->findBy([
        'modeles_id' => $modele->getId()                         // 1 requête par guitare
    ]);

    foreach ($modelesFiles as $modelesFile) {
        $file = $directusFilesRepository->find(
            $modelesFile->getDirectusFilesId()                   // 1 requête par image
        );
        $files[] = $file;
    }
}
```

Pour chaque guitare, le contrôleur refait deux requêtes, puis une requête de plus pour chaque image. Les entités n'ont aucune relation Doctrine entre elles (les clés étrangères sont de simples `string`), donc impossible de tout récupérer en une seule fois. Et dans la base, il n'y a aucun index sur `modeles_files.modeles_id`, la colonne utilisée pour la recherche.

Côté template, `templates/carousel/index.html.twig` explique le poids des images :

```twig
<img src="{{ asset('img/' ~ item.files[0].filename_disk) }}" class="w-full h-[640px] object-cover">

{% for file in item.files %}
    {% if loop.index0 != 0 %}
        <img src="{{ asset('img/' ~ file.filename_disk) }}" class="w-full max-h-14 object-cover">
    {% endif %}
{% endfor %}
```

Toutes les images, y compris les miniatures affichées en 56 px de haut, pointent vers le fichier original. Il n'y a ni `loading="lazy"`, ni `width` / `height`, ni `srcset`. Le dossier `assets/img` pèse 918 Mo au total, avec des JPG qui vont jusqu'à 18 Mo.

## Solutions

Pour améliorer le site sans tout réécrire, je commence par ce qui a le plus d'impact : les images.

1. **Compresser et redimensionner les images.** Avec ImageMagick, on peut convertir toutes les images en WebP. Je garde WebP et pas SVG, parce que ce sont des photos réalistes de guitares : le SVG n'est adapté qu'aux logos et aux illustrations vectorielles. Je génère aussi une petite version pour les miniatures, pour ne plus télécharger 2 Mo afin d'afficher 56 px.
2. **Ajouter le lazy loading.** Avec `loading="lazy"` sur les images qui ne sont pas visibles au chargement, le navigateur ne télécharge que ce qui est à l'écran. La première image garde un chargement normal, avec `fetchpriority="high"` pour améliorer le LCP.
3. **Indiquer `width` et `height`** sur les images, pour que la page ne saute pas pendant le chargement (CLS).
4. **Corriger le N+1 SQL.** Remplacer les boucles de `find()` du contrôleur par une seule requête avec des jointures, et ajouter un index sur `modeles_files.modeles_id`.
5. **Passer en environnement de prod** (cache Symfony, assets compilés) et utiliser Apache plutôt que `php -S`, qui ne sert qu'une requête à la fois.

Pour le cache, la solution est d'utiliser Apache comme serveur, comme vu en cours, à la place de `php -S`. Apache gère le cache des fichiers statiques par défaut (en-têtes `ETag` et `Last-Modified`, réponses 304), et avec `mod_expires` on peut demander au navigateur de garder les images pendant un an. C'est sans risque ici, parce que l'AssetMapper ajoute un hash dans le nom de chaque fichier : si une image change, son URL change aussi.

### Ce que j'ai fait pour les images

J'ai converti toutes les images en WebP avec ImageMagick, en trois largeurs : 160 px pour les miniatures, 800 et 1280 px pour la grande image (le navigateur choisit selon l'écran grâce au `srcset`). Les originaux ne sont pas modifiés. Commande lancée depuis le dossier `app/` :

```bash
mkdir -p assets/images
for f in assets/img/*; do
  n=$(basename "${f%.*}")
  for w in 160 800 1280; do
    magick "$f" -auto-orient -strip -resize "${w}x>" -quality 60 "assets/images/$n-$w.webp"
  done
done
```

- `-auto-orient` applique la rotation des photos prises au téléphone ;
- `-strip` supprime les métadonnées (EXIF, GPS) ;
- `${w}x>` réduit à la largeur voulue sans jamais agrandir une petite image.

Le dossier passe de 918 Mo à 18 Mo. Ensuite, dans le template, chaque image pointe vers sa version WebP, avec `loading="lazy"` (sauf la première, en `fetchpriority="high"`), `width` / `height` lus en base et un `alt`. J'ai aussi exclu `assets/img` de l'AssetMapper, pour que les originaux ne soient plus copiés dans `public/assets` au build.

Résultat : le poids des images de la page passe de 736 Mo à 1,7 Mo, pour les mêmes 121 images.

Au premier essai, j'avais généré les miniatures en 320 px avec une qualité de 72. Lighthouse signalait encore « Improve image delivery » : les miniatures, affichées sur 56 px de haut, restaient trop grandes, et la compression pouvait être plus forte. Je les ai donc refaites en 160 px avec une qualité de 60.

### Ce que j'ai fait pour les requêtes SQL

J'ai remplacé les boucles du contrôleur par une seule requête, dans une nouvelle méthode `findCarouselItems()` du `GalaxyRepository`. Comme les entités n'ont pas de relation Doctrine, j'ai fait les jointures à la main avec `JOIN ... WITH` :

```php
$this->createQueryBuilder('g')
    ->select('g.id', 'g.title', 'g.description', 'f.filename_disk', 'f.width', 'f.height')
    ->leftJoin(ModelesFiles::class, 'mf', 'WITH', 'mf.modeles_id = g.modele')
    ->leftJoin(DirectusFiles::class, 'f', 'WITH', 'f.id = mf.directus_files_id')
    ->orderBy('g.sort', 'ASC')
    ->getQuery()
    ->getArrayResult();
```

Les lignes sont ensuite regroupées par guitare en PHP, et le contrôleur ne fait plus qu'appeler cette méthode. Au passage, j'ai trié les guitares par la colonne `sort` (l'ordre choisi dans le back-office) : avant, elles sortaient dans l'ordre où elles étaient stockées en base, sans tri. J'ai aussi ajouté une migration qui crée un index sur `modeles_files.modeles_id` et `modeles_files.directus_files_id`, les colonnes utilisées dans les jointures.

Résultat : on passe de 164 requêtes SQL à une seule par affichage de la page.

## Conclusion

Après les corrections sur les images et les requêtes SQL, j'ai relancé Lighthouse dans les mêmes conditions (prod, navigation privée). Le score passe de 51 à 99 en mobile et de 75 à 100 en desktop. Le LCP mobile tombe de 246,6 s à 2,0 s, sous le seuil de 2,5 s recommandé par Google, et la page ne pèse plus que 648 Ko au lieu d'environ 720 Mo.

![Rapport Lighthouse mobile après les corrections](docs/lighthouse-apres-mobile.png)

*Après, en mobile : 99/100, LCP de 2,0 s, 648 Ko.*

![Rapport Lighthouse desktop après les corrections](docs/lighthouse-apres-desktop.png)

*Après, en desktop : 100/100, LCP de 0,4 s, 581 Ko.*

Ce qui a le plus joué, ce sont les images : elles représentaient presque tout le poids de la page. Le lazy loading fait aussi qu'au premier affichage, le navigateur ne charge que les images visibles à l'écran.

Pour aller plus loin, plus tard :

- mettre un CDN devant le site (Cloudflare par exemple) pour servir les images depuis l'Europe ;
- déplacer le serveur plus près des clients, en France ou en Europe ;
- ajouter un cache HTTP sur la page elle-même, puisque le contenu change rarement ;
- automatiser la conversion des images à l'upload, pour que le problème ne revienne pas.
