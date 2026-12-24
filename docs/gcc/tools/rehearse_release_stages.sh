#!/usr/bin/env bash
#
# Builds the six packages of SECURITY_RELEASE_PLAN.md in order, applies each one to a scratch copy of the baseline, verifies it,
# then takes all six back and compares the tree with the baseline it started from. Nothing outside the work directory is touched:
# no server, no database, no production, no secrets. It is the rehearsal of the plan's "By stage" recipe, run against a copy.
#
#   bash docs/gcc/tools/rehearse_release_stages.sh [WORKDIR] [REPO]
#
# Each stage's package is built with the builder of ITS OWN release commit, which is what the plan says to do and what the current
# builder enforces: it refuses to package a release whose own scripts/deploy/deploy.php differs from the one it would carry.
#
# What it asserts, per stage, is the plan's own numbers: how many files the package holds, how many files have to move by hand
# because an overlay cannot carry them, and the states `verify` reports on the tree the previous stages left.
set -u

W=${1:-/tmp/rehearse-release-stages}
REPO=${2:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)}
BASELINE=698aa1e74afb43eedc37fe2a683c6aae6002b8bc
S0=b83fd1895a885af8b618ce3ff8a3869c8186b731
# The all-at-once package of section 1B: the whole release in one, built from the package branch whose tree is the hotfix tip with the
# files an overlay cannot carry put back to their baseline versions. Its expected shape, from the plan: files, migrations, verify.
ALL_AT_ONCE=0969c157305e76bf56ba1353914f59c10d2b4f6d
ALL_AT_ONCE_FILES=211
ALL_AT_ONCE_MIGRATIONS=3
ALL_AT_ONCE_VERIFY="CLEAN=177 MERGE=7 NEW=27"

# stage:tip:files:by-hand:migrations:verify, from the two tables of SECURITY_RELEASE_PLAN.md. The tips are the stage tips the plan
# prints; tests/Unit/Ci/ReleaseStageRehearsalMatchesThePlanTest.php holds this table against the plan's own, so the two cannot drift.
STAGES=(
  "0:$S0:3:0:0:CLEAN=3"
  "1:779a3e5046b716474f1e889a4681260549b744e7:50:0:3:CLEAN=36 MERGE=7 NEW=7"
  "2:b7842fa1f3462bac3d059fa8be5dbf96ed8dc953:97:4:0:CLEAN=87 MERGE=7 NEW=3"
  "3:6263b8b398739812c9cd10001aa61a391a0fc3d9:19:4:0:CLEAN=16 NEW=3"
  "4:53ba4a2591a33be63eeee35d91ac75bcbf610f4d:73:5:0:CLEAN=56 MERGE=3 NEW=14"
  "5:665057a5d839f3626663dc451f88965a60e51893:4:5:0:CLEAN=3 MERGE=1"
)

LOG=$W/REHEARSAL.md
# What a rehearsal has to leave behind (docs/gcc/STAGING_PLAN.md, section 6): every line said here is also written to the log, with its time.
say() { echo "$*"; [ ! -f "$LOG" ] || printf '* %s %s\n' "$(date -u +%H:%M:%S)" "$*" >> "$LOG"; }
fail() { say "STOPPED: $*" >&2; exit 1; }
for revision in "$BASELINE" "$S0" "$ALL_AT_ONCE" $(printf '%s\n' "${STAGES[@]}" | cut -d: -f2); do
  git -C "$REPO" cat-file -e "${revision}^{commit}" 2>/dev/null \
    || fail "$REPO has no commit $revision. Fetch the release branches first: git fetch origin 'gcc/release/*:refs/remotes/origin/gcc/release/*'"
done

rm -rf "$W"; mkdir -p "$W/app" "$W/backups" "$W/packages" "$W/by-hand"
{
  printf '# Rehearsal of the release stages\n\nDate: %s. Who: %s. ' "$(date -u +'%Y-%m-%d %H:%M UTC')" "${REHEARSED_BY:-$(id -un)@$(uname -n)}"
  printf 'The rehearsal script: %s. The copy starts at: %s. Engine and switches: none, no database is used.\n\n' "$(git -C "$REPO" rev-parse HEAD)" "$BASELINE"
} > "$LOG"
git -C "$REPO" archive "$BASELINE" | tar -x -C "$W/app"
git -C "$REPO" archive "$BASELINE" | tar -x -C "$W" --one-top-level=baseline
git clone --quiet --local --no-hardlinks --shared "$REPO" "$W/repo" 2>/dev/null || fail "could not clone $REPO into $W/repo"
cd "$W/repo"
git() { command git -c user.name=rehearsal -c user.email=rehearsal@localhost "$@"; }

# Stage 4 is built on top of stage 0, which went out first: both ends of its range carry the hotfix, so the package does not take it back.
withTheHotfix() { git checkout --quiet --detach "$1" && git cherry-pick "$S0" >/dev/null 2>&1 && git rev-parse HEAD; }

