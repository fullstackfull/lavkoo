#!/usr/bin/env bash
# Serves a world of tests/Support/ServesTheWorldOfATest.php on 127.0.0.1, for the tests of the two apps.
#
#   scripts/ci/serve-a-world.sh <folder> <port>            serves the world already kept in <folder>
#   scripts/ci/serve-a-world.sh <folder> <port> <test>     builds it first, with that test file
#
# It never opens another database than the file in <folder>, and it stays in the foreground: stop it and the server is gone.
set -euo pipefail

folder="${1:?the folder of the world}"
port="${2:?the port to answer on}"
cd "$(dirname "${BASH_SOURCE[0]}")/../.."

if [ -n "${3:-}" ]; then
    if [ -e "$folder/world.sqlite" ]; then
        echo "A world is already kept in $folder." >&2
        exit 1
    fi
    SERVED_WORLD_FOLDER="$folder" php vendor/bin/phpunit "$3" --filter 'test_the_world_is_kept'
fi

if [ ! -f "$folder/world.sqlite" ] || [ ! -f "$folder/server.env" ]; then
    echo "No world is kept in $folder." >&2
    exit 1
fi

while IFS='=' read -r name value; do
    export "$name=$value"
done < "$folder/server.env"

# The platform writes a word it does not know into its own language files. They are put back when the server stops.
words="$(mktemp -d)"
cp -a resources/lang/. "$words/"
server=''
provider=''
stop() {
    trap - EXIT INT TERM
    for started in $server $provider; do
        kill "$started" 2>/dev/null || true
        wait "$started" 2>/dev/null || true
    done
    cp -a "$words/." resources/lang/
    rm -rf -- "${words:?}"
}
trap 'stop; exit 0' EXIT INT TERM

# A world that takes card payments has a provider of its own beside it, which moves no money.
if [ -n "${STAND_IN_PROVIDER_PORT:-}" ]; then
    export STAND_IN_PROVIDER_FOLDER="$folder/provider"
    mkdir -p "$STAND_IN_PROVIDER_FOLDER"
    php -d variables_order=EGPCS -d opcache.jit_buffer_size=0 -S "127.0.0.1:$STAND_IN_PROVIDER_PORT" tests/Support/a-provider-that-takes-the-money.php &
    provider=$!
fi

# Several workers, because a page of an app asks several questions at once. The workers share one just-in-time compiler where PHP has it on, and one of them
# then dies now and again in the middle of an answer: 32 of 160 first questions came back empty with it, and none of 160 without. So it is off here.
export APP_URL="http://127.0.0.1:$port" PHP_CLI_SERVER_WORKERS=4
php -d variables_order=EGPCS -d opcache.jit_buffer_size=0 -S "127.0.0.1:$port" -t public tests/Support/the-server-of-a-world.php &
server=$!
wait "$server"
