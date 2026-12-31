#!/usr/bin/env bash
# Writes the look of the shop and of Theme Studio from resources/assets/lavkoo to public/assets/lavkoo. The result is committed, so a
# release installs files and builds nothing. Needs `sass` (npx --yes sass@1.77 answers when none is installed).
# `scripts/build-look.sh product browse` writes only the sheets and scripts of those areas.
set -euo pipefail
cd "$(dirname "$0")/.."
compiler=(npx --yes sass@1.77)
command -v sass >/dev/null && compiler=(sass)
sources=resources/assets/lavkoo
built=public/assets/lavkoo
sheet() { "${compiler[@]}" --quiet --style=compressed --no-source-map "$sources/$1.scss" "$built/css/$1.css"; }
mkdir -p "$built/css/areas" "$built/js/areas"

areas=("$@")
if [ ${#areas[@]} -eq 0 ]; then
    sheet signature
    cp "$sources"/{signature,on-demand,messages,builder,media,workshop,studio,playground}.js "$built/js/"
    cp "$sources"/{builder,studio}.css "$built/css/"
    for file in "$sources"/areas/*.scss; do areas+=("$(basename "$file" .scss)"); done
fi
for area in "${areas[@]}"; do
    sheet "areas/$area"
    if [ -f "$sources/areas/$area.js" ]; then cp "$sources/areas/$area.js" "$built/js/areas/"; fi
done
