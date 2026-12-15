# Round 21, eighth pass — the 0/7 spelling family, and a census rule that was not the rule it stated

**Written 2026-12-15 02:00 UTC. Branch `claude/r21-the-record-names-the-head-it-merged`, draft PR 230.**
**Continues `2026-12-15-0100-round-21-the-census-closes-and-four-runs-are-corrected.md`. Supersedes nothing.**

## The head, read back from GitHub

```
$ git rev-parse HEAD
84efd89ba3997d297460a90c511b0c30ac699bbf
$ gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r21-the-record-names-the-head-it-merged --jq .object.sha
84efd89ba3997d297460a90c511b0c30ac699bbf
```

**EQUAL.** Eleven commits ahead of `origin/main` (`1a47e320`). Nothing is stranded: `git status --porcelain` is empty.

| commit | what it is |
| --- | --- |
| `181c77ee` | the 0/7 spelling family corrected, and the census's sibling rule tightened |
| `84efd89b` | EXECUTION_STATE's eighth-pass section and STATUS's round-21 entry |
| `b3283c86` | the json key-order fix and its guard (seventh pass) |
| `3748e532` | the previous handoff |
| `76c471a6` | the boolean family and the SQLite correction (sixth pass) |
| `60a3c2d3` | the census's four width groups (fifth pass) |
| `acc7b520` | the census's largest group, 88 fixture foreign keys (fourth pass) |
| `d5b0b00c` | the handoff before it |
| `16ea0d6a` | the inline census's json group (third pass) |
| `1f800797` | the reader's list after round 20's merge |
| `d05fed6a` | the record of round 20 on `main` as `1a47e320` |

## The seventh pass is PROVED, not believed

