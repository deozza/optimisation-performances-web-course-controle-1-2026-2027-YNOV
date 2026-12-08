#!/bin/sh
# Génère des versions réduites des images du carousel, au format WebP.
# Les originaux de assets/img/ ne sont pas modifiés.
#
#   assets/img/grand/      image principale : 1280 px max (affichée sur 640 px de haut, x2 pour les écrans haute densité)
#   assets/img/miniature/  miniatures       : 200 px max  (affichées sur 56 px de haut)
#
# Nécessite ImageMagick. Dans le conteneur Docker du projet :
#   docker compose exec -u root optimization-php sh -c 'apt-get update && apt-get install -y imagemagick'
#   docker compose exec optimization-php sh bin/resize-images.sh

set -e
cd "$(dirname "$0")/.."

mkdir -p assets/img/grand assets/img/miniature

for source in assets/img/*.*; do
    # On garde l'extension d'origine dans le nom (photo.JPG -> photo.JPG.webp) :
    # deux originaux de même nom mais d'extensions différentes ne s'écrasent pas
    nom="$(basename "$source").webp"

    # -auto-orient : applique la rotation EXIF éventuelle
    # -resize "NxN>" : réduit pour que le plus grand côté fasse au plus N px, sans jamais agrandir
    # +profile "!icc,*" : supprime les métadonnées inutiles à l'affichage (EXIF, XMP...),
    #                     mais garde le profil de couleurs pour ne pas altérer les teintes
    magick "$source" -auto-orient -resize "1280x1280>" +profile "!icc,*" -quality 75 "assets/img/grand/$nom"
    magick "$source" -auto-orient -resize "200x200>" +profile "!icc,*" -quality 70 "assets/img/miniature/$nom"
done

echo "Images générées : $(ls assets/img/grand | wc -l) grandes, $(ls assets/img/miniature | wc -l) miniatures"
