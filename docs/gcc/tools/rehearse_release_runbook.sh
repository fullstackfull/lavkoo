#!/usr/bin/env bash
#
# Walks the runbook of docs/gcc/SECURITY_RELEASE_PLAN.md, section 4 (H-0 to H-8) and then section 5 (Rollback), on a copy: the baseline
# commit in a scratch directory and an invented shop in an EMPTY database. It runs the runbook's own commands in the runbook's order, holds
# each answer against what the runbook says to expect, stops at the first one that differs, and keeps the log a rehearsal is asked for
# (docs/gcc/STAGING_PLAN.md, section 6). It reaches no server, no provider and nothing of production.
#
#   DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=runbook_rehearsal DB_USERNAME=… DB_PASSWORD=… \
#     bash docs/gcc/tools/rehearse_release_runbook.sh <a new work directory> [repository]        (DB_SOCKET=… in place of host and port)
#
# The database must exist, be empty and have "rehearsal" in its name. The repository needs its vendor directory and the release branches:
#   git fetch origin 'refs/heads/gcc/release/*:refs/remotes/origin/gcc/release/*'
#
# The log is <work directory>/log/REHEARSAL.md, with the whole output of every command beside it. What a person must still do on the staging
# host (the panels and the apps of H-7, the web server of H-8) is written there as NOT REHEARSED HERE.
set -uo pipefail
umask 022

BASELINE=698aa1e74afb43eedc37fe2a683c6aae6002b8bc
TIP=fafa1a2e863579c0741a6f28e832025420fb458d
PKGCOMMIT=0969c157305e76bf56ba1353914f59c10d2b4f6d
VERIFY_SUMMARY='Summary: 177 CLEAN, 7 MERGE, 27 NEW'
MANIFEST_LINE="211 files, base $BASELINE, head $PKGCOMMIT, migrations 3"
MIGRATIONS=(2026_11_26_100000_purge_customer_and_delivery_man_reset_proofs 2026_11_26_100100_purge_seller_reset_proofs 2026_11_26_100200_clear_seller_remember_tokens)

usage() { echo "rehearse: $*" >&2; exit 2; }
W=${1:-}
[ -n "$W" ] && [ ! -e "$W" ] || usage "name a work directory that does not exist yet."
REPO=$(cd "${2:-$(dirname "${BASH_SOURCE[0]}")/../../..}" && pwd) || usage "no such repository."
: "${DB_DATABASE:=}" "${DB_USERNAME:=root}" "${DB_PASSWORD:=}" "${DB_HOST:=127.0.0.1}" "${DB_PORT:=3306}" "${DB_SOCKET:=}"
[[ "$DB_DATABASE" =~ ^[a-z0-9_]*rehearsal[a-z0-9_]*$ ]] || usage "DB_DATABASE must be a database of its own with \"rehearsal\" in its name."
[ -d "$REPO/vendor/composer" ] || usage "$REPO has no vendor directory: run composer install there first."
for commit in $BASELINE $TIP $PKGCOMMIT; do
  git -C "$REPO" cat-file -e "$commit^{commit}" 2>/dev/null || usage "$REPO has no commit $commit: fetch the release branches first."
done

mkdir -p "$W" && W=$(cd "$W" && pwd)
APP=$W/app BACKUPS=$W/backups SECFIX=$W/overlay-security SECMAN=$W/security-manual READER=$W/reader WORK=$W/build DELIVERED=$W/delivered LOG=$W/log
PHP=$(command -v php)
mkdir -p "$APP" "$BACKUPS/deploy" "$READER" "$DELIVERED" "$LOG"
art() { (cd "$APP" && "$PHP" artisan "$@"); }

