# Handoff -- round 20: the needle that wrapped, and the guard that can see a merge

**Written:** 2026-12-14 06:31 UTC (round 20, second pass, after CI judged it)
**Repository:** `fullstackfull/lavkoo`
**Branch:** `claude/r20-the-stock-census-main-went-red-on-179717513021789`
**Pull request:** [229](https://github.com/fullstackfull/lavkoo/pull/229), draft, base `main`
**Remote HEAD when this was written:** `6908f1c51ce789695a3901a1d638bdd28c5e4f40` (read back from GitHub with `gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'`, equal to local HEAD, 50 commits ahead of `origin/main`, working tree clean)
**`main`:** `47b612a9` (round 19, PR 228, merged 2026-12-13), now declared as such in one machine-readable line of `docs/gcc/EXECUTION_STATE.md`. Nothing is deployed; the pilot server runs `698aa1e` of 2026-11-06 and G0 is open.

This handoff supersedes `2026-12-14-0527-...-a-gateway-rule-stays-in-the-market-it-governs.md` on two points, and that
handoff is left as written: the fourth gate it listed as owed has now been run, and the head it names (`b87077d0`) was
afterwards found red in CI.

## What happened since the last handoff

**CI found one failure, and it was in three jobs at once.** On head `273672fb`:

| job | size | failures |
| --- | --- | --- |
| [Staff scope tests, MySQL 8](https://github.com/fullstackfull/lavkoo/actions/runs/49219743561/job/151418618603) | 866 tests / 21,585 assertions | 1 |
| [Strict-mode staff scope and platform tests, MariaDB 11.4.2](https://github.com/fullstackfull/lavkoo/actions/runs/49219743561/job/151418618017) | 2,121 / 51,022 | 1 |
| [Tests, SQLite (PHP 8.3, the-rest)](https://github.com/fullstackfull/lavkoo/actions/runs/49219743561/job/151418521865) | 15,108 / 970,316 / 447 skipped | 1 |

The same one in all three:
`StaffScopeDocTest::test_the_doc_records_what_slice_5_decided_about_the_routing_rules_and_what_stays_out`. The needle `is a
DESTINATION, not a market` fell across a line wrap in item 19 of `docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md`, so the words
were in the document and the string was not. Fixed in `5145023e`: item 19 rewrapped, nothing it says changed, every line
inside the file's own 140-column habit.

How it got in, because the mechanism matters more than the typo: the needle was reworded off the whole identifier
`address_regions`, which the migration register counts as a test file naming the table, so the needle itself was inflating
a count. The register was regenerated and `tests/Unit/Ci` re-run -- but `tests/Feature/StaffScope`, the suite that reads the
needle, was not. The same commit makes that assertion's message name a line wrap as the likely cause, since this is the
SECOND needle of round 20 to wrap this way.

**Card #282 is closed: the hub guard can see a merge.** `docs/gcc/EXECUTION_STATE.md` now carries one declared line,
``**`main` of record: `47b612a9`**``, under the standing-authority block, and `TheHubAndStatusDescribeTodayTest` reads it.
Three properties, no network and no `git`: the record declares exactly one head and names it elsewhere in its own prose;
`docs/gcc/README.md`'s opening and STATUS.md's "What is true today" both name it; and none of those two plus
`COLLABORATION.md` and `DECISIONS.md` carries a present-tense claim that `main` is a different commit. A dated past-tense
reading is left alone, which is how STATUS.md's history section goes on saying `main` is `c5c04b7b`. `tests-sqlite` checks
out at depth 1, so a `git cat-file` reality check would be green for the wrong reason and was rejected.

## What was run, and what it proved

| Command | Result |
| --- | --- |
| `phpunit tests/Feature/StaffScope/StaffScopeDocTest.php` | 17 tests / 353 assertions, 0 failures |
| `phpunit tests/Feature/StaffScope tests/Feature/PlatformAdmin` (the pair the red job runs) | **2,033 tests / 50,587 assertions / 26 skipped / 0 failures** in 6m 53s |
| `phpunit tests/Unit/Ci` | **423 tests / 77,225 assertions, 0 failures** (was 420 / 77,206) |
| `phpunit tests/Unit/Ci/TheHubAndStatusDescribeTodayTest.php` | 11 tests / 213 assertions (was 8 tests) |
| `php scripts/ci/leak-guard.php --base=origin/main` | EXIT 0 |
| `php scripts/ci/arabic-review-guard.php --base=origin/main` | EXIT 0 |
| `php scripts/ci/documentation-only-change.php --base=origin/main` | prints `false` |
| `php scripts/ci/language-files-unchanged.php` | EXIT 0 -- "the run left resources/lang exactly as it was" |

**All four gates are now run**, which the previous handoff could not say.

Card #282's four teeth, each applied alone, each file restored byte-identical (`md5sum -c` all OK): the declared line moved
back to `93551da3` -> 2 failures; the hub's opening left naming the head before it -> 1; the declared line deleted -> 3;
`COLLABORATION.md` given a sentence naming another commit as `main` -> 1.

**The local 22-directory net was stopped, not waited out, and here is the reason.** The two SQLite shards are complementary
by construction -- one `--filter` of `SHARD_PATTERN`, one `--exclude-filter` of the same -- and
`storefront-security-channels` was green on both PHP versions, so CI had already run the whole SQLite suite on `273672fb`
from a tree that cannot move: a strict superset of the net's 22 directories, on the same head. It was stopped with
`TaskStop`, every `phpunit` process confirmed gone, and the tree checked at 0 porcelain lines -- so the killed run left
`resources/lang` alone and there was nothing to put back. The gate was then run on the quiet tree.

## What is NOT done

- **CI has not judged `6908f1c5`.** The three jobs above are expected to turn on the strength of the 2,033-test local run,
  but expected is not measured. Read them before citing anything.
- **The deployment overlay stays red** on every head (`b87077d0`, `273672fb` and before), at the step "Build the overlay
  from what the server runs to this pull request" -- the known by-design baseline backlog, answered on PR 229 by comment
  7676025028 and not this branch's to fix.
- Nothing network-free checks that the declared head is the true head of `main` on GitHub; what is checked is that the
  documents a session reads cannot disagree about it.
- Round 20 has not merged. The branch is 50 commits ahead of `origin/main`.

## The first executable next step

```bash
cd /home/user/lavkoo && gh api "repos/fullstackfull/lavkoo/commits/$(git rev-parse HEAD)/check-runs?per_page=100" --jq '.check_runs[] | select(.conclusion=="failure") | "\(.id)  \(.name)"'
```

If that prints only `Deployment overlay (artifact, deploys nothing)`, the branch is green on its own terms and the next
work is finding the next card -- CODE FIRST, a defect in the application rather than in a document.
