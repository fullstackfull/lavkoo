#!/usr/bin/env bash
# A real Odoo Community to test against, built from its public source, with invented data only. See docs/odoo/lab/README.md.
#
#   lab.sh install <release>   the packages, the source and its Python environment
#   lab.sh make    <release>   a database with the modules and the invented companies, kept as a template
#   lab.sh seed    <release>   the invented data alone, again, on the modules that stand
#   lab.sh start | stop | status <release>
#   lab.sh reset   <release>   the database as it was when it was made, in seconds; the server is started again
#   lab.sh where   <release>   the address, the database, the logins and the keys of the running lab, as JSON
#   lab.sh prove   <release>   asks the running lab every question of docs/odoo/lab/<release>.md and prints the answers
#   lab.sh record  <release>   resets, asks, and writes the answers under the hand-written part of that page
#   lab.sh shape   <release>   writes the fields and rights the simulator of the tests goes by
#   lab.sh compare <release>   asks the simulator the same questions and lays its answers beside that page; needs PHP and no Odoo
#   lab.sh accept  <release>   resets, then runs the acceptance cases of tests/Feature/Odoo/Lab/Acceptance against the running lab
#
# Everything lives in ODOO_LAB_HOME (default /opt/odoo-lab), outside the repository, keys included. It listens on 127.0.0.1 only.
set -euo pipefail

HOME_OF_THE_LAB="${ODOO_LAB_HOME:-/opt/odoo-lab}"
SOURCE_OF_ODOO="${ODOO_LAB_SOURCE:-https://github.com/odoo/odoo}"
SYSTEM_USER=odoolab
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

command="${1:-}"
release="${2:-19.0}"

case "$release" in
    19.0) port=8919 ;;
    18.0) port=8918 ;;
    17.0) port=8917 ;;
    *) echo "Unknown release: $release (19.0, 18.0 or 17.0)" >&2; exit 2 ;;
esac

database="lab${release%.0}"
bare="${database}_bare"
template="${database}_template"
source_dir="$HOME_OF_THE_LAB/src/$release"
venv="$HOME_OF_THE_LAB/venv-$release"
state="$HOME_OF_THE_LAB/state/$release"
modules="sale_management,sale_stock,sale_purchase,purchase,purchase_stock,stock,stock_account,stock_dropshipping,account,hr_expense,account_debit_note"
# JSON-2 and XML-RPC are a module of their own from 19.0 on.
if [ "$release" = 19.0 ]; then modules="$modules,rpc"; without_demo=--without-demo; else without_demo=--without-demo=all; fi

as_lab() { runuser -u "$SYSTEM_USER" -- env HOME="$HOME_OF_THE_LAB/state" "$@"; }

odoo_options() {
    echo "--addons-path=$source_dir/addons,$source_dir/odoo/addons --data-dir=$state/$2 -d $1 --db-filter=^${database}\$ --no-database-list --max-cron-threads=0"
}

database_is_up() {
    pg_isready -q || service postgresql start >/dev/null
    for _ in $(seq 1 20); do pg_isready -q && return 0; sleep 0.5; done
    echo "PostgreSQL does not answer." >&2; return 1
}

install_release() {
    apt-get install -y -q postgresql libpq-dev libldap2-dev libsasl2-dev git python3.12-venv >/dev/null 2>&1 || {
        apt-get update -q >/dev/null; apt-get install -y -q postgresql libpq-dev libldap2-dev libsasl2-dev git python3.12-venv >/dev/null; }
    id "$SYSTEM_USER" >/dev/null 2>&1 || useradd --system --create-home --shell /bin/bash "$SYSTEM_USER"
    mkdir -p "$HOME_OF_THE_LAB/src" "$state/data"
    chown -R "$SYSTEM_USER" "$HOME_OF_THE_LAB/state"
    [ -d "$source_dir" ] || git clone -q --depth 1 -b "$release" "$SOURCE_OF_ODOO" "$source_dir"
    if [ ! -x "$venv/bin/python" ]; then
        python3.12 -m venv "$venv"
        "$venv/bin/pip" install -q -r "$source_dir/requirements.txt"
    fi
    database_is_up
    # The role is let in by its system user over the local socket, so there is no password to keep.
    runuser -u postgres -- psql -tAc "select 1 from pg_roles where rolname='$SYSTEM_USER'" | grep -q 1 \
        || runuser -u postgres -- createuser --createdb "$SYSTEM_USER"
    echo "$release $(git -C "$source_dir" log -1 --format='%H %cs' 2>/dev/null)"
}