# ── the log ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────
number=0 step=''
{
  echo '# Rehearsal of the security release runbook'
  echo
  echo "* Date: $(date -u +'%Y-%m-%d %H:%M UTC')"
  echo "* Who: ${REHEARSED_BY:-$(id -un)@$(uname -n)}"
  echo "* The rehearsal script: $(git -C "$REPO" rev-parse HEAD 2>/dev/null)"
  echo "* The copy starts at: $BASELINE; the package is built from: $PKGCOMMIT; the files by hand are of: $TIP"
} > "$LOG/REHEARSAL.md"
heading() { step=$1; printf '\n## %s. %s\n\n| At (UTC) | What | Exit code | Output |\n|---|---|---|---|\n' "$1" "$2" >> "$LOG/REHEARSAL.md"; echo "== $1. $2"; }
stopped() { printf '\n**STOPPED at %s: %s**\n' "$step" "$1" >> "$LOG/REHEARSAL.md"; echo "rehearse: $step: $1. The log is $LOG/REHEARSAL.md" >&2; exit 1; }
# run <what> <command…>: the command's whole output goes to its own file, its exit code to the log; anything but 0 ends the rehearsal.
run() {
  local what=$1 code file; shift
  number=$((number + 1)); file=$(printf '%02d-%s.txt' "$number" "$(tr -c 'a-zA-Z0-9\n' '-' <<<"$step" | tr 'A-Z' 'a-z')")
  "$@" > "$LOG/$file" 2>&1; code=$?
  OUTPUT=$(cat "$LOG/$file")
  printf '| %s | %s | %s | [%s](%s) |\n' "$(date -u +%H:%M:%S)" "$what" "$code" "$file" "$file" >> "$LOG/REHEARSAL.md"
  [ $code = 0 ] || { tail -n 25 "$LOG/$file" >&2; stopped "\"$what\" ended with $code"; }
}
# expect <what the runbook says> <found> [what is counted or asked]
expect() {
  [ "$1" = "$2" ] || stopped "${3:+$3: }the runbook says \"$1\" and the copy answers \"$2\""
  printf '| | as the runbook says: %s`%s` | | |\n' "${3:+$3: }" "$(tr '\n|' '  ' <<<"$1" | sed 's/ *$//')" >> "$LOG/REHEARSAL.md"
}
holds() { grep -qF -- "$1" <<<"$OUTPUT" || stopped "the runbook says \"$1\" and the output does not hold it"; printf '| | as the runbook says: `%s` | | |\n' "$1" >> "$LOG/REHEARSAL.md"; }
person() { printf '\n**NOT REHEARSED HERE** (a person, on the staging host): %s\n' "$1" >> "$LOG/REHEARSAL.md"; }

