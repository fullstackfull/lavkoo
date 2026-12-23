#!/usr/bin/env bash
#
# Throws a staging of start.sh away: its containers, its database, its files and its secrets. Nothing of it can be brought back.
#
#   bash scripts/staging/stop.sh [--state=DIR]
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
STATE="${STAGING_STATE:-$HOME/.lavkoo-staging}"
for argument in "$@"; do
  case "$argument" in
    --state=*) STATE="${argument#*=}" ;;
    *) echo "stop: unknown option $argument" >&2; exit 1 ;;
  esac
done
[ -n "$STATE" ] && [ -f "$STATE/shop.env" ] && [ -f "$STATE/door.users" ] || { echo "stop: \"$STATE\" is not the directory of a staging." >&2; exit 1; }

STAGING_STATE="$(cd "$STATE" && pwd)" docker compose -f "$HERE/compose.yml" --profile after-the-audit down --volumes --remove-orphans
# Only the files start.sh writes, each by its name; rmdir then refuses a directory that holds anything else.
for file in shop.env door.env door.users door-password database.env sanitization-plan.sql outbound-audit.txt; do
  rm -f "${STATE:?}/$file"
done
rmdir "${STATE:?}"
echo "stop: that staging is gone."
