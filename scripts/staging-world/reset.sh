#!/usr/bin/env bash
# Brings the world back to a snapshot: reset.sh [NAME]. The sessions, the queues and what the outside received are emptied with it.
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/lib.sh"
kept="$SNAPSHOT/${1:-clean}.world"; began=$SECONDS
[ -s "$kept/database.sql.zst" ] || stop "there is no snapshot '${1:-clean}'."
mkdir -p "$HOME_OF_WORLD"/{run,outside,storage/app}
"$HERE/down.sh" workers
halt fpm
mariadb -e "DROP DATABASE IF EXISTS \`$DATABASE\`; CREATE DATABASE \`$DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
{ echo 'SET foreign_key_checks=0, unique_checks=0, autocommit=0;'; zstd -dcq "$kept/database.sql.zst"; echo 'COMMIT;'; } | mariadb "$DATABASE"
rsync -a --delete "$kept/files/" "$HOME_OF_WORLD/storage/app/"
is_up redis && redis-cli -p "$REDIS_PORT" flushall >/dev/null
find "${HOME_OF_WORLD:?}/outside" -mindepth 2 -type f -name '*.json' -delete
find "${HOME_OF_WORLD:?}/outside" -mindepth 2 -type f -name '*.eml' -delete
"$HERE/up.sh"
echo "world: back at '${1:-clean}' in $((SECONDS - began)) seconds"
