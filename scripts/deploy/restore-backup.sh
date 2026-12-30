#!/usr/bin/env bash
#
# Puts a database back to what a backup made by backup.sh holds, and to nothing else. EVERYTHING WRITTEN SINCE THE BACKUP IS LOST.
#
#   bash restore-backup.sh --backup=/path/to/the/backup/directory --app=/path/to/app --database=<name> [--drop-created-since] [--other-database]
#
# A dump replaces the tables it holds and says nothing about the others, so loading it leaves every table created since the backup standing,
# with rows that point at orders which are gone and without its line in `migrations`: the next deployment would try to create it again. This
# script lists what was created since and stops before changing anything; with --drop-created-since it drops exactly that list, loads the
# dump, and compares the database with what the backup wrote down: every table, view, routine and trigger by name, every migration, and the
# rows of every table as the dump holds them (counted in the dump itself). Rows that were counted in the open shop beside the dump and differ
# from it are named and are no fault.
#
# --database is the name of the database that is REPLACED, written out so that nobody replaces one by accident. It has to be the one the
# application's .env names, unless --other-database is given (a copy for a rehearsal, on the same server).
#
# It needs mysql-defaults.php and database-contents.sh beside it; every database backup carries the three in tools/.

set -euo pipefail
umask 077

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=database-contents.sh
. "$HERE/database-contents.sh"
BACKUP=""
APP="$(pwd)"
DATABASE=""
DROP_CREATED_SINCE=0
OTHER_DATABASE=0
for argument in "$@"; do
  case "$argument" in
    --backup=*) BACKUP="${argument#*=}" ;;
    --app=*) APP="${argument#*=}" ;;
    --database=*) DATABASE="${argument#*=}" ;;
    --drop-created-since) DROP_CREATED_SINCE=1 ;;
    --other-database) OTHER_DATABASE=1 ;;
    -h|--help) sed -n '2,17p' "${BASH_SOURCE[0]}"; exit 0 ;;
    *) echo "restore-backup: unknown option $argument" >&2; exit 2 ;;
  esac
done

fail() { echo "restore-backup: $*" >&2; exit 1; }
[ -n "$DATABASE" ] || { echo "restore-backup: name the database that is to be replaced: --database=<name>." >&2; exit 2; }
[[ "$DATABASE" =~ ^[A-Za-z0-9_$-]{1,64}$ ]] || { echo "restore-backup: --database has characters this script will not pass on." >&2; exit 2; }
command -v mysql >/dev/null 2>&1 || fail "'mysql' is not available."

# Everything that can be known to be wrong with the backup is known before the database is touched.
[ -f "$BACKUP/SHA256SUMS" ] && [ -f "$BACKUP/db.sql.gz" ] || fail "--backup must be a directory made by backup.sh that holds a database dump."
[ -s "$BACKUP/database-contents.txt" ] || fail "this backup does not say what the database held (it was made by an older backup.sh), so what was created since cannot be told apart. Empty the database by hand first (drop every table and view), then load db.sql.gz into it."
( cd "$BACKUP" && sha256sum -c --quiet SHA256SUMS ) || fail "a checksum does not match: the backup is damaged. Nothing was changed."
gzip -t "$BACKUP/db.sql.gz" || fail "db.sql.gz is not a valid gzip file. Nothing was changed."
gunzip -c "$BACKUP/db.sql.gz" | tail -n 3 | grep -q 'Dump completed' || fail "the dump does not end with mysqldump's completion line: it is truncated. Nothing was changed."

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
rows_in_dump "$BACKUP/db.sql.gz" > "$WORK/rows-in-dump.txt" || fail "the rows in the dump could not be counted. Nothing was changed."
if [ -f "$BACKUP/rows-in-dump.txt" ] && ! cmp -s "$BACKUP/rows-in-dump.txt" "$WORK/rows-in-dump.txt"; then
  LC_ALL=C diff "$BACKUP/rows-in-dump.txt" "$WORK/rows-in-dump.txt" | grep '^[<>]' | head -20 >&2 || true
  fail "the dump does not hold the rows it was taken with ('<' is what was written down, '>' what is in it): the backup is damaged. Nothing was changed."
fi
DEFAULTS="$WORK/client.cnf"
FACTS="$(php "$HERE/mysql-defaults.php" --app="$APP" --out="$DEFAULTS")" || fail "could not read the database settings from $APP/.env."
APP_DATABASE="$(printf '%s\n' "$FACTS" | sed -n 's/^DB_DATABASE=//p')"
[ "$DATABASE" = "$APP_DATABASE" ] || [ "$OTHER_DATABASE" = 1 ] || fail "--database is '$DATABASE' and the application's .env names '$APP_DATABASE'. Nothing was changed. If '$DATABASE' is meant, add --other-database."

# A trigger goes with its table, and a migration is a row the dump brings back; everything else outlives a dump that does not name it.
created_since() { LC_ALL=C comm -13 "$BACKUP/database-contents.txt" "$WORK/now.txt" | awk -F'\t' '$1 != "migration" && $1 != "trigger"'; }
quoted() { printf '`%s`' "${1//\`/\`\`}"; }

database_contents "$DEFAULTS" "$DATABASE" > "$WORK/now.txt" || fail "cannot read database '$DATABASE' with the settings in .env. Nothing was changed."
created_since > "$WORK/created-since.txt"

