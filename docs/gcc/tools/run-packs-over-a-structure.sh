#!/usr/bin/env bash
#
# Runs the Saudi golden answers (`m:491`) and the pilot-server tests (`m:927`) over the tables of a real database, and says on what.
#
#   DB_HOST=… DB_DATABASE=<a throwaway database whose name contains "test"> DB_USERNAME=… DB_PASSWORD=… \
#     bash docs/gcc/tools/run-packs-over-a-structure.sh /path/to/structure.sql [report file]
#
# The structure file is made by scripts/deploy/export-structure.sh. The database is EMPTIED before every test, and a file that holds a row is refused.
# Run it once on MySQL 8 and once on the engine the server runs. A red test is a difference between the real tables and the ones the tests
# were written over: it is read and explained, never recorded away.

set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../../.."

[ -f "${1:-}" ] || { echo "Name the structure file." >&2; exit 2; }
STRUCTURE="$(realpath "$1")"
REPORT="${2:-/dev/null}"
export TEST_OVER_STRUCTURE_FILE="$STRUCTURE" EXPECT_DB_DRIVER=mysql DB_CONNECTION=mysql

{
  echo "commit:    $(git rev-parse HEAD)$([ -z "$(git status --porcelain --untracked-files=no)" ] || echo ' with changes that are not committed')"
  echo "structure: sha256 $(sha256sum "$STRUCTURE" | cut -d' ' -f1), $(grep -c '^CREATE TABLE ' "$STRUCTURE") tables"
  echo "engine:    $(php -r '
    $server = getenv("DB_SOCKET") ? "unix_socket=" . getenv("DB_SOCKET") : "host=" . (getenv("DB_HOST") ?: "127.0.0.1") . ";port=" . (getenv("DB_PORT") ?: "3306");
    echo (new PDO("mysql:" . $server, getenv("DB_USERNAME"), getenv("DB_PASSWORD") ?: ""))->query("SELECT VERSION()")->fetchColumn();')"
} | tee "$REPORT"

STATUS=0
for PACK in "the Saudi golden answers|tests/Feature/Address/SaudiGoldenResponsesTest.php" "the pilot server|tests/Feature/Fulfillment --filter PilotServer"; do
  echo "--- ${PACK%%|*}" | tee -a "$REPORT"
  # shellcheck disable=SC2086
  php vendor/bin/phpunit -c phpunit.mysql.xml ${PACK#*|} 2>&1 | tee -a "$REPORT" || STATUS=1
done
exit "$STATUS"
