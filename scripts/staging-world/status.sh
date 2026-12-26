#!/usr/bin/env bash
# What of the world is running, on which code, with how many rows.
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/lib.sh"
for name in nginx fpm redis outside pay worker-1 worker-2 scheduler; do is_up "$name" && echo "up    $name" || echo "DOWN  $name"; done
[ -f "$HOME_OF_WORLD/release.sha" ] && echo "code  $(tr '\n' ' ' < "$HOME_OF_WORLD/release.sha")"
iptables -S LAVKOO_WORLD >/dev/null 2>&1 && echo 'wall  up: nothing of the world reaches the internet' || echo 'WALL  DOWN'
printf 'http  '; curl -s --noproxy '*' -m 60 -o /dev/null -w '%{http_code} in %{time_total}s\n' "http://127.0.0.1:$PORT/" || true
mariadb -N "$DATABASE" -e "SELECT CONCAT('rows  ', (SELECT COUNT(*) FROM products), ' products, ', (SELECT COUNT(*) FROM users), ' customers, ', (SELECT COUNT(*) FROM orders), ' orders, ', (SELECT COUNT(*) FROM failed_jobs), ' failed jobs')" 2>/dev/null || true
for kept in "$SNAPSHOT"/*.world; do [ -d "$kept" ] && echo "snap  $(basename "$kept" .world), $(date -r "$kept" '+%F %T')"; done