# ── the copy ───────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────
heading 'The copy' 'The baseline as a server would run it, with an invented shop'
git -C "$REPO" archive "$BASELINE" | tar -x -C "$APP"
mkdir -p "$W/baseline" && git -C "$REPO" archive "$BASELINE" | tar -x -C "$W/baseline"
cp -a "$REPO/vendor" "$APP/vendor"
(cd "$APP" && mkdir -p bootstrap/cache storage/framework/{cache/data,sessions,views} storage/logs storage/app/public)
rm -f "$APP"/bootstrap/cache/*.php
{
  echo "APP_NAME=Rehearsal
APP_ENV=staging
APP_KEY=base64:$("$PHP" -r 'echo base64_encode(random_bytes(32));')
APP_DEBUG=false
APP_MODE=live
APP_URL=http://127.0.0.1
LOG_CHANNEL=single
DB_CONNECTION=mysql
DB_DATABASE=$DB_DATABASE
DB_USERNAME=$DB_USERNAME
DB_PASSWORD=\"$DB_PASSWORD\"
CACHE_DRIVER=file
QUEUE_CONNECTION=database
SESSION_DRIVER=file
MAIL_DRIVER=log
DEVELOPMENT_ENVIRONMENT=true"
  if [ -n "$DB_SOCKET" ]; then echo "DB_SOCKET=$DB_SOCKET"; else printf 'DB_HOST=%s\nDB_PORT=%s\n' "$DB_HOST" "$DB_PORT"; fi
} > "$APP/.env"
# The application's settings are its .env, as on a server: what this shell holds must not answer in its place.
unset DB_CONNECTION DB_HOST DB_PORT DB_DATABASE_REAL DB_USERNAME DB_PASSWORD APP_ENV APP_MODE APP_KEY APP_DEBUG CACHE_DRIVER QUEUE_CONNECTION SESSION_DRIVER MAIL_DRIVER
database=$DB_DATABASE; unset DB_DATABASE DB_SOCKET

cp "$REPO"/scripts/deploy/{server-reading.php,mysql-defaults.php,backup.sh,verify-backup.sh,restore-backup.sh,database-contents.sh} "$READER/"
"$PHP" "$READER/mysql-defaults.php" --app="$APP" --out="$W/client.cnf" >/dev/null || stopped 'the database settings could not be read'
sql() { mysql --defaults-extra-file="$W/client.cnf" --default-character-set=utf8mb4 -N -B "$database" "$@"; }
# Every table with its definition and every row, in one order, so that two states of the database can be compared line by line.
state() {
  local table
  for table in $(sql -e 'SHOW TABLES' | sort); do
    sql -e "SHOW CREATE TABLE \`$table\`" | sed -E 's/ AUTO_INCREMENT=[0-9]+//'
    sql -e "SELECT * FROM \`$table\` ORDER BY 1"
  done
}
expect 0 "$(sql -e 'SHOW TABLES' | wc -l | tr -d ' ')" 'tables in the database before'
plant() {
  sql <<'INVENTED_SHOP'
-- An invented shop. Nobody in it exists.
-- It holds the three tables the release's migrations empty, with rows of every kind they must take and every kind they must leave,
-- and a customer, an order and its line, which nothing in the runbook may change.
CREATE TABLE migrations (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(191) NOT NULL, batch INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE business_settings (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, type VARCHAR(50) NOT NULL, value LONGTEXT NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE phone_or_email_verifications (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, phone_or_email VARCHAR(191) NULL, token VARCHAR(191) NULL, otp_hit_count TINYINT NOT NULL DEFAULT 0, is_temp_blocked TINYINT(1) NOT NULL DEFAULT 0, temp_block_time TIMESTAMP NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE password_resets (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, identity VARCHAR(191) NOT NULL, token VARCHAR(191) NOT NULL, otp_hit_count TINYINT NOT NULL DEFAULT 0, is_temp_blocked TINYINT(1) NOT NULL DEFAULT 0, temp_block_time TIMESTAMP NULL, user_type VARCHAR(191) NOT NULL DEFAULT 'customer', created_at TIMESTAMP NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE sellers (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, f_name VARCHAR(30) NULL, l_name VARCHAR(30) NULL, email VARCHAR(80) NOT NULL UNIQUE, password VARCHAR(80) NULL, status VARCHAR(15) NOT NULL DEFAULT 'pending', remember_token VARCHAR(100) NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE users (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, f_name VARCHAR(255) NULL, l_name VARCHAR(255) NULL, phone VARCHAR(25) NULL, email VARCHAR(80) NULL, password VARCHAR(80) NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, temporary_token VARCHAR(191) NULL, wallet_balance DECIMAL(24,3) NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE orders (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, customer_id VARCHAR(15) NULL, order_status VARCHAR(50) NOT NULL DEFAULT 'pending', payment_status VARCHAR(15) NOT NULL DEFAULT 'unpaid', order_amount DOUBLE NOT NULL DEFAULT 0, order_note TEXT NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL) ENGINE=InnoDB AUTO_INCREMENT=100001 DEFAULT CHARSET=utf8mb4;
CREATE TABLE order_details (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, order_id BIGINT UNSIGNED NULL, product_id BIGINT UNSIGNED NULL, qty INT NOT NULL DEFAULT 0, price DOUBLE NOT NULL DEFAULT 0, digital_file_after_sell VARCHAR(191) NULL, CONSTRAINT order_details_order_id_foreign FOREIGN KEY (order_id) REFERENCES orders (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE products (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NULL, slug VARCHAR(120) NULL, status TINYINT(1) NOT NULL DEFAULT 1, digital_file_ready VARCHAR(191) NULL, digital_file_ready_storage_type VARCHAR(20) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE digital_product_variations (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id BIGINT UNSIGNED NULL, file VARCHAR(191) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE storages (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, data_type VARCHAR(255) NOT NULL, data_id VARCHAR(100) NOT NULL, `key` VARCHAR(191) NULL, value VARCHAR(255) NOT NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE addon_settings (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, key_name VARCHAR(191) NOT NULL, live_values LONGTEXT NULL, test_values LONGTEXT NULL, settings_type VARCHAR(191) NOT NULL, mode VARCHAR(20) NOT NULL DEFAULT 'live', is_active TINYINT(1) NOT NULL DEFAULT 1, additional_data LONGTEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO migrations (migration, batch) VALUES ('2014_10_12_000000_create_users_table', 1), ('2014_10_12_100000_create_password_resets_table', 1);
INSERT INTO business_settings (type, value, created_at, updated_at) VALUES ('company_name', 'Rehearsal shop', '2026-11-01 08:00:00', '2026-11-01 08:00:00'),
  ('push_notification_key', '{"type":"service_account","project_id":"rehearsal","client_email":"nobody@rehearsal.invalid","private_key":"none"}', '2026-11-01 08:00:00', '2026-11-01 08:00:00');
INSERT INTO phone_or_email_verifications (phone_or_email, token, created_at, updated_at) VALUES
  ('first@rehearsal.invalid', 'code-one', '2026-11-01 08:00:00', '2026-11-01 08:00:00'), ('second@rehearsal.invalid', 'code-two', '2026-11-01 08:00:00', '2026-11-01 08:00:00');
INSERT INTO password_resets (identity, token, user_type, created_at) VALUES
  ('first@rehearsal.invalid', 'proof-customer', 'customer', '2026-11-01 08:00:00'), ('courier@rehearsal.invalid', 'proof-courier', 'delivery_man', '2026-11-01 08:00:00'),
  ('shop@rehearsal.invalid', 'proof-seller', 'seller', '2026-11-01 08:00:00'), ('employee@rehearsal.invalid', 'proof-admin', 'admin', '2026-11-01 08:00:00');
INSERT INTO sellers (f_name, l_name, email, password, status, remember_token, created_at, updated_at) VALUES
  ('Shop', 'One', 'shop@rehearsal.invalid', 'not-a-hash', 'approved', 'remembered', '2026-11-01 08:00:00', '2026-11-01 08:00:00'),
  ('Shop', 'Two', 'other@rehearsal.invalid', 'not-a-hash', 'approved', NULL, '2026-11-01 08:00:00', '2026-11-01 08:00:00');
INSERT INTO users (f_name, l_name, email, password, wallet_balance, created_at, updated_at) VALUES ('عميل', 'تجريبي', 'first@rehearsal.invalid', 'not-a-hash', 12.500, '2026-11-01 08:00:00', '2026-11-01 08:00:00');
INSERT INTO products (name, slug, digital_file_ready, digital_file_ready_storage_type) VALUES ('منتج تجريبي', 'rehearsal-product', 'rehearsal.pdf', 'public');
INSERT INTO orders (customer_id, order_amount, order_note, created_at, updated_at) VALUES ('1', 100.25, 'ملاحظة', '2026-11-01 09:00:00', '2026-11-01 09:00:00');
INSERT INTO order_details (order_id, product_id, qty, price) VALUES (100001, 1, 1, 100.25);
-- `route:list` builds every controller, and Paytm's stops without a row of its own. This one is switched off and holds nothing.
INSERT INTO addon_settings (key_name, live_values, test_values, settings_type, mode, is_active) VALUES ('paytm', '{"merchant_key": "", "merchant_id": "", "merchant_website_link": ""}', '{"merchant_key": "", "merchant_id": "", "merchant_website_link": ""}', 'payment_config', 'test', 0);
INVENTED_SHOP
}
run 'Plant the invented shop in the empty database' plant
SOLD="$APP/storage/app/public/product/digital-product/rehearsal.pdf"
mkdir -p "$(dirname "$SOLD")" && echo 'a file a customer paid for' > "$SOLD"
state > "$W/state-before.txt"
# What the last deployment left on a server: its package's manifest and its own record.
mkdir -p "$BACKUPS/deploy/20261105-080000-hotfix1"
printf '{"head": "%s"}\n' "$BASELINE" > "$BACKUPS/deploy/20261105-080000-hotfix1/MANIFEST.json"
printf '{"app": "%s", "applied_at": "2026-11-05T08:00:00+00:00", "complete": true}\n' "$APP" > "$BACKUPS/deploy/20261105-080000-hotfix1/applied.json"

# ── section 4 ──────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────
heading H-0 'Prove what the server runs before you change it'
run 'Take the reading (server-reading.php)' "$PHP" "$READER/server-reading.php" --app="$APP" --deployments="$BACKUPS/deploy" --out="$BACKUPS/server-reading.json"
holds "commit: $BASELINE"
printf '\n* Engine: %s\n* Switches: `APP_ENV=staging`, `APP_MODE=live`, everything else as `config/` ships it\n\n| At (UTC) | What | Exit code | Output |\n|---|---|---|---|\n' "$(sed -nE 's/^engine(_version)?: //p' <<<"$OUTPUT" | tr '\n' ' ')" >> "$LOG/REHEARSAL.md"
expect 0 "$(grep -c rolled_back_at "$BACKUPS/deploy/20261105-080000-hotfix1/applied.json")" 'the last deployment was rolled back'
run "The mode the baseline reads" art tinker --execute="var_dump(config('app.mode'));"
holds NULL
expect 0 "$(grep -c setClassMapAuthoritative "$APP/vendor/composer/autoload_real.php")" 'an authoritative class map'
expect absent "$([ -e "$APP/bootstrap/cache/config.php" ] && echo present || echo absent)" 'a cached configuration'
run 'What is pending (migrate:status)' art migrate:status

heading H-1 'Get the package'
build() {
  set -e
  git clone --quiet --shared -c core.autocrlf=false "$REPO" "$WORK/repo"
  git -C "$WORK/repo" checkout --quiet --detach "$PKGCOMMIT"
  "$PHP" "$WORK/repo/scripts/deploy/build-overlay.php" --repo="$WORK/repo" --base="$BASELINE" --head="$PKGCOMMIT" --out="$WORK/overlay" --archive
  # The files an overlay cannot carry, as the runbook lists them.
  sed -n "/^cat > \"\$WORK\/manual-files.txt\" <<'EOF'$/,/^EOF$/p" "$REPO/docs/gcc/SECURITY_RELEASE_PLAN.md" | sed '1d;$d' > "$WORK/manual-files.txt"
  mkdir -p "$WORK/manual-pack/files"
  git -C "$WORK/repo" archive "$TIP" -- $(cat "$WORK/manual-files.txt") | tar -x -C "$WORK/manual-pack/files"
  cp "$WORK/manual-files.txt" "$WORK/manual-pack/"
  (cd "$WORK/manual-pack/files" && sha256sum $(cat "$WORK/manual-files.txt")) > "$WORK/manual-pack/manual-new.sha256"
  while read -r f; do printf '%s  %s\n' "$(git -C "$WORK/repo" show "$BASELINE:$f" | sha256sum | cut -d' ' -f1)" "$f"; done < "$WORK/manual-files.txt" > "$WORK/manual-pack/manual-baseline.sha256"
  tar -czf "$WORK/manual.tar.gz" -C "$WORK/manual-pack" .
  (cd "$WORK" && sha256sum manual.tar.gz > manual.tar.gz.sha256)
  cp "$WORK"/{overlay.tar.gz,overlay.tar.gz.sha256,manual.tar.gz,manual.tar.gz.sha256} "$DELIVERED/"
}
mkdir -p "$WORK"
isolated_build() { (build); }
run 'Build the package and the files that move by hand' isolated_build
expect 17 "$(wc -l < "$WORK/manual-files.txt" | tr -d ' ')" 'files that move by hand'

heading H-2 'Check it'
check_package() {
  (cd "$DELIVERED" && sha256sum -c overlay.tar.gz.sha256 && sha256sum -c manual.tar.gz.sha256) \
    && mkdir -p "$SECFIX" "$SECMAN" && tar -xzf "$DELIVERED/overlay.tar.gz" -C "$SECFIX" && tar -xzf "$DELIVERED/manual.tar.gz" -C "$SECMAN" \
    && (cd "$SECFIX" && sha256sum --quiet -c SHA256SUMS) && (cd "$SECMAN/files" && sha256sum --quiet -c ../manual-new.sha256)
}
run 'The checksums of the package and of the files by hand' check_package
run 'What the manifest says' "$PHP" -r '$m = json_decode(file_get_contents($argv[1]), true); echo count($m["files"]), " files, base ", $m["base"], ", head ", $m["head"], ", migrations ", count($m["migrations"]), PHP_EOL;' "$SECFIX/MANIFEST.json"
expect "$MANIFEST_LINE" "$OUTPUT"

heading H-3 'Compare it with the files on the server'
run 'deploy.php verify' "$PHP" "$SECFIX/deploy.php" verify --app="$APP" --package="$SECFIX"
holds "$VERIFY_SUMMARY"
holds 'Result: every file can be applied.'
by_hand_are() { (cd "$APP" && sha256sum --quiet -c "$SECMAN/$1"); }
run 'The 17 files by hand are the ones Hotfix 1 installed' by_hand_are manual-baseline.sha256

heading H-4 'Back up, then put the files on the server'
run 'backup.sh' bash "$READER/backup.sh" --app="$APP" --to="$BACKUPS/data"
BACKUP=$(find "$BACKUPS/data" -mindepth 1 -maxdepth 1 -type d)
run 'verify-backup.sh' bash "$READER/verify-backup.sh" --backup="$BACKUP" --app="$APP"
STAMP=$(date -u +%Y%m%d-%H%M%S)
MANUAL_BACKUP="$BACKUPS/deploy/$STAMP-security-manual"
run 'deploy.php apply, dry run' "$PHP" "$SECFIX/deploy.php" apply --app="$APP" --package="$SECFIX"
run 'The dry run changed no file by hand' by_hand_are manual-baseline.sha256
run 'Maintenance mode' art down --retry=60
run 'deploy.php apply --yes' "$PHP" "$SECFIX/deploy.php" apply --app="$APP" --package="$SECFIX" --yes --backup-dir="$BACKUPS/deploy/$STAMP-security"
holds 'To undo:'
copy_by_hand() { while read -r f; do mkdir -p "$MANUAL_BACKUP/$(dirname "$f")" && cp -p "$APP/$f" "$MANUAL_BACKUP/$f" && cat "$SECMAN/files/$f" > "$APP/$f" || return 1; done < "$SECMAN/manual-files.txt"; }
run 'The 17 files by hand, their originals saved first' copy_by_hand
run 'They are the release'"'"'s' by_hand_are manual-new.sha256
restart() { art optimize:clear && art queue:restart && art --version; }
run 'optimize:clear, queue:restart, --version' restart
holds 'Laravel Framework'

heading H-5 'The three data migrations'
migrate() { art migrate --force $(printf -- '--path=database/migrations/%s.php ' "${MIGRATIONS[@]}"); }
state > "$W/state-after-the-files.txt"
expect 'the files changed nothing in the database' "$(cmp -s "$W/state-before.txt" "$W/state-after-the-files.txt" && echo 'the files changed nothing in the database')"
run 'migrate, only these three, by path' migrate
run 'optimize:clear, queue:restart' restart
run 'migrate:status' art migrate:status
expect 3 "$(grep -c '2026_11_26.*Ran' <<<"$OUTPUT")" 'migrations run'
run 'art up' art up

heading H-6 'Read-only checks'
run 'The mode the release reads' art tinker --execute="var_dump(config('app.mode'));"
holds 'string(4) "live"'
run 'The rows the migrations had to take' art tinker --execute="echo DB::table('phone_or_email_verifications')->count(), ' ', DB::table('password_resets')->whereIn('user_type', ['customer','delivery_man','seller'])->count(), ' ', DB::table('sellers')->whereNotNull('remember_token')->count();"
expect '0 0 0' "$OUTPUT" 'codes, proofs and remembered sign-ins left'
expect 1 "$(sql -e "SELECT COUNT(*) FROM password_resets WHERE user_type = 'admin'")" 'the proof of an administrator, which nothing takes'
run 'route:list --path=barcode/sheet' art route:list --path=barcode/sheet
holds 'api/v3/seller/products/barcode/sheet'
run 'The 17 files are still the release'"'"'s' by_hand_are manual-new.sha256
no_exception() { ! grep -E '^\[[^]]+\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY)' "$APP/storage/logs/laravel.log" 2>/dev/null; }
run 'Nothing in the log is an exception' no_exception

heading H-7 'The smoke tests'
port=$("$PHP" -r '$s = stream_socket_server("tcp://127.0.0.1:0"); echo substr(strrchr(stream_socket_get_name($s, false), ":"), 1);')
(cd "$APP" && exec "$PHP" -S "127.0.0.1:$port" server.php) > "$LOG/web-server.txt" 2>&1 &
server=$!
trap 'kill $server 2>/dev/null' EXIT
code() { curl --noproxy '*' -s -o /dev/null -w '%{http_code}' --max-time 60 --retry 5 --retry-connrefused "$@"; }
site="http://127.0.0.1:$port"
removed=$(diff <(git -C "$REPO" show "$BASELINE:routes/web/routes.php") <(git -C "$REPO" show "$TIP:routes/web/routes.php") | sed -nE "s/^< Route::get\('(\/[a-z0-9-]+)', function.*/\1/p")
expect 3 "$(wc -l <<<"$removed" | tr -d ' ')" 'maintenance routes the release removes'
for path in $removed; do
  expect 404 "$(code "$site$path")" 'a removed maintenance route answers'
  # The old route answers 404 as well to who does not know its word, so the list of routes is what shows that it is gone.
  expect gone "$(art route:list --path="${path#/}" 2>&1 | grep -q "doesn't have any routes" && echo gone || echo still there)" 'the same route'
done
refused() { local answer; answer=$(code -H 'Accept: application/json' "$@"); echo "      ($answer)" >> "$LOG/refusals.txt"; [ "${answer:0:1}" = 4 ] && echo refused || echo "$answer"; }
expect refused "$(refused -X POST "$site/api/v1/auth/verify-token" --data-urlencode 'email_or_phone=%' --data-urlencode 'reset_token=314159')" 'verify-token with a pattern in place of a person'
expect refused "$(refused -X PUT "$site/api/v1/auth/reset-password" --data-urlencode 'identity=%' --data-urlencode 'otp=246810' --data-urlencode "password=$STAMP" --data-urlencode "confirm_password=$STAMP")" 'reset-password with a pattern in place of a person'
expect 403 "$(code -H 'Accept: application/json' "$site/api/v3/seller/products/barcode/sheet")" 'the barcode sheet without a signature answers'
run 'digital-files:privatize, dry run' art digital-files:privatize
holds 'Private mode (DIGITAL_FILES_PRIVATE): off'
expect 'left where it was, and copied nowhere' "$([ -s "$SOLD" ] && [ ! -e "$APP/storage/app/private/digital" ] && echo 'left where it was, and copied nowhere')" 'the file of a digital product'
kill $server 2>/dev/null; wait $server 2>/dev/null; trap - EXIT
state > "$W/state-after-the-smoke-tests.txt"
person 'the smoke tests of section 3 that need a real catalogue, a panel sign-in, an app or a phone.'

heading H-8 'Do what the stages ask for after the files are in'
run 'Remove the old barcode sheet' rm -f "$APP/storage/app/public/product/barcode.pdf"
person 'the Firebase settings page, the stored theme pictures, and the web server'"'"'s own rules for uploads.'

# ── section 5 ──────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────
heading 'Rollback' 'The files, newest first, with the site in maintenance mode'
run 'Maintenance mode' art down --retry=60
run 'deploy.php rollback' "$PHP" "$SECFIX/deploy.php" rollback --backup-dir="$BACKUPS/deploy/$STAMP-security"
restore_by_hand() { while read -r f; do cat "$MANUAL_BACKUP/$f" > "$APP/$f" || return 1; done < "$SECMAN/manual-files.txt"; }
run 'The 17 files, from the copies H-4 saved' restore_by_hand
run 'They are Hotfix 1'"'"'s again' by_hand_are manual-baseline.sha256
run 'optimize:clear, queue:restart' restart
run 'art up' art up
# The baseline again, byte for byte, but for the language files, which the site writes itself: their KEYS and words are the baseline's.
files_are_the_baselines() {
  local line file changed=0
  while read -r line; do
    file=$(sed -nE "s#^Files $W/baseline/(.*) and .* differ\$#\1#p" <<<"$line")
    if [[ "$file" =~ ^resources/lang/[a-z]+/new-messages\.php$ ]]; then
      "$PHP" -r '$a = include $argv[1]; $b = include $argv[2]; ksort($a); ksort($b); exit($a === $b ? 0 : 1);' "$W/baseline/$file" "$APP/$file" && continue
    fi
    echo "not the baseline: $line"; changed=1
  done < <(diff -rq --exclude=vendor --exclude=storage --exclude=cache --exclude=.env "$W/baseline" "$APP")      # storage, bootstrap/cache and .env are the site's own
  return $changed
}
run 'Every file is the baseline'"'"'s, and the release left none of its own' files_are_the_baselines
run 'The baseline starts and reads its mode as before' art tinker --execute="var_dump(config('app.mode'));"
holds NULL
state > "$W/state-after-the-rollback.txt"
diff "$W/state-before.txt" "$W/state-after-the-rollback.txt" > "$LOG/what-the-rollback-does-not-bring-back.txt"
# Two codes, three proofs and one remembered sign-in are gone, the sign-in's own row is written without it, and three lines of migrations are new.
expect '6 rows gone or changed, 4 rows new or changed' "$(grep -c '^<' "$LOG/what-the-rollback-does-not-bring-back.txt") rows gone or changed, $(grep -c '^>' "$LOG/what-the-rollback-does-not-bring-back.txt") rows new or changed"

heading 'The last resort' 'The database itself, from the backup of H-4 (section 5, "What cannot be undone")'
run 'restore-backup.sh' bash "$BACKUP/tools/restore-backup.sh" --backup="$BACKUP" --app="$APP" --database="$database"
state > "$W/state-after-the-restore.txt"
expect 'the database is the one the rehearsal started with' "$(cmp -s "$W/state-before.txt" "$W/state-after-the-restore.txt" && echo 'the database is the one the rehearsal started with')"

printf '\n**COMPLETE.** Every step ran in the order of the runbook, and what was put on the copy was taken back.\n' >> "$LOG/REHEARSAL.md"
rm -f "$W/client.cnf"
echo "rehearsal complete. The log is $LOG/REHEARSAL.md"