previous=$BASELINE
for stage in "${STAGES[@]}"; do
  IFS=: read -r n tip files byHand migrations expected <<<"$stage"
  base=$previous head=$tip
  if [ "$n" = 4 ]; then base=$(withTheHotfix "$previous"); head=$(withTheHotfix "$tip"); fi

  # The builder of the release itself, and its refusals: the files an overlay cannot carry are the ones that move by hand.
  built=$(php scripts/deploy/build-overlay.php --repo=. --base="$base" --head="$head" --out="$W/packages/probe-$n" 2>&1)
  manual=$(printf '%s\n' "$built" | sed -n 's/^  - \(.*\) changes, and an overlay.*/\1/p' | sort -u)
  rm -rf "$W/packages/probe-$n"
  [ "$(printf '%s' "$manual" | grep -c .)" = "$byHand" ] \
    || fail "stage $n: the plan says $byHand file(s) move by hand, the build names $(printf '%s' "$manual" | grep -c .): $(echo $manual)"

  git checkout --quiet --detach "$head"
  if [ -n "$manual" ]; then
    git checkout --quiet "$base" -- $manual
    git commit --quiet -m "stage $n without the files that move by hand"
    mkdir -p "$W/by-hand/$n"
    git archive "$tip" -- $manual | tar -x -C "$W/by-hand/$n"
  fi
  php scripts/deploy/build-overlay.php --repo=. --base="$base" --head="$(git rev-parse HEAD)" --out="$W/packages/$n" --archive >/dev/null 2>&1 \
    || fail "stage $n: the package did not build"
  held=$(php -r '$m=json_decode(file_get_contents($argv[1]."/MANIFEST.json"),true);echo count($m["files"]);' "$W/packages/$n")
  [ "$held" = "$files" ] || fail "stage $n: the plan says the package holds $files file(s), it holds $held"
  carried=$(php -r '$m=json_decode(file_get_contents($argv[1]."/MANIFEST.json"),true);echo count($m["migrations"] ?? []);' "$W/packages/$n")
  [ "$carried" = "$migrations" ] || fail "stage $n: the plan says the package carries $migrations migration(s), it carries $carried"

  # The deployer the package carries, which is the one the server runs: a package is deployed by its own reviewed copy, never by
  # whatever happens to be checked out here.
  states=$(php "$W/packages/$n/deploy.php" verify --app="$W/app" --package="$W/packages/$n" --json \
    | php -r '$r=json_decode(stream_get_contents(STDIN),true);$c=$r["counts"]??[];ksort($c);$out=[];foreach($c as $k=>$v)$out[]="$k=$v";echo ($r["ok"]??false)?implode(" ",$out):"NOT OK";')
  [ "$states" = "$expected" ] || fail "stage $n: the plan says verify reports '$expected', it reports '$states'"

  php "$W/packages/$n/deploy.php" apply --app="$W/app" --package="$W/packages/$n" --yes --backup-dir="$W/backups/$n" >/dev/null \
    || fail "stage $n: apply failed"
  [ -d "$W/by-hand/$n" ] && (cd "$W/by-hand/$n" && find . -type f | sed 's#^\./##' | while read -r file; do
    mkdir -p "$W/app/$(dirname "$file")"; cp "$file" "$W/app/$file"
  done)
  say "stage $n: $files file(s) packaged, $byHand by hand, $migrations migration(s), verify $expected, applied"
  # Stage 0 is the hotfix that goes out first and is not part of the chain: stages 1 to 3 are built on the baseline it was cut from,
  # which is why their packages leave its three files alone, and stage 4, whose range does touch them, carries it at both ends.
  [ "$n" = 0 ] || previous=$tip
done

for n in 5 4 3 2 1 0; do
  php "$W/packages/$n/deploy.php" rollback --backup-dir="$W/backups/$n" --app="$W/app" >/dev/null \
    || fail "stage $n: rollback failed"
done
say "all six taken back, newest first"

# Two kinds of file are not the baseline again, and both are the deployment's own design rather than a failure of it:
#   - the files that moved by hand, which the deployer never wrote and therefore never backed up;
#   - a language file, which the site rewrites itself, so a rollback takes the release's keys out of it instead of copying a file
#     over the keys the site has written since. The keys must be the baseline's again; the bytes are the deployer's own
#     serialisation (the deployer in this repository's tree puts an untouched one back byte for byte -- the release's does not).
left=$(diff -rq "$W/baseline" "$W/app" 2>/dev/null | sed 's#^Files '"$W"'/baseline/##;s# and .* differ$##' | sort -u)
byHandPaths=$(find "$W/by-hand" -type f | sed "s#$W/by-hand/[0-9]*/##" | sort -u)
languageFiles=$(printf '%s\n' "$left" | grep -E '^resources/lang/[a-z_]+/new-messages\.php$' || true)
unexpected=$(comm -23 <(printf '%s\n' "$left") <(printf '%s\n' "$byHandPaths" "$languageFiles" | sort -u))
[ -z "$unexpected" ] || fail "these differ from the baseline, and neither moved by hand nor is a language file: $(echo $unexpected)"

