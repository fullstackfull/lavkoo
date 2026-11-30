#!/usr/bin/env bash
#
# Runs the whole PHPUnit gate as a SEQUENCE OF CHUNKS instead of one process, because one process did not finish:
# two attempts at the whole suite were killed by their outer `timeout` at about 78% of 14,644 tests (phpunit exit 124
# both times) with one `F` seen and never named. A chunk that finishes is evidence; a chunk that is killed is not, and
# this script is written so the difference is never guessable.
#
# What it guarantees, each one learned from a near-miss recorded in docs/gcc/EXECUTION_STATE.md:
#
#   * PHPUNIT's exit code is recorded, not the shell's. `$?` is read on the line after phpunit and nowhere else.
#   * Every chunk's FULL output is kept in its own file. phpunit prints its failure list at the END, so a truncated
#     log always reads as zero failures.
#   * A path that does not exist is a FAILURE here. phpunit exits 0 when given one, so a mistyped chunk would
#     otherwise be a green chunk that ran nothing.
#   * A chunk killed by the timeout is reported as TIMEOUT and never as a pass.
#   * The chunks are checked to COVER tests/Unit and tests/Feature exactly once each -- no directory left out, none
#     counted twice -- before anything runs. A gate that silently skips a directory is the failure mode this whole
#     exercise exists to end.
#
# Usage:
#   scripts/ci/gate-in-chunks.sh [--out DIR] [--timeout SECONDS] [--chunks FILE] [--only NAME]...
#
#   --chunks FILE   one chunk per line: `name<TAB>path [path...]`. Default: scripts/ci/gate-chunks.txt
#   --out DIR       where the logs go. Default: storage/gate/<timestamp>
#   --timeout N     per-chunk wall clock, seconds. Default 3600.
#   --only NAME     run just this chunk (repeatable). Coverage is still reported but not enforced.
#   --config FILE   the phpunit configuration to run with. REQUIRED for a real-engine run: the default phpunit.xml
#                   pins DB_CONNECTION=sqlite with <server> entries, and a <server> entry OVERRIDES the environment,
#                   so a run that exports DB_CONNECTION=mysql and forgets this silently runs on in-memory SQLite and
#                   reports a green real-engine gate that never touched the engine. Use phpunit.mysql.xml, which
#                   leaves the database to the environment. tests/Feature/CiDatabaseTest is the backstop and is
#                   deliberately in a chunk of the real-engine list.
#   --partial       the chunks deliberately do not cover everything (the real-engine gate does not, because
#                   CI does not run every directory on a real engine). Coverage is reported and the gap is
#                   named; it is not a refusal. Never pass it for a run you intend as the whole gate.
#
# The environment is the caller's: EXPECT_DB_DRIVER, DB_* and the rest are read by the tests themselves, exactly as
# .github/workflows/ci.yml sets them.

set -u -o pipefail

cd "$(dirname "$0")/../.." || exit 2

chunk_file="scripts/ci/gate-chunks.txt"
out_dir=""
per_chunk_timeout=3600
only=()
partial=false
allow_concurrent=false
config=""

while [ $# -gt 0 ]; do
    case "$1" in
        --chunks)  chunk_file="$2"; shift 2 ;;
        --out)     out_dir="$2"; shift 2 ;;
        --timeout) per_chunk_timeout="$2"; shift 2 ;;
        --only)    only+=("$2"); shift 2 ;;
        --partial) partial=true; shift ;;
        --allow-concurrent) allow_concurrent=true; shift ;;
        --config)  config="$2"; shift 2 ;;
        *) echo "unknown argument: $1" >&2; exit 2 ;;
    esac
done