if [ -s "$WORK/created-since.txt" ]; then
  echo "Created in '$DATABASE' since the backup, and not in it:"
  while IFS=$'\t' read -r kind name; do
    rows=""
    [ "$kind" = table ] && rows="  ($(mysql --defaults-extra-file="$DEFAULTS" -N -e "SELECT COUNT(*) FROM $(quoted "$name")" "$DATABASE" 2>/dev/null || echo '?') rows)"
    printf '  %-10s %s%s\n' "$kind" "$name" "$rows"
  done < "$WORK/created-since.txt"
  [ "$DROP_CREATED_SINCE" = 1 ] || fail "a restore has to drop what is listed above, or it would stay behind without the orders and migrations it belongs to. Nothing was changed. Read the list, then run this again with --drop-created-since."

  # One session, because the checks it switches off are the session's: a table of the list may hang on another by a foreign key.
  {
    echo "SET FOREIGN_KEY_CHECKS=0;"
    while IFS=$'\t' read -r kind name; do echo "DROP $kind $(quoted "$name");"; done < "$WORK/created-since.txt"
  } | mysql --defaults-extra-file="$DEFAULTS" --default-character-set=utf8mb4 "$DATABASE" || fail "could not drop what is listed above. Keep the site down; nothing of the backup has been loaded yet."
  echo "Dropped."
fi

echo "Loading the dump into '$DATABASE' ..."
gunzip -c "$BACKUP/db.sql.gz" | mysql --defaults-extra-file="$DEFAULTS" "$DATABASE" || fail "the dump does not load, and '$DATABASE' is now INCOMPLETE. Keep the site down, correct what the message above names and run this again: it starts from the beginning."

database_contents "$DEFAULTS" "$DATABASE" > "$WORK/now.txt" || fail "the dump was loaded and the database could not be read back. Keep the site down."
if ! LC_ALL=C diff "$BACKUP/database-contents.txt" "$WORK/now.txt" > "$WORK/difference.txt"; then
  echo "What the restored database holds is not what the backup wrote down ('<' is the backup, '>' the database):" >&2
  cat "$WORK/difference.txt" >&2
  fail "'$DATABASE' is not in the state of the backup. Keep the site down."
fi
echo "Its $(grep -c "^table" "$WORK/now.txt" || true) tables and $(grep -c "^migration" "$WORK/now.txt" || true) migrations are those of the backup, and there is nothing else in it."

# Each table as the dump holds it, whatever was written into the shop meanwhile.
while IFS=$'\t' read -r table _; do printf 'SELECT COUNT(*) FROM %s;\n' "$(quoted "$table")"; done < "$WORK/rows-in-dump.txt" > "$WORK/count.sql"
: > "$WORK/restored.txt"
[ ! -s "$WORK/count.sql" ] || mysql --defaults-extra-file="$DEFAULTS" --default-character-set=utf8mb4 -N -B "$DATABASE" < "$WORK/count.sql" > "$WORK/restored.txt" || fail "the restored rows could not be counted. Keep the site down."

WRONG=""
while IFS=$'\t' read -r table held actual; do
  [ "$held" = "$actual" ] && continue
  printf '  DIFFERS %-28s %s in the dump, restored %s\n' "$table" "$held" "${actual:-missing}"
  WRONG+=" $table"
done < <(paste "$WORK/rows-in-dump.txt" "$WORK/restored.txt")

while IFS=$'\t' read -r table counted; do
  printf '  EMPTY   %-28s %s when the backup was taken, none in the dump\n' "$table" "$counted"
  WRONG+=" $table"
done < <(emptied_in_dump "$WORK/rows-in-dump.txt" "$BACKUP/row-counts.txt")

while IFS=$'\t' read -r table counted; do
  held="$(LC_ALL=C awk -F'\t' -v table="$table" '$1 == table { print $2 }' "$WORK/rows-in-dump.txt")"
  if [ -n "$held" ]; then
    # Its rows were compared above; what is left to say is how far the open shop had moved on.
    if [[ " $WRONG " == *" $table "* ]]; then continue; fi
    if [ "$held" = "$counted" ]; then printf '  ok      %-28s %s\n' "$table" "$held"
    else printf '  ok      %-28s %s as in the dump; %s were counted beside it: the shop was open\n' "$table" "$held" "$counted"; fi
    continue
  fi
  if [ "$table" = "(tables in the database)" ]; then
    actual="$(mysql --defaults-extra-file="$DEFAULTS" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DATABASE'")"
  else
    actual="$(mysql --defaults-extra-file="$DEFAULTS" -N -e "SELECT COUNT(*) FROM $(quoted "$table")" "$DATABASE" 2>/dev/null || echo missing)"
  fi
  if [ "$actual" = "$counted" ]; then
    printf '  ok      %-28s %s\n' "$table" "$actual"
  else
    printf '  DIFFERS %-28s backup time %s, restored %s\n' "$table" "$counted" "$actual"
    WRONG+=" $table"
  fi
done < "$BACKUP/row-counts.txt"

[ -z "$WRONG" ] || fail "'$DATABASE' does not hold the rows of the backup:$WRONG. The lines above say what differs. Keep the site down."
echo "The $(wc -l < "$WORK/rows-in-dump.txt" | tr -d ' ') tables of the dump hold as many rows as in it."
echo "'$DATABASE' is in the state of the backup."
