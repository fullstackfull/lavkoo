#!/usr/bin/env bash
# Writes the look of the admin and vendor panels from resources/assets/lavkoo-panels to public/assets/lavkoo-panels. The result is
# committed, so a release installs files and builds nothing. Needs `sass` (npx --yes sass@1.77 answers when none is installed).
# `scripts/build-panels.sh settings catalog` writes only the sheets and scripts of those areas.
set -euo pipefail
cd "$(dirname "$0")/.."
compiler=(npx --yes sass@1.77)
command -v sass >/dev/null && compiler=(sass)
sources=resources/assets/lavkoo-panels
built=public/assets/lavkoo-panels
sheet() { "${compiler[@]}" --quiet --style=compressed --no-source-map "$sources/$1.scss" "$built/css/$1.css"; }
mkdir -p "$built/css/areas" "$built/js/areas"

areas=("$@")
if [ ${#areas[@]} -eq 0 ]; then
    sheet panels
    sheet seller-center
    sheet entry
    cp "$sources"/{panels,motion,charts,forms,side,dashboard,media-guide}.js "$built/js/"
    cp "$sources/media-guide.css" "$built/css/"
    cp resources/assets/seller-center/css/*.css public/assets/seller-center/css/
    cp resources/assets/seller-center/js/sc.js public/assets/seller-center/js/
    for file in "$sources"/areas/*.scss; do areas+=("$(basename "$file" .scss)"); done
fi
for area in "${areas[@]}"; do
    sheet "areas/$area"
    if [ -f "$sources/areas/$area.js" ]; then cp "$sources/areas/$area.js" "$built/js/areas/"; fi
done