# The modules take a minute and the invented data a few seconds, so the database is kept after each: a changed seed.py is tried with `seed` alone.
make_database() {
    database_is_up
    stop_server
    as_lab dropdb --if-exists --force "$bare"
    rm -rf "$state/data_bare"; as_lab mkdir -p "$state/data_bare"
    as_lab createdb -T template0 -E UTF8 --lc-collate=C --lc-ctype=C.UTF-8 "$bare"
    # shellcheck disable=SC2046
    as_lab "$venv/bin/python" "$source_dir/odoo-bin" $(odoo_options "$bare" data_bare) -i "$modules" $without_demo --stop-after-init --no-http --log-level=warn
    seed_database
}

seed_database() {
    database_is_up
    stop_server
    copy_database "$bare" "$database" data_bare data
    rm -f "$state/keys.json"
    # shellcheck disable=SC2046
    as_lab env ODOO_LAB_KEYS="$state/keys.json" "$venv/bin/python" "$source_dir/odoo-bin" shell $(odoo_options "$database" data) --no-http --log-level=error < "$HERE/seed.py"
    [ -s "$state/keys.json" ] || { echo "The invented data was not written." >&2; exit 1; }
    chmod 600 "$state/keys.json"
    copy_database "$database" "$template" data data_template
}

copy_database() {
    as_lab dropdb --if-exists --force "$2"
    as_lab createdb -T "$1" "$2"
    rm -rf "${state:?}/$4"; as_lab cp -a "$state/$3" "$state/$4"
    # The files Odoo keeps lie in a folder named after the database.
    if [ "$1" != "$2" ] && [ -d "$state/$4/filestore/$1" ]; then as_lab mv "$state/$4/filestore/$1" "$state/$4/filestore/$2"; fi
}

start_server() {
    database_is_up
    if is_running; then echo "http://127.0.0.1:$port already answers"; return; fi
    # shellcheck disable=SC2046
    as_lab setsid nohup "$venv/bin/python" "$source_dir/odoo-bin" $(odoo_options "$database" data) \
        --http-interface=127.0.0.1 --http-port="$port" --workers=0 --logfile="$state/odoo.log" --pidfile="$state/pid" >/dev/null 2>&1 < /dev/null &
    for _ in $(seq 1 60); do is_running && { echo "http://127.0.0.1:$port"; return; }; sleep 0.5; done
    echo "Odoo $release did not start; see $state/odoo.log" >&2; exit 1
}

is_running() { curl -sf --noproxy '*' -o /dev/null "http://127.0.0.1:$port/web/login" ; }

stop_server() {
    [ -s "$state/pid" ] || return 0
    local pid; pid="$(cat "$state/pid")"
    if tr '\0' ' ' < "/proc/$pid/cmdline" 2>/dev/null | grep -q "$source_dir/odoo-bin"; then
        kill "$pid"
        for _ in $(seq 1 40); do kill -0 "$pid" 2>/dev/null || break; sleep 0.25; done
        kill -9 "$pid" 2>/dev/null || true
    fi
    rm -f "$state/pid"
}

reset_database() {
    database_is_up
    stop_server
    copy_database "$template" "$database" data_template data
    start_server
}

