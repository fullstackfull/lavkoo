#!/usr/bin/env bash
# Starts the queue workers and the scheduler of the world. `down.sh workers` stops only these.
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/lib.sh"
queues="$(artisan gcc:storefront-queues --json 2>/dev/null | python3 -c 'import json,sys; r=json.load(sys.stdin); print(",".join(dict.fromkeys(["default"]+[m["queue"] for m in r["markets"] if m["queue"]]+["fulfillment"])))' 2>/dev/null || echo default,fulfillment)"
read_settings
at_work() { # NAME command...
  local name="$1"; shift
  start "$name" env -i -C "$RELEASE" PATH=/usr/bin:/bin HOME="$HOME_OF_WORLD" LANG=C.UTF-8 PHP_INI_SCAN_DIR=":$HOME_OF_WORLD/etc/php" "${settings[@]}" setpriv --regid "$GROUP" --clear-groups "$@"
}
for number in 1 2; do at_work "worker-$number" php -d memory_limit=1G artisan queue:work redis "--queue=$queues" --sleep=1 --tries=3 --timeout=170; done
at_work scheduler php -d memory_limit=1G artisan schedule:work
echo "world: two workers on $queues, and the scheduler"
