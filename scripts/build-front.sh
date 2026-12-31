#!/usr/bin/env bash
# Writes the small sheets and scripts of the older front end from their sources, see scripts/front/build.cjs. The result is committed, so a release builds nothing.
# Run it after a change to a sheet or a script of public/assets/front-end; after new pages, run scripts/front/measure-first.js before it.
set -euo pipefail
cd "$(dirname "$0")/.."
export FRONT_TOOLS="${FRONT_TOOLS:-$(mktemp -d)}"
[ -d "$FRONT_TOOLS/node_modules/purgecss" ] || npm install --silent --no-audit --no-fund --prefix "$FRONT_TOOLS" purgecss@6.0.0 postcss@8.4.38 esbuild@0.21.5
node scripts/front/build.cjs
