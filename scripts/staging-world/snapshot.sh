#!/usr/bin/env bash
# Keeps the database and the uploads of the world as they are now: snapshot.sh [NAME]. `reset.sh [NAME]` brings them back.
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/lib.sh"
name="${1:-clean}"
[[ "$name" =~ ^[A-Za-z0-9][A-Za-z0-9._-]*$ ]] || stop 'a snapshot is named with letters, digits, points and hyphens.'
kept="$SNAPSHOT/$name.world"
mkdir -p "$kept/files"
"$HERE/down.sh" workers
mariadb-dump --single-transaction --quick --no-autocommit --extended-insert --skip-comments --triggers --routines "$DATABASE" | zstd -q -f -3 -T0 -o "$kept/database.new.zst"
rsync -a --delete "$HOME_OF_WORLD/storage/app/" "$kept/files/"
mv -f "$kept/database.new.zst" "$kept/database.sql.zst"
"$HERE/work.sh"
du -sh "$kept" | sed 's/^/world: kept /'