where_is_it() {
    "$venv/bin/python" - "$state/keys.json" "$port" "$database" "$release" <<'PY'
import json, sys
keys = json.load(open(sys.argv[1]))
print(json.dumps({'release': sys.argv[4], 'base_url': f'http://127.0.0.1:{sys.argv[2]}', 'database': sys.argv[3], **keys}, indent=2, ensure_ascii=False))
PY
}

record() {
    reset_database >/dev/null
    local page="$HERE/../../docs/odoo/lab/$release.md" answers
    answers="$("$venv/bin/python" "$HERE/prove.py" "$state/keys.json" "http://127.0.0.1:$port" "$database" "$release")"
    "$venv/bin/python" - "$page" "$release" "$(git -C "$source_dir" log -1 --format='%H of %cs')" 3<<<"$answers" <<'PY'
import pathlib, sys
page = pathlib.Path(sys.argv[1])
mark = '<!-- Below this line: written by scripts/odoo-lab/lab.sh record. -->'
head = page.read_text().split(mark)[0] if page.exists() else f'# Odoo {sys.argv[2]} Community, as it answered\n\n'
page.write_text(head + mark + f'\n\n## Every question and its answer\n\nSource: `odoo/odoo` `{sys.argv[2]}` at `{sys.argv[3]}`.\n' + pathlib.Path('/dev/fd/3').read_text() + '\n')
PY
}

shape() {
    database_is_up
    # shellcheck disable=SC2046
    as_lab env ODOO_LAB_SHAPE="$state/shape.json" "$venv/bin/python" "$source_dir/odoo-bin" shell $(odoo_options "$database" data) --no-http --log-level=error < "$HERE/shape.py"
    cp "$state/shape.json" "$HERE/../../tests/Support/Odoo/shape-$release.json"
}

compare() {
    local home port_of_it=$((port - 200)) running today
    home="$(mktemp -d)"
    today="$(grep -oP '"write_date": "\K[0-9-]{10}' "$HERE/../../docs/odoo/lab/$release.md" | tail -1)"
    ODOO_LAB_TODAY="$today" ODOO_LAB_SIMULATOR="$home" ODOO_LAB_RELEASE="$release" php -S "127.0.0.1:$port_of_it" "$HERE/simulator.php" >"$home/log" 2>&1 &
    running=$!
    # shellcheck disable=SC2064
    trap "kill $running; rm -rf '$home'" EXIT
    until curl --silent --noproxy '*' --output /dev/null "http://127.0.0.1:$port_of_it/web/version"; do kill -0 "$running"; sleep 0.1; done
    export PYTHONDONTWRITEBYTECODE=1
    python3 "$HERE/prove.py" "$home/keys.json" "http://127.0.0.1:$port_of_it" "$database" "$release" >"$home/answers.md"
    python3 "$HERE/compare.py" "$HERE/../../docs/odoo/lab/$release.md" "$home/answers.md"
}

# The cases CI runs against the simulator, against the real one. More arguments go to phpunit.
accept() {
    reset_database >/dev/null
    (cd "$HERE/../.." && APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" ODOO_LAB_WHERE="$(where_is_it)" php -d memory_limit=1G vendor/bin/phpunit tests/Feature/Odoo/Lab/Acceptance "$@")
}

case "$command" in
    install) install_release ;;
    make) make_database ;;
    seed) seed_database ;;
    start) start_server ;;
    stop) stop_server ;;
    status) if is_running; then echo "running on http://127.0.0.1:$port"; else echo stopped; fi ;;
    reset) reset_database ;;
    where) where_is_it ;;
    prove) shift; shift || true; "$venv/bin/python" "$HERE/prove.py" "$state/keys.json" "http://127.0.0.1:$port" "$database" "$release" "$@" ;;
    record) record ;;
    shape) shape ;;
    compare) compare ;;
    accept) shift; shift || true; accept "$@" ;;
    *) sed -n '2,17p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; exit 2 ;;
esac