for file in $languageFiles; do
  php -r '
    $baseline = include $argv[1];
    $now = include $argv[2];
    ksort($baseline);
    ksort($now);
    if ($baseline !== $now) {
      $added = array_diff_key($now, $baseline);
      $gone = array_diff_key($baseline, $now);
      fwrite(STDERR, $argv[3] . ": the rollback did not leave the keys the baseline had (" . count($added) . " added, " . count($gone) . " missing).\n");
      exit(1);
    }
  ' "$W/baseline/$file" "$W/app/$file" "$file" || fail "$file came back with different messages, not just different formatting"
done

say "$(printf '%s' "$left" | grep -c .) file(s) differ from the baseline: $(printf '%s' "$byHandPaths" | grep -c .) that moved by hand and have no backup, $(printf '%s' "$languageFiles" | grep -c .) language file(s) whose messages are the baseline's again but whose formatting is the deployer's."

# Shipping all five stages at once is the same procedure with the one package of section 1B, and it is rehearsed the same way, on its
# own copy of the baseline. It carries nothing by hand: the package branch's tree already has those 17 files at their baseline
# versions, so this path leaves them to the manual archive exactly as the staged path does.
ALL="$W/all"
mkdir -p "$ALL/app"
git -C "$REPO" archive "$BASELINE" | tar -x -C "$ALL/app"
git checkout --quiet --detach "$ALL_AT_ONCE"
php scripts/deploy/build-overlay.php --repo=. --base="$BASELINE" --head="$ALL_AT_ONCE" --out="$ALL/package" --archive >/dev/null 2>&1 \
  || fail "the all-at-once package did not build"
held=$(php -r '$m=json_decode(file_get_contents($argv[1]."/MANIFEST.json"),true);echo count($m["files"]);' "$ALL/package")
[ "$held" = "$ALL_AT_ONCE_FILES" ] || fail "all at once: the plan says the package holds $ALL_AT_ONCE_FILES file(s), it holds $held"
carried=$(php -r '$m=json_decode(file_get_contents($argv[1]."/MANIFEST.json"),true);echo count($m["migrations"] ?? []);' "$ALL/package")
[ "$carried" = "$ALL_AT_ONCE_MIGRATIONS" ] || fail "all at once: the plan says $ALL_AT_ONCE_MIGRATIONS migration(s), the package carries $carried"

states=$(php "$ALL/package/deploy.php" verify --app="$ALL/app" --package="$ALL/package" --json \
  | php -r '$r=json_decode(stream_get_contents(STDIN),true);$c=$r["counts"]??[];ksort($c);$out=[];foreach($c as $k=>$v)$out[]="$k=$v";echo ($r["ok"]??false)?implode(" ",$out):"NOT OK";')
[ "$states" = "$ALL_AT_ONCE_VERIFY" ] || fail "all at once: the plan says verify reports '$ALL_AT_ONCE_VERIFY', it reports '$states'"
php "$ALL/package/deploy.php" apply --app="$ALL/app" --package="$ALL/package" --yes --backup-dir="$ALL/backup" >/dev/null \
  || fail "all at once: apply failed"
applied=$(php "$ALL/package/deploy.php" verify --app="$ALL/app" --package="$ALL/package" --json \
  | php -r '$r=json_decode(stream_get_contents(STDIN),true);$c=$r["counts"]??[];echo (int) ($c["ALREADY_APPLIED"] ?? 0);')
[ "$applied" = "$ALL_AT_ONCE_FILES" ] || fail "all at once: after applying, $applied of $ALL_AT_ONCE_FILES file(s) read as already applied"
php "$ALL/package/deploy.php" rollback --backup-dir="$ALL/backup" --app="$ALL/app" >/dev/null || fail "all at once: rollback failed"
leftAll=$(diff -rq "$W/baseline" "$ALL/app" 2>/dev/null | sed 's#^Files '"$W"'/baseline/##;s# and .* differ$##' | sort -u)
notLanguage=$(printf '%s\n' "$leftAll" | grep -vE '^resources/lang/[a-z_]+/new-messages\.php$' || true)
[ -z "$(printf '%s' "$notLanguage" | grep -c . | grep -v '^0$')" ] \
  || fail "all at once: these differ from the baseline after the rollback and are not language files: $(echo $notLanguage)"
say "all at once: $ALL_AT_ONCE_FILES file(s) packaged, $ALL_AT_ONCE_MIGRATIONS migration(s), verify $ALL_AT_ONCE_VERIFY, applied, all $applied already applied, rolled back"

say "rehearsal complete: the six stage packages and the one all-at-once package build, verify, apply and roll back as the plan says."
