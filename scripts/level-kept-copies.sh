#!/usr/bin/env bash
# resources/assets keeps a copy of many files that are served from public/assets (everything but the look, which is built the other way round by
# build-panels.sh and build-look.sh). Nothing builds from these copies, so a change is made in the served file; this brings the copies level with it.
set -euo pipefail
cd "$(dirname "$0")/.."
git ls-files resources/assets | grep -v '^resources/assets/lavkoo' | while IFS= read -r copy; do
    served="public/${copy#resources/}"
    if [ -f "$served" ] && ! cmp -s "$copy" "$served"; then cp "$served" "$copy"; echo "$copy"; fi
done
