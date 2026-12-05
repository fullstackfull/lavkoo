# Merging `gcc/r14-integration` into `main` — the owner's nine steps, and what each one reads

**Status: steps 1 to 6 are done and recorded below. Step 7 (the full test set on the fixed SHA) is running; steps 8 and 9 follow it.**
Nothing here deploys. `main` is not a server: a merge into it is a merge, and the release conditions stay in
`docs/gcc/LAUNCH-CLOSURE.md` and in G0.

The owner's authorization sets out the order: read every open pull request, derive the dependency order, do not merge a stacked
branch twice, combine in integration branches, verify conflict-free, run the minimum build / security / money checks, run the full
final test set **on a fixed SHA**, merge, verify `main`.

## 1 and 2. Every open pull request, and the order they depend on each other in

| repository | open PRs | all heads are ancestors of `gcc/r14-integration` |
|---|---|---|
| `fullstackfull/lavkoo` | 46 | yes |
| `fullstackfull/lavkooapp` | 7 | yes |
| `fullstackfull/lavkooappseller` | 3 | yes |

Read on 2026-12-05 from `gh api .../pulls?state=open` and checked one head at a time with
`git merge-base --is-ancestor <head> gcc/r14-integration`, not from memory. Because every head is already an ANCESTOR of the
integration branch, the dependency order is the order they were merged in and is recorded in the branch's own history
(`git log --merges`); there is nothing left to order.

## 3. No stacked branch merged twice

A head that is an ancestor cannot be merged again: `git merge` on it is a no-op. The integration branch holds one merge commit per
head, and the branches that were stacked on each other (the r13 series) contributed their own commits once, through the merge of
the branch that carried them.

## 4 and 5. Combined, and conflict-free

The combining was done on `gcc/r14-integration` in each repository; conflicts were resolved when each head was merged and the
repairs are their own commits (`c7eef0cf` -- "Repair what the branches meeting broke: a duplicate column and five fixture types"
-- is the clearest of them). The branch is **1163 commits ahead of `main` and 0 behind it**, so the merge into `main` is a
fast-forward and cannot conflict.

| repository | integration head | behind `main` |
|---|---|---|
| `fullstackfull/lavkoo` | see "the fixed SHA" below | 0 |
| `fullstackfull/lavkooapp` | `d04e67c` | 0 |
| `fullstackfull/lavkooappseller` | `694e74a` | 0 |

## 6. The minimum build, security and money checks

The three non-test gates of `.github/workflows/ci.yml`, run locally over the whole `main`..integration diff:

| check | command | result |
|---|---|---|
| every PHP file we own parses | `find app routes config database tests bootstrap Modules scripts -name '*.php' ... php -l` | **5316 files, no syntax errors** |
| no secret or personal data added | `php scripts/ci/leak-guard.php --base=origin/main` | **nothing that looks like a secret or personal data was added** |
| Saudi baseline expectations unchanged | `bash .github/scripts/saudi-baseline-guard.sh` | **no existing golden answer is modified or deleted** |

The fourth gate, `Deployment overlay (artifact, deploys nothing)`, is red on nearly every head and is **working as designed**: it
measures the release against the commit the pilot server runs (`698aa1e`, 2026-11-06) and reports the whole accumulated backlog,
identically for every pull request. `overlay-signal` ("What this change asks of a deployment") is the job that answers the
per-change question. See `docs/gcc/OWNER_DECISION_REGISTER.md`, section 0, row 12.

### A correction to this file's own earlier reading of CI — 2026-12-05 13:30 UTC

An earlier version of this section said no head can get a verdict from GitHub Actions, on 16 runs queued with 0 in progress. **That
reading was wrong, and it was wrong in the direction that lets unverified code through.** Reading the completed runs rather than the
queue shows that runs DO execute: run `47466177886` (branch `gcc/r13-the-config-answer-carries-the-market`) was created at
2026-12-05 02:13 UTC, its first job started at 04:07 and its last finished at 11:23, and **56 of its 58 jobs succeeded** -- including
`Strict-mode tests, MariaDB 11.4.2` (7,279 tests / 30,923 assertions), `Strict-mode migration apply and rollback, MySQL 8`, and
every sales-channel and cost group on both engines. Its two reds are the Deployment overlay, which is red by design, and one
branch-specific shape failure on that r13 head (`SellerV3\AnswerShapesTest`, the order-breakdown data set) which later work closed.

