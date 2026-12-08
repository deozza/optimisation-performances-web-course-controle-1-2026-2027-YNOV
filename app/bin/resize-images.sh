#!/bin/sh
# Génère des versions WebP réduites des images (originaux inchangés) :
#   assets/img/grand/      1280 px max (image principale)
#   assets/img/miniature/  200 px max  (miniatures)
#
# Nécessite ImageMagick :
#   docker compose exec -u root optimization-php sh -c 'apt-get update && apt-get install -y imagemagick'
#   docker compose exec optimization-php sh bin/resize-images.sh

set -e
cd "$(dirname "$0")/.."

mkdir -p assets/img/grand assets/img/miniature

for source in assets/img/*.*; do
    # photo.JPG -> photo.JPG.webp (évite les collisions entre extensions)
    nom="$(basename "$source").webp"

    # ">" : réduit sans jamais agrandir ; +profile : retire les métadonnées, garde le profil couleur
    magick "$source" -auto-orient -resize "1280x1280>" +profile "!icc,*" -quality 75 "assets/img/grand/$nom"
    magick "$source" -auto-orient -resize "200x200>" +profile "!icc,*" -quality 70 "assets/img/miniature/$nom"
done

echo "Images générées : $(ls assets/img/grand | wc -l) grandes, $(ls assets/img/miniature | wc -l) miniatures"