# A second phpunit already running in THIS worktree would race this gate, and the race is silent. Both processes write
# resources/lang/*/new-messages.php through the same atomic replace and both put it back from their own once-per-process
# copy, so one process's restore can land between the other's before-hash and its after-assert. Measured: a 3,053-test
# sweep reported one language-file guard failure that the same test passed alone on BOTH engines, because a single
# unrelated test had been started in the same worktree while the sweep ran. The result looked like a product defect and
# was a process error, which is the expensive kind.
#
# It is also the frozen-tree rule with teeth: a gate measures the tree as it was when it started, and anything else
# working in that tree while it runs makes its later chunks measure something else.
tree_root=$(cd "$(git rev-parse --show-toplevel 2>/dev/null || pwd)" && pwd -P)
intruders=""
for pid in $(pgrep -f 'vendor/bin/phpunit' 2>/dev/null || true); do
    [ "$pid" = "$$" ] && continue
    pid_cwd=$(readlink -f "/proc/$pid/cwd" 2>/dev/null) || continue
    case "$pid_cwd" in
        "$tree_root"|"$tree_root"/*) intruders="$intruders  pid $pid in $pid_cwd
" ;;
    esac
done
if [ -n "$intruders" ] && [ "$allow_concurrent" != true ]; then
    printf 'phpunit is already running in this worktree, and a gate run shares its language files and its tree:\n%s' "$intruders" >&2
    echo "run the gate in a worktree of its own, or pass --allow-concurrent if you have a reason this cannot race" >&2
    exit 2
fi

[ -f "$chunk_file" ] || { echo "no chunk file at $chunk_file" >&2; exit 2; }
[ -z "$config" ] || [ -f "$config" ] || { echo "no phpunit configuration at $config" >&2; exit 2; }
[ -x vendor/bin/phpunit ] || { echo "vendor/bin/phpunit is not there: composer install first" >&2; exit 2; }

[ -n "$out_dir" ] || out_dir="storage/gate/$(date -u +%Y%m%d-%H%M%S)"
mkdir -p "$out_dir" || exit 2

names=()
paths=()
while IFS=$'\t' read -r name path_list; do
    case "$name" in ''|'#'*) continue ;; esac
    names+=("$name")
    paths+=("$path_list")
done < "$chunk_file"

[ ${#names[@]} -gt 0 ] || { echo "the chunk file names no chunks" >&2; exit 2; }

# Every path must exist. phpunit exits 0 on a path it cannot find, so this is the one check that stops a chunk from
# being green because it ran nothing at all.
missing=0
for i in "${!names[@]}"; do
    for p in ${paths[$i]}; do
        [ -e "$p" ] || { echo "chunk ${names[$i]}: no such path: $p" >&2; missing=1; }
    done
done
[ "$missing" -eq 0 ] || exit 2

# Coverage: every immediate child of tests/Unit and tests/Feature has to appear in exactly one chunk, either itself or
# through an ancestor. Reported always; enforced only on a full run.
coverage_report() {
    local child owner hits
    local gaps=0 doubles=0
    for child in tests/Unit/* tests/Feature/*; do
        [ -e "$child" ] || continue
        # Only what phpunit would actually collect: a directory, or a file named *Test.php. A helper base class sitting
        # beside the tests (tests/Feature/OrderPipelineTestCase.php) is not a test and owning it would prove nothing.
        if [ -f "$child" ]; then case "$child" in *Test.php) ;; *) continue ;; esac; fi
        hits=0; owner=""
        for i in "${!names[@]}"; do
            for p in ${paths[$i]}; do
                case "$child" in
                    "$p"|"$p"/*) hits=$((hits+1)); owner="${names[$i]}" ;;
                    *) case "$p" in "$child"/*) hits=$((hits+1)); owner="${names[$i]}" ;; esac ;;
                esac
            done
        done
        if [ "$hits" -eq 0 ]; then echo "NOT IN ANY CHUNK: $child"; gaps=$((gaps+1))
        elif [ "$hits" -gt 1 ]; then echo "IN $hits CHUNKS: $child (last: $owner)"; doubles=$((doubles+1))
        fi
    done
    echo "coverage: $gaps not covered, $doubles covered more than once"
    [ "$gaps" -eq 0 ] && [ "$doubles" -eq 0 ]
}

{
    echo "# gate started $(date -u +%FT%TZ)"
    echo "# head: $(git rev-parse HEAD 2>/dev/null)"
    echo "# tree: $(git status --porcelain 2>/dev/null | wc -l) files dirty"
    echo "# driver: ${EXPECT_DB_DRIVER:-<unset>}  db: ${DB_CONNECTION:-<unset>} ${DB_DATABASE:-}"
    echo "# phpunit config: ${config:-phpunit.xml (the default, which PINS SQLite)}"
    echo "# per-chunk timeout: ${per_chunk_timeout}s"
    echo
    coverage_report
} | tee "$out_dir/coverage.txt"

# A chunk list that covers a directory TWICE is wrong whatever the run is for -- it costs wall clock and
# makes the totals mean nothing -- so that half is enforced even for a partial run. Only the gap is waived.
if [ ${#only[@]} -eq 0 ]; then
    if [ "$partial" = true ]; then
        grep -qE "^coverage: [0-9]+ not covered, 0 covered more than once$" "$out_dir/coverage.txt" || {
            echo "a chunk list may leave a directory out with --partial, but never cover one twice" >&2
            exit 2
        }
        echo "PARTIAL run: the directories listed above as NOT IN ANY CHUNK are not tested by it."
    else
        grep -q "^coverage: 0 not covered, 0 covered more than once$" "$out_dir/coverage.txt" || {
            echo "the chunks do not cover tests/Unit and tests/Feature exactly once; refusing to run a gate that proves less than it claims" >&2
            exit 2
        }
    fi
fi

summary="$out_dir/summary.tsv"
printf 'chunk\tphpunit_exit\tverdict\ttests\tassertions\tfailures\terrors\tskipped\tseconds\tlog\n' > "$summary"

wanted() {
    [ ${#only[@]} -eq 0 ] && return 0
    local n
    for n in "${only[@]}"; do [ "$n" = "$1" ] && return 0; done
    return 1
}

worst=0
for i in "${!names[@]}"; do
    name="${names[$i]}"
    wanted "$name" || continue
    log="$out_dir/$name.log"
    started=$(date +%s)

    echo ">>> $name : ${paths[$i]}"
    timeout --signal=TERM --kill-after=60 "$per_chunk_timeout" \
        vendor/bin/phpunit ${config:+-c "$config"} --display-skipped --do-not-cache-result ${paths[$i]} > "$log" 2>&1
    phpunit_exit=$?   # PHPUNIT's code. Nothing may come between it and the line above.

    seconds=$(( $(date +%s) - started ))

    case "$phpunit_exit" in
        0)   verdict=PASS ;;
        124|137) verdict=TIMEOUT ;;
        *)   verdict=FAIL ;;
    esac

    # The counts phpunit prints in its last lines. Absent on a timeout, which is the point: a killed chunk has no
    # totals, so it cannot be read as a pass with some tests missing.
    totals=$(grep -E '^(OK|Tests:|OK, but)' "$log" | tail -1)
    tests=$(sed -n 's/.*Tests: \([0-9]*\).*/\1/p' <<< "$totals")
    [ -n "$tests" ] || tests=$(sed -n 's/^OK (\([0-9]*\) test.*/\1/p' <<< "$totals")
    assertions=$(sed -n 's/.*[Aa]ssertions: \([0-9]*\).*/\1/p' <<< "$totals")
    failures=$(sed -n 's/.*Failures: \([0-9]*\).*/\1/p' <<< "$totals")
    errors=$(sed -n 's/.*Errors: \([0-9]*\).*/\1/p' <<< "$totals")
    skipped=$(sed -n 's/.*Skipped: \([0-9]*\).*/\1/p' <<< "$totals")

    printf '%s\t%s\t%s\t%s\t%s\t%s\t%s\t%s\t%s\t%s\n' \
        "$name" "$phpunit_exit" "$verdict" "${tests:-?}" "${assertions:-?}" \
        "${failures:-0}" "${errors:-0}" "${skipped:-0}" "$seconds" "$log" >> "$summary"

    echo "    phpunit exit: $phpunit_exit ($verdict) in ${seconds}s -> $log"

    # The named failures, so the next reader does not have to open the log to learn what broke.
    if [ "$verdict" = FAIL ]; then
        sed -n '/^There \(was\|were\) [0-9]* \(failure\|error\)/,$p' "$log" \
            | grep -E '^[0-9]+\) ' | sed 's/^/    /'
    fi

    [ "$phpunit_exit" -gt "$worst" ] && worst=$phpunit_exit
done

echo
# Aligned by awk rather than by `column`, which is not installed everywhere this runs.
awk -F'\t' '{ for (i = 1; i <= NF; i++) printf "%-28s", $i; print "" }' "$summary"
echo
echo "logs: $out_dir"
exit "$worst"