What is true is that the queue is **hours deep and effectively serial**: jobs wait 2 to 9 hours for a runner, and a push cancels the
earlier run in its concurrency group, which is what made the queue look permanently stuck. So CI is slow, not silent, and **real
MySQL 8 and MariaDB 11.4.2 evidence on the final SHA is obtainable there and must be read before the merge** (the owner's point 5).
The local runs stay as corroboration and do not replace it.

## 7. The full test set on a fixed SHA

### The reconnaissance pass, and why the fixed SHA moved — 2026-12-05 15:20 UTC

The first pair of runs on `e30db846` was stopped once it had named its failures, and the failures are why that SHA is not the
one. **Eight on SQLite and eight on MariaDB, and not one of them is a product defect:**

| what | where | what it was | closed by |
|---|---|---|---|
| 5, both engines | `tests/Unit/Ci` | two GENERATED documents the branch merge left stale: `EXECUTIVE_ASSESSMENT.md` still read 124 CODED / 95 MISSING where the counter prints 130 / 89, and `MIGRATION_REGISTER.md` was missing `2027_02_09_100000_add_storefront_country_to_robots_meta_contents_table` | their own tools; `tests/Unit/Ci` is 236 tests / 2,822 assertions green |
| 3 on SQLite | `Address\SaudiGoldenResponsesTest` | a golden file recording a FIXTURE's lie: `is_pause` as the number 0 where production declares the column `string('is_pause', 20)`. The key is only at `/rows/orders[0]`, never in `body`, so no Saudi answer moved -- `order_list.json`, where it IS in the body, reads `false` through the model's boolean cast and did not move a byte | three single values, by hand, one per file |
| 6 more on SQLite | `Address\StorefrontAccountAddressTest`, `Address\StorefrontCheckoutTest` | **nothing of their own.** They pass in isolation and failed only after the golden test failed ahead of them in the same process and left the world dirty. The whole `tests/Feature/Address` directory is **1,285 tests / 5,875 assertions green** with the golden corrected | the golden fix |
| 3 on MariaDB | `Accounting\OdooClientTest`, `Accounting\OdooDraftBuilderTest` | **not reproducible alone.** `tests/Feature/Accounting` on MariaDB 10.11.14 under `DB_STRICT_TESTS=1` is **233 tests / 1,237 assertions green**. Order-dependent, and the final run is what says whether they survive the fixes above | open; watched in the run below |

**The lesson, written down because it nearly cost the merge its evidence:** `fc06fedb` made seven shared fixtures faithful to
production and measured 102 files on MariaDB to prove it -- and `SaudiGoldenResponsesTest`, which captures a row of one of those
very tables, was not among the 102. A fixture-fidelity change has to be measured against everything that CAPTURES a row, not
only everything that writes one.

**`.github/scripts/saudi-baseline-guard.sh` goes RED on the golden correction, by design.** Its marker `[saudi-baseline-change]`
says in the script's own words that a person decides a baseline change, so it is not for a session to add. The evidence in the
table above is what that decision needs; nothing else in the pack is touched.

**The fixed SHA is `39cd4b4a`** (`gcc/r14-integration`; `9bc2bebb` on `gcc/r14-a-top-up-credits-what-was-paid` carries the same
code, the two differing only in this file). The superseded reading follows, kept because it is how the SHA was frozen the first
time:

**The fixed SHA was `e30db846`** (`gcc/r14-integration`, and the same tree on `gcc/r14-a-top-up-credits-what-was-paid`). It is the
first SHA that carries the guard of the owner's point 4, so results taken on `0f137e04` or earlier do not stand: a code change
retires the test run before it. The two runs on it were started at 2026-12-05 13:45 UTC from `/home/user/wt/r215` and stopped at 15:20 once they had named
their failures; the runs that count were started on `39cd4b4a` at 15:25 with the same two commands:

| gate | command | state |
|---|---|---|
| SQLite, 25,233 tests | `GCC_TEST_LANGUAGE_FILE_WRITES_ARE_FAILURES=1 php vendor/bin/phpunit --display-skipped` | running |
| MariaDB 10.11.14, strict | `DB_STRICT_TESTS=1 EXPECT_DB_DRIVER=mysql ... php vendor/bin/phpunit -c phpunit.mysql.xml --display-skipped` | running |

`--display-skipped` is passed on both because the owner's point 1 asks for the skipped tests as well as the failures. **No code
may change until both end**; documentation may.

The engines these two prove are SQLite and MariaDB **10.11.14**. They do not prove MariaDB 11.4.2 or MySQL 8 — the owner's point 5
— and that evidence comes from CI on this same SHA, read job by job, per the correction above.

## 8 and 9. The merge, and reading `main` back

To follow step 7. `main` is unprotected (recorded as DR-4), so the merge is a push; it is still made as a merge of the integration
branch and not as a force-push or a history rewrite, both of which stay forbidden.
