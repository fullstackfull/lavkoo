# Round 21 handoff — the 2/7 spelling family, a badge a project rule names, and the test that reads a view as text

**Written** 2026-12-15, 03:55 UTC. **Branch** `claude/r21-the-record-names-the-head-it-merged`.
**Draft PR** [230](https://github.com/fullstackfull/lavkoo/pull/230), subscribed, **not merged**.

## The head, and the two commits that are not on it yet

```
$ git rev-parse HEAD
d8d4f787...                       # local

$ gh api "repos/fullstackfull/lavkoo/git/ref/heads/claude/r21-the-record-names-the-head-it-merged" --jq '.object.sha'
f4094a2e6ece37c72f4797b72bd997ec2f97bf72
```

**They are not equal, on purpose.** `f4094a2e` is the last head GitHub has returned, read back at 03:06 UTC after the
tenth pass's handoff went up. `08b54da6` and `d8d4f787` are committed locally and **held**, because pushing cancels the
run in flight and `Checkout, payment and permission tests` had been cancelled by the next push on **all four previous
runs of this round** — which is exactly why the defect in section "What CI found that no local scan had" had never been
seen. The gates are green on `d8d4f787` and the working tree is clean, so the push is one command whenever the run has
read out; the next reader must still read the ref back after it and record no head GitHub has not returned.

`origin/main` is `1a47e320`, where round 20 merged. The branch is **22 commits ahead**, 23 with this file.

## The commits of this pass

| SHA | pushed | what it is |
| --- | --- | --- |
| `08b54da6` | **no** | the 2/7 spelling family corrected, the badge word a project rule names left where it is, and the two tests CI found red |
| `d8d4f787` | **no** | record of the eleventh pass in EXECUTION_STATE and STATUS |

The twenty before them are listed in the tenth handoff,
[`2026-12-15-0300-...`](./2026-12-15-0300-round-21-the-three-sevenths-family-and-a-capital-the-reader-still-had-to-lose.md).

## What this pass did

The family at **own 2/7 → 5/7** was the largest of the 74 keys the 3/7 pass left: measured read-only with the
reflection harness as **21 keys / 43 sites / 33 files**, every one of them gaining `bd`, `in` and `ks`. Twenty were
rewritten over **40 call sites in 30 files**. The census fell:

| | keys | call sites | files |
| --- | --- | --- | --- |
| before this pass | 74 | 149 | 106 |
| after it | **54** | **109** | **83** |

The guard's ceiling `SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE` went **74 → 54** and its floor
`SPELLINGS_THE_CENSUS_MUST_STILL_FIND` **50 → 35**, each with the reason in its own docblock. The guard is
**18 tests / 206 assertions**, and the tooth was proved: reverting one site
(`app/Http/Requests/Admin/OperationalCosts/InvoiceRequest.php` back to `translate('company_name')`) made it name that
file and that key; restoring it brought the assertion count back.

### The one row deliberately left

`LIVE` was **not** moved to `live`. `.claude/rules/status.md` is a project rule that names that badge by its shouted
spelling:

```
LIVE
bg-warning
```

Moving the key would leave the rule naming a word the code no longer asks for. It is now pinned in a constant of its
own, `SPELLINGS_A_PROJECT_RULE_NAMES_BY_THEIR_OWN_SPELLING`, with the only test in the guard that asserts a row is
**still reported** rather than gone, so taking it out has to be a deliberate act with a reason in the commit.

## What CI found that no local scan had

Two tests went red in CI on the previous head, and **both were caused by earlier passes of this same round**, not by
this one. Both are fixed in `08b54da6` and their suites re-run green locally.

1. **`StaffScope\StaffPeopleScreensTest`** (1 failure, in four jobs). The 3/7 pass renamed `total_earning` →
   `total_Earning`. This test asserts the guarded card of `earning.blade.php` by reading the **Blade file as text**
   and matching the key with a regex. `tests/Feature/StaffScope/StaffPeopleScreensTest.php:397` now matches
   `total_Earning`. That file alone: **34 tests / 191 assertions, green**.
2. **`Cart\AQuantityTheCartTakesIsWholeUnitsTest`** (26 failures, on both engines). The **0/7 pass, two passes
   earlier**, moved `Minimum_order_quantity` → `Minimum_Order_Quantity`; four of this test's assertions look for the
   fragment `'Minimum order quantity'` inside the rendered refusal. Fixed at lines 88, 109, 132 and 148.
   `tests/Feature/Cart` now: **69 tests / 249 assertions, green**.

### The lesson, which is about the scan and not about these two tests

The census reads source with the PHP tokeniser, so it sees `translate()` arguments. Three scan shapes were tried
before the rewrite and only the third would have caught both:

- a **key scan over the test tree** drowns: 8,325 hits, because `currency`, `sku`, `app`, `website`, `disabled`,
  `icon`, `loading` and `always` are column names, platform values and ordinary English words;
- a **whole-English-text scan** misses both: one test asserts a **fragment** of a longer sentence, and the other
  reads a Blade file as **text** and asserts the **key**;
- a **substring scan over the measured old English texts**, run across every corrected pair of **all five families at
  once**, finds both: 32 hits, of which 2 were defects and the other 30 were each read and dismissed with a reason.

Whoever takes the next family should run the third shape, over every family corrected so far, before committing.

## Completed, with evidence

- `php -l` clean on all 30 rewritten files (`syntax failures: 0`).
- The rewrite's own accounting: `keys placed: 20 of 20`, `keys with NO site rewritten: []`,
  `per-key count against the census: {}`.
- Census re-measured from the guard's own output after the rewrite: **54 keys / 109 sites / 83 files**; the corrected
  keys are reported as `[]`; the 2/7 family's remainder is `LIVE` alone, at 3 sites.
- Guard **18 tests / 206 assertions**, 0 failures. Tooth proved and restored (`md5sum -c` OK).
- `tests/Unit/OperationalCosts` **229 tests / 833 assertions**, green — the letter-case collision of the cost screens
  did not recur.
- `StorefrontThemeAppCompatibilityTest` **8 tests / 35 assertions**, green (it computes its expectation through
  `translate()` itself, so its two call sites were rewritten with the views').
- `check_citations.php`: **unresolved: 0 of 9263 followed**.
- Four gates green on `d8d4f787`: leak-guard, arabic-review-guard, `language-files-unchanged` ("the run left
  resources/lang exactly as it was"), and documentation-only `false`.
- `resources/lang` shows **0 changed files** after every run of this pass.
- `graphify-out/.graphify_labels.json` holds **3,225** names, unchanged.

## Not verified yet

- **CI run [49452551607](https://github.com/fullstackfull/lavkoo/actions/runs/49452551607) on `f4094a2e` has not
  finished.** At 03:54 UTC: `failure=7 running=15 skipped=2 success=41`. Every one of the seven is accounted for:
  `Deployment overlay (artifact, deploys nothing)`, which fails head-independently and is already explained in a
  comment on PR 230; and six jobs carrying only the two defects above — `Tests, SQLite (PHP 8.3, the-rest)`
  whose own tally is 15,307 tests and **27 failures** (26 Cart + 1 StaffScope); `Checkout, payment and permission
  tests` on MySQL 8 and MariaDB 11.4.2; `Staff scope tests` on both, the MySQL one reading 866 tests and **1
  failure**, that same StaffScope test; and `Strict-mode staff scope and platform tests, MariaDB 11.4.2`, which
  carries it too. **The 15 still running have not been read.**
- When reading those logs, note that `gh api .../actions/jobs/{id}/logs` **returns text spanning more than one job**:
  the SQLite job's response held 474 numbered failure lines against its own tally of 27, and the extra block restarts
  its numbering at `1)`. Trust the job's own `Tests: N, …, Failures: N` line and the single
  `There were N failures:` header above it.
- The local surfaces run over `tests/Unit`, `tests/Feature/Localization`, `tests/Fixtures/LanguageFileGuard`,
  `tests/Feature/{Storefront,Theme,OperationalCosts,Accounting,Fulfillment,Blog,Reports}` and `Modules/TaxModule/tests`
  (**12,349 tests**) was at 67% with **0 numbered failures**; it was started **before** the two test fixes landed, so
  `StaffScope` is not in it.
- Running all of `tests/Feature/StaffScope` in **one process** reports 16 risky-as-failure results in
  `StaffSliceSixScreensTest` ("did not remove its own error handlers"). That file alone is 42 tests / 268 assertions
  green and CI's own job reported only the one real failure, so this is a single-process ordering artifact, recorded
  as pre-existing and **not** attributed to this change.

## Missing work, named exactly

- **The push.** `08b54da6`, `d8d4f787` and this file are not on GitHub.
- **Nine spelling families remain, 54 keys over 109 sites in 83 files.** The largest, and the one to take next:

  | family | keys | sites | files |
  | --- | --- | --- | --- |
  | own 0/7 → 4/7 | **15** | 20 | 13 |
  | own 0/7 → 3/7 | 10 | 20 | 16 |
  | own 1/7 → 5/7 | 7 | 17 | 12 |
  | own 0/7 → 2/7 | 6 | 14 | 13 |
  | own 2/7 → 3/7 | 6 | 11 | 10 |
  | own 0/7 → 1/7 | 4 | 11 | 10 |
  | own 3/7 → 4/7 | 3 | 10 | 8 |
  | own 2/7 → 5/7 | 1 (`LIVE`, held) | 3 | 3 |
  | own 1/7 → 4/7 | 1 | 2 | 2 |
  | own 2/7 → 4/7 | 1 | 1 | 1 |

- **Round 21 is not merged.** `docs/gcc/AUTONOMOUS_DEVELOPMENT_CHARTER.md` line 45 lists "Merge PRs or push code
  directly to `main`" among the forbidden actions, and `docs/gcc/OWNER_DECISION_REGISTER.md` holds no standing
  pre-approval for it, so the merge is the owner's call and stays asked, not taken.

## The first next step, executable as written

```bash
cd /home/user/lavkoo

# 1. the run must have read out before anything is pushed
gh api "repos/fullstackfull/lavkoo/actions/runs/49452551607" --jq '"status=\(.status) conclusion=\(.conclusion)"'
gh api "repos/fullstackfull/lavkoo/actions/runs/49452551607/jobs?per_page=100" \
  --jq '.jobs[] | select(.conclusion != "success" and .conclusion != "skipped") | "\(.id) | \(.conclusion) | \(.name)"'
# anything red beyond the seven named above is a new defect: read the job's own tally, fix it, and do not push first.

# 2. then push all three commits together
git push -u origin claude/r21-the-record-names-the-head-it-merged

# 3. and read the ref back from GitHub, recording nothing it has not returned
git rev-parse HEAD
gh api "repos/fullstackfull/lavkoo/git/ref/heads/claude/r21-the-record-names-the-head-it-merged" --jq '.object.sha'
```