Run **[49436490517](https://github.com/fullstackfull/lavkoo/actions/runs/49436490517)** on `b3283c86`, read **job by job**:

| job | conclusion |
| --- | --- |
| `Wallet tests, MySQL 8` — the job that failed on `WithdrawBoundaryCharacterizationTest:317` | **success** |
| `Sales-channel and cost tests, MySQL 8.0 (myfatoorah)` — the second of the three | **success** |
| `Sales-channel and cost tests, MySQL 8.0 (concurrency)` — the third | **success** |
| `Deployment overlay (artifact, deploys nothing)` | failure — OWNER_DECISION_REGISTER section 0 row 12, cannot go green on any PR until a pilot deployment advances `PILOT_BASELINE` |
| the run's 65 jobs in full | **45 success, 2 skipped, 1 failure, 17 cancelled** |

So `assertEquals` with the reason `MySQL keeps the keys of a JSON column in its own order` holds where `assertSame` did
not, on the engine that produced the red. **The 17 cancelled jobs were cancelled by the push of `84efd89b`**, which is
the thing this round twice learned to look for: they were the long SQLite shards and the MariaDB and MySQL 8 jobs that
had not finished at 01:57 UTC, and none of them had reported a failure before the push. Their ground is covered again by
the run on `84efd89b`, on a newer tree, which is the next step below.

## What this pass did, and the finding inside it

**The family.** The spelling census's third clause reports a key the language files DO hold, but not in every locale. Its
sharpest rows are at **own 0/7**: the asked spelling is translated into no locale's own language while a sibling spelling
translators wrote is Arabic, Bengali, Hindi or Urdu for five of the seven, so a reader of `sa`, `ae`, `bd`, `in` or `ks`
is shown the humanised English key `translate()` manufactures. The loose census put that at **79 keys / 138 call sites**,
every one a `translate()` call. They were rewritten.

**Then the rewrite was measured against what an English reader sees — and the clause failed its own standard.** It says a
sibling is reported only when **it costs no reader anything**. What it checked was a comparison that strips every
character that is not a letter or a digit:

| shape | keys | what it costs |
| --- | --- | --- |
| a space at an edge | 16 | `_website` is `' website'`, `Website` is `'Website'`, so `translate('meanwhile_click_here_to_visit_') . $companyName . translate('Website')` reads **"visit AcmeWebsite."**. `Max_` is `'Max '` before a figure |
| the first letter's case | 21 | `'Add Fund'` → `'add Fund'`, `'Store not found'` → `'store not found'`, `'Order Settings'` → `'order settings'` |

**The rule is the fix.** `readsTheSameToAnEnglishReader` compares the sibling's English with the text that reader is
shown TODAY and rejects it unless the two are identical, or both are free of edge whitespace and begin with the same
case. Internal case and a trailing `!` or `.` stay allowed — `access_denied!` to `access_Denied` is this clause's own
precedent. A key with no English text has nothing to lose. **It also picks a better sibling where one exists:**
`Vendor_Registration` now moves to `vendor_registration` (`'Vendor registration'`), not to `vendor_Registration`
(`'vendor Registration'`).

| measurement, in the order taken | keys | call sites | files |
| --- | --- | --- | --- |
| the backlog as the loose rule reported it | 358 | 707 | — |
| after tightening the rule, before a single call moved | **246** | 481 | — |
| the 0/7 → 5/7 family under the tightened rule (was 79 / 138 / 75) | **46** | **73** | **49** |
| the backlog after correcting it | **200** | 408 | 267 |

## Completed, with evidence

| what | evidence |
| --- | --- |
| 46 spellings corrected at 73 `translate()` sites in 49 files | `git show --stat 181c77ee`; every key's site count equals the census's own count for it |
| the census no longer proposes a sibling that costs a space or a capital | `test_a_sibling_that_would_cost_an_english_reader_a_space_or_a_capital_is_left_alone` plants both shapes and asserts neither is reported |
| the ceiling and the floor fell deliberately, with reasons | `SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE` 358 → 200, `SPELLINGS_THE_CENSUS_MUST_STILL_FIND` 300 → 150, now a named constant |
| the 46 are revert-proof | reverting `resources/views/email-templates/vendor-registration.blade.php:19` fails with `'Vendor_Registration' is being asked for again where 'vendor_registration' is the spelling translators wrote for more readers`; restored md5-identical |
| the touched surfaces are green | `tests/Unit tests/Feature/Security tests/Feature/Localization tests/Fixtures/LanguageFileGuard`: **8,703 tests, 854,006 assertions, 0 failures, 168 skipped**, EXIT=0 (SQLite; `phpunit.xml` pins it) |
| `tests/Unit/Localization` alone | **36 tests, 179 assertions, 0 failures** |
| the four gates, on both commits | leak-guard `nothing that looks like a secret or personal data was added`; arabic-review-guard EXIT=0; documentation-only `false`; `language-files-unchanged` `the run left resources/lang exactly as it was` |
| `resources/lang` untouched | the gate above, after the 8,703-test run and again after the commits |

## Missing work, named exactly

1. **The new run on `84efd89b` has not been read.** It is the first run over the 73 rewrites, 36 of them in Blade views
   that feature tests render. Read it job by job, not by its conclusion.
2. **200 keys remain in the spelling backlog**, and the families are now: **62 keys at own 4/7**, **60 at 3/7**, **41 at
   0/7** whose sibling reaches fewer than five locales, **28 at 2/7**, **9 at 1/7**.
3. **33 keys were dropped from the census by the tightening, not corrected.** Their English is a wording question for
   whoever owns it — a lowercase label, or a sentence that should be one key with a placeholder rather than three
   concatenated fragments. A branch may not answer it: see card #181's finding that a key's wording is the reader's.
4. **Round 21 is not merged.** PR 230 is a draft, eleven commits, and merging into `main` is the owner's.

## The first executable next step

```bash
gh api "repos/fullstackfull/lavkoo/actions/runs?per_page=5&branch=claude/r21-the-record-names-the-head-it-merged" \
  --jq '.workflow_runs[] | "\(.id) \(.head_sha[0:8]) \(.status) \(.conclusion // "-")"'
```

Take the id whose head is `84efd89b`, then:

```bash
gh api "repos/fullstackfull/lavkoo/actions/runs/<id>/jobs?per_page=100" \
  --jq '.jobs[] | select(.conclusion != "success" and .conclusion != "skipped" and .conclusion != null) | "\(.conclusion) | \(.name) | \(.id)"'
```

`Deployment overlay (artifact, deploys nothing)` is the expected and only acceptable failure. Anything else is read in
full with `gh api .../actions/jobs/<job id>/logs`.

**After that, the next code card** is the spelling backlog's 4/7 family: 62 keys whose asked spelling gives four locales
their own language where a sibling gives five, measured by the same census with the ceiling temporarily set to 0 and
`array_slice($costly, 0, 12, preserve_keys: true)` widened — restore both, and `md5sum -c` the guard before running
anything else.
