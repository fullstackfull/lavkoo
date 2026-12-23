#!/usr/bin/env bash
#
# Writes the structure of the application's database, and nothing that is in it: the tables, without one row.
#
#   bash export-structure.sh --app=/path/to/app --out=/dir/outside/the/web/root/structure.sql
#
# It needs mysql-defaults.php beside it. The tests of the store can then be run over the real tables (docs/gcc/tools/run-packs-over-a-structure.sh).
# It only reads. It leaves out the views, routines, triggers and events, whose definitions name the accounts of the server, and the counter
# of each table, which says how many orders the store has had. The comments and the default values of columns are part of a structure and
# stay in it: read the file once before it leaves the server.
#
# Running it on the live server is a step the owner has to approve first (docs/gcc/DECISIONS.md, A1-02).

set -Eeuo pipefail
umask 077
trap 'echo "export-structure: stopped unexpectedly at line $LINENO (status $?)." >&2' ERR

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP="$(pwd)"
OUT=""
for argument in "$@"; do
  case "$argument" in
    --app=*) APP="${argument#*=}" ;;
    --out=*) OUT="${argument#*=}" ;;
    -h|--help) sed -n '2,12p' "${BASH_SOURCE[0]}"; exit 0 ;;
    *) echo "export-structure: unknown option $argument" >&2; exit 2 ;;
  esac
done

fail() { echo "export-structure: $*" >&2; exit 1; }
APP="$(cd "$APP" 2>/dev/null && pwd -P)" || fail "--app is not a directory."
[ -f "$APP/artisan" ] && [ -f "$APP/.env" ] || fail "$APP does not look like the application (no artisan and .env)."
[ -n "$OUT" ] || fail "--out has to name the file to write."
[ ! -e "$OUT" ] || fail "$OUT already exists; name a new file."
FOLDER="$(cd "$(dirname "$OUT")" 2>/dev/null && pwd -P)" || fail "the directory of --out does not exist."
case "$FOLDER/" in "$APP"/*) fail "--out is inside the application tree, which may be served to the web." ;; esac
for tool in php mysql mysqldump; do command -v "$tool" >/dev/null 2>&1 || fail "'$tool' is not available on this server."; done

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
FACTS="$(php "$HERE/mysql-defaults.php" --app="$APP" --out="$WORK/client.cnf")" || fail "could not read the database settings from $APP/.env."
DB_NAME="$(printf '%s\n' "$FACTS" | sed -n 's/^DB_DATABASE=//p')"

mysql --defaults-extra-file="$WORK/client.cnf" -N -r -e "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name" "$DB_NAME" > "$WORK/tables" \
  || fail "cannot read which tables database '$DB_NAME' holds."
mapfile -t TABLES < "$WORK/tables"
[ "${#TABLES[@]}" -gt 0 ] || fail "database '$DB_NAME' holds no table."

OPTIONS=(--defaults-extra-file="$WORK/client.cnf" --no-data --skip-triggers --skip-lock-tables --default-character-set=utf8mb4)
HELP="$(mysqldump --help 2>/dev/null || true)"
[[ "$HELP" == *--no-tablespaces* ]] && OPTIONS+=(--no-tablespaces)
[[ "$HELP" == *--column-statistics* ]] && OPTIONS+=(--column-statistics=0)
[[ "$HELP" == *--set-gtid-purged* ]] && OPTIONS+=(--set-gtid-purged=OFF)
mysqldump "${OPTIONS[@]}" "$DB_NAME" "${TABLES[@]}" > "$WORK/dump.sql" || fail "the export failed."
[[ "$(tail -n 3 "$WORK/dump.sql")" == *"Dump completed"* ]] || fail "the export does not end with mysqldump's completion line: it is truncated."
sed -E 's/^(\).*) AUTO_INCREMENT=[0-9]+/\1/; /^-- Host: /d' "$WORK/dump.sql" > "$WORK/structure.sql"

grep -qiE '^(INSERT|REPLACE) ' "$WORK/structure.sql" && fail "the export holds rows, so nothing was written."
WRITTEN="$(grep -cE '^CREATE TABLE ' "$WORK/structure.sql" || true)"
[ "$WRITTEN" = "${#TABLES[@]}" ] || fail "the database has ${#TABLES[@]} tables and the export $WRITTEN, so nothing was written."
cp "$WORK/structure.sql" "$OUT"
chmod 600 "$OUT"
echo "The structure of $WRITTEN tables is in $OUT, without a row."
