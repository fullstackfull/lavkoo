#!/usr/bin/env bash
# Starts the test world, or takes over a change of its code (deploy, migrate) or of world.env. Read README.md.
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/lib.sh"

for program in nginx redis-server mariadb python3 rsync iptables setpriv zstd; do command -v "$program" >/dev/null || stop "$program is not installed."; done
[ -n "$FPM" ] || stop "php-fpm is not installed."
umask 022
mkdir -p "$RUN" "$LOGS/nginx" "$HOME_OF_WORLD"/{cache,etc/php,outside/payments,redis,storage/app/public,storage/app/private,storage/logs,storage/framework/{cache/data,sessions,views}}

mariadb "$DATABASE" -e 'select 1 from business_settings limit 1' >/dev/null 2>&1 || stop "the database '$DATABASE' has no tables of the platform. README.md."

[ -f "$HOME_OF_WORLD/etc/pay.key" ] || openssl rand -hex 16 > "$HOME_OF_WORLD/etc/pay.key"

if [ ! -f "$HOME_OF_WORLD/world.env" ]; then
  word="$(openssl rand -hex 16)"
  mariadb -e "CREATE OR REPLACE USER '$DATABASE'@'127.0.0.1' IDENTIFIED BY '$word'; CREATE OR REPLACE USER '$DATABASE'@'localhost' IDENTIFIED BY '$word'; GRANT ALL ON \`$DATABASE\`.* TO '$DATABASE'@'127.0.0.1'; GRANT ALL ON \`$DATABASE\`.* TO '$DATABASE'@'localhost'"
  sed -e "s|@KEY@|base64:$(openssl rand -base64 32)|" -e "s|@PORT@|$PORT|" -e "s|@DATABASE@|$DATABASE|g" -e "s|@HOME@|$HOME_OF_WORLD|g" -e "s|@DATABASE_USER@|$DATABASE|" \
      -e "s|@DATABASE_PASSWORD@|$word|" -e "s|@REDIS_PORT@|$REDIS_PORT|" -e "s|@MAIL_PORT@|$MAIL_PORT|" \
      -e "s|@PASSWORD@|World-$(openssl rand -hex 4)|" -e "s|@PAY_PORT@|$PAY_PORT|" -e "s|@PAY_KEY@|$(cat "$HOME_OF_WORLD/etc/pay.key")|" "$HERE/world.env.template" > "$HOME_OF_WORLD/world.env"
  chmod 0600 "$HOME_OF_WORLD/world.env"
fi

"$HERE/deploy.sh"

wall_up
start outside python3 "$HERE/outside.py" --folder "$HOME_OF_WORLD/outside" --mail "$MAIL_PORT" --open "$OUTSIDE_PORT" --catch "$CATCH_PORT" --names "$NAMES_PORT"
for _ in $(seq 100); do [ -s "$HOME_OF_WORLD/outside/authority.pem" ] && break; sleep 0.1; done
printf '%s\n' "curl.cainfo=$HOME_OF_WORLD/outside/authority.pem" "openssl.cafile=$HOME_OF_WORLD/outside/authority.pem" 'opcache.enable=1' 'opcache.jit_buffer_size=0' \
  'opcache.memory_consumption=256' 'opcache.max_accelerated_files=40000' 'memory_limit=1G' 'upload_max_filesize=20M' 'post_max_size=25M' 'max_execution_time=180' 'expose_php=0' \
  'display_errors=0' 'log_errors=1' > "$HOME_OF_WORLD/etc/php/99-world.ini"
start redis redis-server --port "$REDIS_PORT" --bind 127.0.0.1 --dir "$HOME_OF_WORLD/redis" --save '' --appendonly no --daemonize no
start pay env -i PATH=/usr/bin:/bin PHP_CLI_SERVER_WORKERS=2 STAND_IN_PROVIDER_FOLDER="$HOME_OF_WORLD/outside/payments" STAND_IN_PROVIDER_KEY="$(cat "$HOME_OF_WORLD/etc/pay.key")" \
  php -d opcache.jit_buffer_size=0 -S "127.0.0.1:$PAY_PORT" "$RELEASE/tests/Support/a-provider-that-takes-the-money.php"

sed -e "s|@HOME@|$HOME_OF_WORLD|g" -e "s|@GROUP@|$GROUP|" -e "s|@WORKERS@|${WORLD_WORKERS:-4}|" "$HERE/fpm.conf.template" > "$HOME_OF_WORLD/etc/fpm.conf"
sed -e "s|@HOME@|$HOME_OF_WORLD|g" -e "s|@PORT@|$PORT|g" "$HERE/nginx.conf.template" > "$HOME_OF_WORLD/etc/nginx.conf"

rm -f "$HOME_OF_WORLD"/cache/{config,services}.php   # they name the providers of the copy that was here, `mark.php`'s own among them
artisan config:cache
artisan migrate --force --no-interaction > "$LOGS/migrate.log" 2>&1 || { tail -20 "$LOGS/migrate.log" >&2; stop "a migration of this code failed: $LOGS/migrate.log"; }
artisan cache:clear
for name in fpm worker-1 worker-2 scheduler; do halt "$name"; done
read_settings
start fpm env -i PATH=/usr/bin:/bin PHP_INI_SCAN_DIR=":$HOME_OF_WORLD/etc/php" "${settings[@]}" "$FPM" -R -F -y "$HOME_OF_WORLD/etc/fpm.conf"
if is_up nginx; then nginx -c "$HOME_OF_WORLD/etc/nginx.conf" -s reload 2>>"$LOGS/nginx.log"; else start nginx nginx -c "$HOME_OF_WORLD/etc/nginx.conf" -g 'daemon off;'; fi

"$HERE/work.sh"
for _ in $(seq 60); do code="$(curl -s --noproxy '*' -o /dev/null -m 30 -w '%{http_code}' "http://127.0.0.1:$PORT/" || true)"; [ "$code" != 502 ] && [ "$code" != 000 ] && break; sleep 0.5; done
echo "world: up at http://127.0.0.1:$PORT ($code)"
