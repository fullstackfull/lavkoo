#!/usr/bin/env bash
# The two apps talk to this server: each app's `test/served_world` runs against the world this repository serves for it.
#
#   scripts/ci/the-apps-against-this-server.sh <the customer app's checkout> <the seller app's checkout>
#   PHONE=<the serial of an emulator> scripts/ci/the-apps-against-this-server.sh <one of the two, or '' for the one left out> <the other>
#
# First the whole app is opened, from its own start, and walked through as a person walks through it (`the_whole_app_*`); then its requests are read one by
# one. The walk comes first because it is the one that counts the orders of a new world, and it is a build of its own, made for this server.
#
# With PHONE the same walk is walked on a phone instead (`integration_test`), which reaches this machine's 127.0.0.1 through `adb reverse`.
#
# Nothing leaves this machine: the worlds answer on 127.0.0.1, and the apps' tests refuse every other address. Flutter has to be in PATH. A test that skips
# itself is a failure here, because here it has a server to ask.
set -euo pipefail

phone="${PHONE:-}"
if [ -z "$phone" ]; then
    : "${1:?the checkout of lavkooapp}" "${2:?the checkout of lavkooappseller}"
fi
customer="$([ -z "${1:-}" ] || { cd "$1" && pwd; })"
seller="$([ -z "${2:-}" ] || { cd "$2" && pwd; })"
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

    local status=0 walks requests
    local -a runs
    walks="$(cd "$2" && ls test/served_world/the_whole_app_*_test.dart)"
    requests="$(cd "$2" && ls test/served_world/*_test.dart | grep --invert-match '/the_whole_app_')"
    runs=("--dart-define=SHOP_ADDRESS=http://127.0.0.1:$4 $walks" "$requests")
    if [ -n "$phone" ]; then
        adb -s "$phone" reverse "tcp:$4" "tcp:$4"
        adb -s "$phone" reverse "tcp:$(($4 + 1))" "tcp:$(($4 + 1))"
        runs=("--dart-define=SHOP_ADDRESS=http://127.0.0.1:$4 --device-id $phone integration_test")
    fi
    for run in "${runs[@]}"; do
        # shellcheck disable=SC2086 # A run is a list of words, and no file of it holds a space.
        (cd "$2" && SERVED_WORLD_ADDRESS="http://127.0.0.1:$4" timeout "${LONGEST_RUN:-900}" flutter test --dart-define=GCC_STOREFRONTS_ENABLED=true --reporter expanded $run) \
            2>&1 | tee "$work/$1.txt" || status=$?
        if grep --quiet '^Skipped: ' "$work/$1.txt" || ! grep --quiet 'All tests passed!' "$work/$1.txt"; then
            status=1
        fi
    done
    stop
    echo '::endgroup::'
    if [ "$status" -ne 0 ]; then
        echo "::error::The $1 app and this server do not agree."
        tail -40 "$work/$1.log"
        grep --no-filename --text ' testing.ERROR' "$work/$1"/storage/logs/*.log | cut -c1-400 | tail -10 || true
    fi

    return "$status"
}

failed=0
[ -z "$customer" ] || ask customer "$customer" tests/Feature/Storefront/TheCustomerAppsWorldIsServedTest.php 8821 || failed=1
[ -z "$seller" ] || ask seller "$seller" tests/Feature/Storefront/TheSellerAppsWorldIsServedTest.php 8811 || failed=1
exit "$failed"
