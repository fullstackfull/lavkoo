#!/usr/bin/env bash
# The two apps talk to this server: each app's `test/served_world` runs against the world this repository serves for it.
#
#   scripts/ci/the-apps-against-this-server.sh <the customer app's checkout> <the seller app's checkout>
#
# Nothing leaves this machine: the worlds answer on 127.0.0.1, and the apps' tests refuse every other address. Flutter has to be in PATH. A test that skips
# itself is a failure here, because here it has a server to ask.
set -euo pipefail

customer="$(cd "${1:?the checkout of lavkooapp}" && pwd)"
seller="$(cd "${2:?the checkout of lavkooappseller}" && pwd)"
cd "$(dirname "${BASH_SOURCE[0]}")/../.."

work="$(mktemp -d)"
server=''
stop() {
    [ -z "$server" ] || kill "$server" 2>/dev/null || true
    [ -z "$server" ] || wait "$server" 2>/dev/null || true
    server=''
}
trap 'stop; rm -rf -- "${work:?}"' EXIT

# <name> <checkout of the app> <test that builds its world> <port>
ask() {
    echo "::group::The $1 app at $(git -C "$2" rev-parse HEAD)"
    SERVED_WORLD_PROVIDER_PORT="$(($4 + 1))" bash scripts/ci/serve-a-world.sh "$work/$1" "$4" "$3" > "$work/$1.log" 2>&1 &
    server=$!
    for _ in $(seq 1 240); do
        curl --noproxy '*' --silent --output /dev/null "http://127.0.0.1:$4/" && break
        kill -0 "$server" 2>/dev/null || { cat "$work/$1.log"; return 1; }
        sleep 0.5
    done

    local status=0
    (cd "$2" && SERVED_WORLD_ADDRESS="http://127.0.0.1:$4" timeout 900 flutter test --dart-define=GCC_STOREFRONTS_ENABLED=true --reporter expanded test/served_world) \
        2>&1 | tee "$work/$1.txt" || status=$?
    stop
    if grep --quiet '^Skipped: ' "$work/$1.txt" || ! grep --quiet 'All tests passed!' "$work/$1.txt"; then
        status=1
    fi
    echo '::endgroup::'
    if [ "$status" -ne 0 ]; then
        echo "::error::The $1 app and this server do not agree."
        tail -40 "$work/$1.log"
        grep --no-filename --text ' testing.ERROR' "$work/$1"/storage/logs/*.log | cut -c1-400 | tail -10 || true
    fi

    return "$status"
}

failed=0
ask customer "$customer" tests/Feature/Storefront/TheCustomerAppsWorldIsServedTest.php 8821 || failed=1
ask seller "$seller" tests/Feature/Storefront/TheSellerAppsWorldIsServedTest.php 8811 || failed=1
exit "$failed"
