#!/usr/bin/env bash
# Genere les versions web des photos du carousel (necessite ImageMagick 7)
# usage : bin/optimize-images.sh   (depuis le dossier app/)
set -e

SRC=assets/img
OUT=assets/img/carousel

mkdir -p "$OUT"

for f in "$SRC"/*.*; do
    name=$(basename "$f")
    name="${name%.*}"

    # deja fait, on passe
    [ -f "$OUT/$name-thumb.webp" ] && continue

    echo "$name"
    # grande image du carousel, 2 largeurs pour le srcset
    magick "$f" -auto-orient -strip -resize '1600x>' -quality 75 "$OUT/$name-1600.webp"
    magick "$f" -auto-orient -strip -resize '800x>' -quality 75 "$OUT/$name-800.webp"
    # miniature (56px de haut a l'ecran, x2 pour les ecrans retina)
    magick "$f" -auto-orient -strip -resize 'x112>' -quality 70 "$OUT/$name-thumb.webp"
done
