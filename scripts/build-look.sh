#!/usr/bin/env bash
# Writes the look of the shop and of Theme Studio from resources/assets/lavkoo to public/assets/lavkoo. The result is committed, so a
# release installs files and builds nothing. Needs `sass` (npx --yes sass@1.77 answers when none is installed).
set -euo pipefail
cd "$(dirname "$0")/.."
compiler=(npx --yes sass@1.77)
command -v sass >/dev/null && compiler=(sass)
"${compiler[@]}" --quiet --style=compressed --no-source-map resources/assets/lavkoo/signature.scss public/assets/lavkoo/css/signature.css
cp resources/assets/lavkoo/{signature,builder,media,workshop,studio,playground}.js public/assets/lavkoo/js/
cp resources/assets/lavkoo/{builder,studio}.css public/assets/lavkoo/css/
