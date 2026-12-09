# Optimisation des performances de la page /carousel

SEDDAK Bouziane - M2 Full Stack - 09/12/2026

## 1. Introduction : pourquoi la performance est importante

Une page lente fait fuir les visiteurs avant qu'ils voient le contenu, surtout sur mobile. Pour une boutique, moins de visiteurs signifie moins de ventes, ce que constate le mainteneur depuis la réécriture du site. La performance joue aussi sur le référencement, car Google tient compte des Core Web Vitals (LCP, INP, CLS). Enfin, le serveur est petit (2 cœurs, 2 Go de RAM) : chaque traitement inutile limite le nombre de visiteurs servis en même temps.

## 2. Hypothèses : ce qui ne va pas

1. **Images beaucoup trop lourdes.** Les originaux pèsent environ 900 Mo (230 fichiers, jusqu'à 18 Mo et 6000 x 4000 px) et servent aussi pour des miniatures de 56 px de haut.
2. **Tout est chargé d'un coup.** Les 121 images de la page sont demandées dès l'ouverture, même celles tout en bas.
3. **Trop de requêtes SQL.** Le contrôleur interroge la base dans des boucles (problème N+1).
4. **AssetMapper parcourt les photos.** Elles sont dans `assets/`, dossier destiné aux fichiers à compiler.
5. **Aucun cache.** La page est recalculée à chaque visite (`Cache-Control: no-cache`).
6. **Environnement de développement.** `APP_ENV=dev` et serveur `php -S`, sans compression.
7. **Distance.** Le serveur est au Canada, ce qui ajoute de la latence aux visiteurs éloignés.

## 3. Tests et mesures

### Outils

- `curl` : temps de réponse (TTFB), taille et en-têtes HTTP.
- Profiler Symfony : nombre et durée des requêtes SQL.
- Analyse du HTML et des fichiers : nombre et poids des images.
- Lighthouse et l'onglet Réseau du navigateur sont adaptés pour mesurer ensuite le LCP et le CLS. Ces deux valeurs ne figurent pas dans ce document.

### Conditions

Mesures en local avec Docker Desktop sous Windows. Sauf mention contraire : `APP_ENV=dev` et serveur `php -S`, comme dans le README.

### Mesures avant correction

| Mesure | Valeur | Hypothèse confirmée |
|---|---|---|
| Premier chargement (TTFB) | 107 s | 4, 6 |
| Chargements suivants (TTFB) | 10,6 à 14,8 s | 4, 6 |
| Requêtes SQL | 164 (310 ms) | 3 |
| Images dans la page | 121 | 2 |
| Poids des images de la page | environ 703 Mo | 1 |
| Une image servie | 1,87 Mo en 14,3 s | 1, 4 |
| En-tête de cache de la page | `no-cache, private` | 5 |

Le SQL ne représente qu'une petite partie du temps : les images et leur traitement sont le problème principal. L'hypothèse 7 n'a pas pu être mesurée en local.

## 4. Solutions mises en place

### Images

- Script `scripts/optimize-images.sh` : conversion en WebP (qualité 75) en trois largeurs (320, 640, 1280 px), avec rotation EXIF et suppression des métadonnées.
- Versions optimisées servies directement depuis `public/img`.
- `srcset` et `sizes` pour que le navigateur choisisse la bonne taille.
- `loading="lazy"` sur toutes les images sauf la première, qui reçoit `fetchpriority="high"`.
- `width`, `height` et hauteur fixe pour éviter les décalages de mise en page.

### Base de données

- Nouveau `CarouselRepository` : 3 requêtes au lieu de 164, quel que soit le nombre de sections. L'ordre d'affichage d'origine est conservé.
- Seules les colonnes utiles sont lues.

### Cache

- Cache applicatif Symfony d'une heure : 0 requête SQL tant qu'il est valide. En contrepartie, une modification en base apparaît au plus tard une heure après.
- Cache HTTP : `public, max-age=300` et `ETag`, avec réponse 304 si la page n'a pas changé.

### Configuration

- Photos originales exclues d'AssetMapper.
- `public/.htaccess` pour Apache : compression, cache d'un an pour les images et les assets, correction de l'`ETag` suffixé `-gzip` qui empêchait la réponse 304.

### Page

Ajout de `meta viewport`, `meta description`, `lang="fr"`, textes alternatifs et affichage en colonne sur petit écran.

## 5. Conclusion

### Nouvelles mesures (mêmes conditions qu'avant)

| Mesure | Avant | Après |
|---|---|---|
| TTFB après le premier chargement | 10,6 à 14,8 s | 5,6 à 6,0 s |
| Requêtes SQL, cache vide | 164 | 3 |
| Requêtes SQL, cache rempli | 164 | 0 |
| Poids des 121 images, écran standard | environ 703 Mo | environ 1,5 Mo |
| Poids des 121 images, grand écran ou haute densité | environ 703 Mo | environ 2,5 Mo |
| Une image principale | 1,87 Mo en 14,3 s | 35 Ko en 0,04 s |

Les poids sont calculés à partir des fichiers. Avec le chargement différé, le navigateur n'en télécharge qu'une partie à l'ouverture.

### Mode production sous Apache (après correction uniquement)

| Mesure | Valeur |
|---|---|
| HTML transféré | 6,9 Ko compressé (83 Ko sans compression) |
| CSS transféré | 2 Ko |
| Revalidation | 304, 0 octet |
| TTFB, code lu depuis le dossier Windows partagé | environ 8 s |
| TTFB, code copié dans le conteneur | environ 0,02 s |

Les deux dernières lignes montrent que la lenteur restante en local vient du partage de fichiers entre Windows et Docker, qui n'existe pas sur un serveur Linux. La valeur de 0,02 s n'est pas une mesure du VPS et n'a pas d'équivalent « avant ».

### Pour aller plus loin

- Déployer en production : `APP_ENV=prod`, `composer install --no-dev --optimize-autoloader`, `tailwind:build --minify`, `asset-map:compile`.
- Vérifier qu'OPcache est activé et l'ajuster, et installer l'extension `intl`.
- Utiliser Apache ou Nginx avec PHP-FPM, en HTTP/2 ou HTTP/3.
- Placer un CDN devant le site pour rapprocher les images des visiteurs.
- Proposer le format AVIF.
- Générer automatiquement les versions optimisées à l'ajout d'une photo (aujourd'hui, il faut relancer le script).
- Paginer ou charger les sections au défilement.
- Ajouter des clés étrangères et un index sur `modeles_files.modeles_id` si les données grossissent.
- Sortir les photos originales du dépôt Git.
