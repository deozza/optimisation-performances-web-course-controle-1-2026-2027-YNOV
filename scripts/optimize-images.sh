#!/bin/sh
# Génère les versions WebP des photos : app/assets/img (originaux) -> app/public/img/<largeur>/
# Depuis la racine du dépôt :
#   docker run --rm -v "$PWD:/repo" -w /repo debian:stable-slim sh -c \
#     "apt-get update -qq && apt-get install -y -qq imagemagick >/dev/null && sh scripts/optimize-images.sh"
set -eu

SRC=app/assets/img
OUT=app/public/img

# 320 : miniatures ; 640 et 1280 : image principale selon l'écran
for width in 320 640 1280; do
    mkdir -p "$OUT/$width"
done

# Tri inverse : si une photo existe en .JPG et .webp, le .JPG (référencé en base) passe en dernier
find "$SRC" -type f | LC_ALL=C sort -r | while read -r file; do
    name=$(basename "$file")
    name=${name%.*}
    for width in 320 640 1280; do
        # -auto-orient applique la rotation EXIF, "\>" interdit l'agrandissement
        convert "$file" -auto-orient -resize "${width}x>" -strip -quality 75 "$OUT/$width/$name.webp"
    done
done
