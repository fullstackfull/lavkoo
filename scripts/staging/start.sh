#!/usr/bin/env bash
#
# Builds a staging shop from this checkout and opens it behind a password, on any machine with Docker. Its data is invented.
#
#   bash scripts/staging/start.sh --shop-database=FILE.sql[.gz] [--without-gateways] [--url=https://staging.example] [--listen=127.0.0.1:8080] [--state=DIR]
#   bash scripts/staging/start.sh --door-only
#
# Two things are not in the repository and have to be brought, because about seventy tables of the platform are made by its installer and by
# no migration:
#   --shop-database   the platform vendor's installation database (installation/backup/database.sql of the purchased package). Not a copy
#                     of production: that one has a machine of its own (docs/sales-channels/rehearsal-on-a-copy.md)
#   Modules/Gateways  the platform's Gateways add-on, put in this checkout (git ignores it there), or --without-gateways to start without it
#
# The order is the point of it: database, migrations, the sanitization plan, the invented shops, the audit. Only when the audit answers 0 does
# the worker start and the door open. Every start is a new staging with a new key, new passwords and an empty database; stop.sh throws it away.
#
# --door-only starts the door and the application on an EMPTY database, to look at the door, the settings and the network. It is not a staging
# shop: no page of the shop can be opened on it.
set -euo pipefail
umask 077

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO="$(cd "$HERE/../.." && pwd)"
STATE="${STAGING_STATE:-$HOME/.lavkoo-staging}" LISTEN=127.0.0.1:8080 URL='' DATABASE='' GATEWAYS=1 DOOR_ONLY=0
stop() { echo "start: $*" >&2; exit 1; }
for argument in "$@"; do
  case "$argument" in
    --shop-database=*) DATABASE="${argument#*=}" ;;
    --without-gateways) GATEWAYS=0 ;;
    --url=*) URL="${argument#*=}" ;;
    --listen=*) LISTEN="${argument#*=}" ;;
    --state=*) STATE="${argument#*=}" ;;
    --door-only) DOOR_ONLY=1 ;;
    -h|--help) sed -n '2,20p' "${BASH_SOURCE[0]}"; exit 0 ;;
    *) stop "unknown option $argument" ;;
  esac
done

if [ "$DOOR_ONLY" = 0 ]; then
  [ -n "$DATABASE" ] || stop "a staging shop needs --shop-database=FILE: the repository does not hold the platform's installation database, and migrations alone make about twenty of its tables. (--door-only looks at the door and the settings without a shop.)"
  [ -s "$DATABASE" ] || stop "there is no file $DATABASE."
  [ "$GATEWAYS" = 0 ] || [ -f "$REPO/Modules/Gateways/module.json" ] || stop "Modules/Gateways is not in this checkout: the platform's Gateways add-on is bought and not in the repository. Put it there, or say --without-gateways."
fi
[[ "$LISTEN" =~ ^[0-9.]+:[0-9]+$ ]] || stop "--listen is an address and a port, such as 127.0.0.1:8080."
URL="${URL:-http://$LISTEN}"
[[ "$URL" =~ ^https?://[A-Za-z0-9.:-]+$ ]] || stop "--url is the address people open, such as https://staging.example."
case "$(realpath -m "$STATE")/" in "$REPO"/*) stop "--state must be outside the repository: it holds this staging's secrets." ;; esac
[ ! -e "$STATE" ] || stop "$STATE exists: a staging is there already. bash scripts/staging/stop.sh throws it away with its data."
command -v docker >/dev/null || stop "Docker is not installed on this machine."
docker compose version >/dev/null 2>&1 || stop "Docker is here without its compose plugin."

mkdir -p "$STATE"
STATE="$(cd "$STATE" && pwd)"
secret() { openssl rand -hex 24; }
DATABASE_WORD="$(secret)"
printf 'MARIADB_PASSWORD=%s\n' "$DATABASE_WORD" > "$STATE/database.env"
printf 'staging:%s\n' "$(secret)" > "$STATE/door-password"
printf 'staging:%s\n' "$(cut -d: -f2 "$STATE/door-password" | openssl passwd -apr1 -stdin)" > "$STATE/door.users"
printf 'STAGING_DOOR_WORD=%s\n' "$(secret)" > "$STATE/door.env"
sed -e "s|@KEY@|base64:$(openssl rand -base64 32)|" -e "s|@URL@|$URL|" -e "s|@DATABASE_PASSWORD@|$DATABASE_WORD|" \
    -e "s|@HTTPS@|$([ "${URL%%:*}" = https ] && echo true || echo false)|" "$HERE/shop.env.template" > "$STATE/shop.env"
# Read by a container under its own user. The directory above them is closed to everybody else on this machine.
chmod 0644 "$STATE/shop.env" "$STATE/door.users"

export STAGING_STATE="$STATE" STAGING_LISTEN="$LISTEN"
compose() { docker compose -f "$HERE/compose.yml" "$@"; }
shop() { compose exec -T -u www-data shop "$@"; }
sql() { compose exec -T database sh -c 'exec mariadb --default-character-set=utf8mb4 -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'; }
trap 'echo "start: it stopped before the door was opened: nothing of this staging can be reached. bash scripts/staging/stop.sh throws it away." >&2' ERR

[ -n "${STAGING_IMAGE_IS_BUILT:-}" ] || compose build
compose up -d --wait database shop

if [ "$DOOR_ONLY" = 1 ]; then
  compose --profile after-the-audit up -d --wait door
  echo "start: the door is open at $URL on an EMPTY database. This is not a staging shop."
else
  echo '== the installation database'
  case "$DATABASE" in *.gz) gunzip -c "$DATABASE" ;; *) cat "$DATABASE" ;; esac | sql
  echo '== the migrations of this checkout'
  shop php artisan migrate --force
  echo '== the sanitization plan'
  shop php artisan fulfillment:sanitization-plan --expect-database=lavkoo_staging > "$STATE/sanitization-plan.sql"
  sql < "$STATE/sanitization-plan.sql"
  echo '== the invented shops'
  # The invented customers hold money, and nothing credits a wallet while the wallet is off.
  sql <<< "DELETE FROM business_settings WHERE type = 'wallet_status'; INSERT INTO business_settings (type, value) VALUES ('wallet_status', '1');"
  shop php artisan optimize:clear
  shop php artisan db:seed --class='Database\Seeders\GccStagingSeeder' --force
  shop php artisan optimize:clear
  echo '== the audit'
  shop php artisan fulfillment:outbound-audit --expect-database=lavkoo_staging | tee "$STATE/outbound-audit.txt"
  compose --profile after-the-audit up -d --wait worker door
  echo "start: the staging shop is open at $URL."
fi
trap - ERR
echo "start: its name and password are in $STATE/door-password, and the word a test build of the apps sends in X-Staging-Door is in $STATE/door.env."
