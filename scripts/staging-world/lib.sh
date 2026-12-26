# Shared by the scripts of the test world. Sourced, never run.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
HOME_OF_WORLD="${WORLD_HOME:-$HOME/.lavkoo-world}"
# What new.sh was told about this world, and the tree it was last given. What the shell says wins.
[ ! -f "$HOME_OF_WORLD/world.conf" ] || source "$HOME_OF_WORLD/world.conf"
TREE="${WORLD_TREE:-$(cat "$HOME_OF_WORLD/tree" 2>/dev/null || (cd "$HERE/../.." && pwd))}"
DATABASE="${WORLD_DATABASE:-lavkoo_world}"
PORT="${WORLD_PORTS:-8420}" # the first of ten that are this world's alone
MAIL_PORT=$((PORT + 1)) OUTSIDE_PORT=$((PORT + 2)) REDIS_PORT=$((PORT + 3)) PAY_PORT=$((PORT + 4)) CATCH_PORT=$((PORT + 5)) NAMES_PORT=$((PORT + 6))
GROUP="lavkoo$PORT" CHAIN="LAVKOO_WORLD_$PORT"
RELEASE="$HOME_OF_WORLD/release" RUN="$HOME_OF_WORLD/run" LOGS="$HOME_OF_WORLD/logs" SNAPSHOT="$HOME_OF_WORLD/snap"
FPM="${WORLD_FPM:-$(command -v php-fpm8.3 || command -v php-fpm || true)}"

stop() { echo "world: $*" >&2; exit 1; }
[[ "$DATABASE" =~ ^lavkoo_[a-z0-9_]+$ ]] || stop "'$DATABASE' is not the name of a test database (lavkoo_ and a word)."
[ ! -f "$HOME_OF_WORLD/world.env" ] || grep -qx "LAVKOO_TEST_WORLD=$DATABASE" "$HOME_OF_WORLD/world.env" || stop "world.env declares another database than '$DATABASE'."
case "$HOME_OF_WORLD" in /*/*) ;; *) stop "WORLD_HOME must be a folder of its own, and is '$HOME_OF_WORLD'." ;; esac
[ "$(id -u)" = 0 ] || stop "root is needed: the wall that keeps the world from reaching the internet is a firewall rule."

# The environment of the application and nothing else of this shell: no proxy, no token, no key of whoever started it.
read_settings() {
  settings=()
  local line
  while IFS= read -r line; do case "$line" in ''|'#'*) ;; *) settings+=("$line") ;; esac; done < "$HOME_OF_WORLD/world.env"
}
in_the_world() {
  local settings
  read_settings
  env -i PATH=/usr/bin:/bin HOME="$HOME_OF_WORLD" LANG=C.UTF-8 PHP_INI_SCAN_DIR=":$HOME_OF_WORLD/etc/php" "${settings[@]}" setpriv --regid "$GROUP" --clear-groups "$@"
}
artisan() { (cd "$RELEASE" && in_the_world php -d memory_limit=3G artisan "$@"); }

is_up() { [ -f "$RUN/$1.pid" ] && kill -0 "$(cat "$RUN/$1.pid")" 2>/dev/null; }
start() { # NAME command...
  local name="$1"; shift
  is_up "$name" && return 0
  setsid "$@" >> "$LOGS/$name.log" 2>&1 < /dev/null &
  echo $! > "$RUN/$name.pid"
}
halt() {
  local name="${1:?a name}" pid
  [ -f "$RUN/$name.pid" ] || return 0
  pid="$(cat "$RUN/$name.pid")"
  if kill -0 "$pid" 2>/dev/null; then
    kill -TERM -- "-$pid" 2>/dev/null || kill -TERM "$pid" 2>/dev/null || true
    for _ in $(seq 50); do kill -0 "$pid" 2>/dev/null || break; sleep 0.1; done
    kill -KILL -- "-$pid" 2>/dev/null || true
  fi
  : > "${RUN:?}/${name}.pid.old"; mv -f "${RUN:?}/${name}.pid" "${RUN:?}/${name}.pid.old"
}

wall_up() {
  local wall="iptables -w" nat="iptables -w -t nat" protocol
  getent group "$GROUP" >/dev/null || groupadd "$GROUP"
  wall_down
  $wall -N "$CHAIN"
  for protocol in tcp udp; do $wall -A "$CHAIN" -d 127.0.0.0/8 -p "$protocol" --dport "$PORT:$((PORT + 9))" -j RETURN; done
  $wall -A "$CHAIN" -d 127.0.0.0/8 -p tcp --dport "${WORLD_DB_PORT:-3306}" -j RETURN
  $wall -A "$CHAIN" -m conntrack --ctstate ESTABLISHED,RELATED -j RETURN
  $wall -A "$CHAIN" -j REJECT
  $wall -I OUTPUT -m owner --gid-owner "$GROUP" -j "$CHAIN"
  # What the application asks of the outside is answered by the stand-in, which writes it down.
  $nat -N "$CHAIN"
  $nat -A "$CHAIN" -p udp --dport 53 -j REDIRECT --to-ports "$NAMES_PORT"
  $nat -A "$CHAIN" -d 127.0.0.0/8 -j RETURN
  $nat -A "$CHAIN" -p tcp -j REDIRECT --to-ports "$CATCH_PORT"
  $nat -I OUTPUT -m owner --gid-owner "$GROUP" -j "$CHAIN"
}
wall_down() {
  local table
  getent group "$GROUP" >/dev/null || return 0
  for table in filter nat; do
    while iptables -w -t "$table" -D OUTPUT -m owner --gid-owner "$GROUP" -j "$CHAIN" 2>/dev/null; do :; done
    iptables -w -t "$table" -F "$CHAIN" 2>/dev/null || true
    iptables -w -t "$table" -X "$CHAIN" 2>/dev/null || true
  done
}
