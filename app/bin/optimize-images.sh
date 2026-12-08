#!/usr/bin/env bash
# Génère les variantes WebP (-1200, -600, -thumb) depuis app/assets/img
set -euo pipefail

IN="${1:-assets/img}"
OUT="${2:-assets/img/opt}"

if command -v magick >/dev/null 2>&1; then IM="magick"; elif command -v convert >/dev/null 2>&1; then IM="convert"; else
  echo "ImageMagick introuvable (apt-get install -y imagemagick)" >&2; exit 1
fi

mkdir -p "$OUT"
find "$IN" -maxdepth 1 -type f \( -iname '*.jpg' -o -iname '*.jpeg' -o -iname '*.png' -o -iname '*.webp' \) -print0 |
while IFS= read -r -d '' f; do
  b="$(basename "${f%.*}")"
  "$IM" "${f}[0]" -auto-orient -resize '1200x>' -strip -quality 75 "$OUT/${b}-1200.webp"
  "$IM" "${f}[0]" -auto-orient -resize '600x>'  -strip -quality 75 "$OUT/${b}-600.webp"
  "$IM" "${f}[0]" -auto-orient -resize 'x112>'  -strip -quality 70 "$OUT/${b}-thumb.webp"
  echo "ok  $b"
done
