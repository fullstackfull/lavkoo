#!/usr/bin/env bash
# Writes the look of the admin and vendor panels from resources/assets/lavkoo-panels to public/assets/lavkoo-panels. The result is
# committed, so a release installs files and builds nothing. Needs `sass` (npx --yes sass@1.77 answers when none is installed).
set -euo pipefail
cd "$(dirname "$0")/.."
compiler=(npx --yes sass@1.77)
command -v sass >/dev/null && compiler=(sass)
"${compiler[@]}" --quiet --style=compressed --no-source-map resources/assets/lavkoo-panels/panels.scss public/assets/lavkoo-panels/css/panels.css
"${compiler[@]}" --quiet --style=compressed --no-source-map resources/assets/lavkoo-panels/seller-center.scss public/assets/lavkoo-panels/css/seller-center.css
"${compiler[@]}" --quiet --style=compressed --no-source-map resources/assets/lavkoo-panels/entry.scss public/assets/lavkoo-panels/css/entry.css
cp resources/assets/lavkoo-panels/{panels,motion,charts,side,dashboard,media-guide}.js public/assets/lavkoo-panels/js/
cp resources/assets/lavkoo-panels/media-guide.css public/assets/lavkoo-panels/css/
cp resources/assets/seller-center/css/*.css public/assets/seller-center/css/
cp resources/assets/seller-center/js/sc.js public/assets/seller-center/js/
