#!/usr/bin/env bash
#
# Shows what a staging of start.sh is on any machine, without the two things that have to be brought (`axis-m`:332): it opens for nobody
# without its password, no container of it reaches the internet, its settings send nothing, and two starts share no secret. CI runs it.
#
#   bash scripts/staging/check-the-door.sh <a directory that does not exist yet> [port]
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
STATE="${1:?name a directory that does not exist yet}"
PORT="${2:-8089}"
SITE="http://127.0.0.1:$PORT"
export STAGING_STATE="$STATE" STAGING_LISTEN="127.0.0.1:$PORT"
compose() { docker compose -f "$HERE/compose.yml" --profile after-the-audit "$@"; }
is() { [ "$2" = "$3" ] && echo "ok: $1" || { echo "NOT SO: $1 (expected $2, found $3)" >&2; exit 1; }; }
code() { curl --noproxy '*' -s -o /dev/null -w '%{http_code}' --max-time 30 "$@"; }
trap '[ ! -f "$STATE/shop.env" ] || bash "$HERE/stop.sh" --state="$STATE"' EXIT

is 'without the installation database no shop is started' 'refused' "$(bash "$HERE/start.sh" --state="$STATE" >/dev/null 2>&1 && echo started || echo refused)"
is 'and nothing is written for one' 'nothing' "$([ -e "$STATE" ] && echo something || echo nothing)"

bash "$HERE/start.sh" --door-only --state="$STATE" --listen="127.0.0.1:$PORT"
for attempt in $(seq 30); do [ "$(code "$SITE/")" = 401 ] && break; sleep 1; done

NAME_AND_PASSWORD="$(cat "$STATE/door-password")"
WORD="$(cut -d= -f2 "$STATE/door.env")"
for path in / /admin /login/admin /vendor/auth/login /api/v1/config /api/v3/seller/seller-info /robots.txt /.env /storage/logs/laravel.log; do
  is "$path asks for the password" 401 "$(code "$SITE$path")"
done
is 'a wrong password opens nothing' 401 "$(code -u staging:wrong "$SITE/robots.txt")"
is 'a wrong word opens nothing' 401 "$(code -H 'X-Staging-Door: wrong' "$SITE/robots.txt")"
is 'an app token opens nothing' 401 "$(code -H 'Authorization: Bearer wrong' "$SITE/api/v1/config")"
is 'the password opens it' 200 "$(code -u "$NAME_AND_PASSWORD" "$SITE/robots.txt")"
is 'the word opens it beside an app token' 200 "$(code -H "X-Staging-Door: $WORD" -H 'Authorization: Bearer of-an-app' "$SITE/robots.txt")"
is 'the settings are served to nobody, password or not' 403 "$(code -u "$NAME_AND_PASSWORD" "$SITE/.env")"

is 'only the door has a published port' 'door' "$(compose ps --format '{{.Service}} {{range .Publishers}}{{if .PublishedPort}}{{.PublishedPort}}{{end}}{{end}}' | awk 'NF > 1 {print $1}' | sort -u | xargs)"
is 'no worker is there' '' "$(compose ps --services --status running | grep worker || true)"
is 'the shop reaches its database' '1' "$(compose exec -T -u www-data shop php artisan tinker --execute="echo DB::select('select 1 as one')[0]->one;" | tr -d '[:space:]')"
for address in https://1.1.1.1 http://93.184.215.14; do
  is "the shop does not reach $address" 'no route' "$(compose exec -T shop curl -s -o /dev/null --max-time 5 "$address" && echo reached || echo 'no route')"
done
# Every setting of the environment the audit asks about. The channels need tables, so they are asked of a whole shop, which start.sh does.
SETTINGS="$(compose exec -T -u www-data shop php artisan fulfillment:outbound-audit --json || true)"
is 'no setting of the host fails the audit' '' "$(printf '%s' "$SETTINGS" | jq -r '.checks[] | select(.section == "environment" and .status == "fail") | .name')"
is 'and they were asked' 'yes' "$(printf '%s' "$SETTINGS" | jq -r '[.checks[] | select(.section == "environment")] | if length > 10 then "yes" else "no" end')"

KEY="$(sed -n 's/^APP_KEY=//p' "$STATE/shop.env")"
is 'the key is not the one of .env.example' 'another' "$([ "$KEY" = "$(sed -n 's/^APP_KEY=//p' "$HERE/../../.env.example")" ] && echo 'the same' || echo another)"
is 'the key is a whole one' 32 "$(printf '%s' "${KEY#base64:}" | base64 -d | wc -c | tr -d ' ')"

bash "$HERE/stop.sh" --state="$STATE"
is 'stop leaves no secret' 'nothing' "$([ -e "$STATE" ] && echo something || echo nothing)"
is 'stop leaves no database' '' "$(docker volume ls -q --filter label=com.docker.compose.project=lavkoo-staging)"
STAGING_IMAGE_IS_BUILT=1 bash "$HERE/start.sh" --door-only --state="$STATE" --listen="127.0.0.1:$PORT"
is 'a second start has a key of its own' 'another' "$([ "$KEY" = "$(sed -n 's/^APP_KEY=//p' "$STATE/shop.env")" ] && echo 'the same' || echo another)"
is 'and a password of its own' 'another' "$([ "$NAME_AND_PASSWORD" = "$(cat "$STATE/door-password")" ] && echo 'the same' || echo another)"
echo 'all of it is so.'
