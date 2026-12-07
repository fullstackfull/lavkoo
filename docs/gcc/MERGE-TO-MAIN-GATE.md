# Merging `gcc/r14-integration` into `main` — the owner's nine steps, and what each one reads

**Status: steps 1 to 6 are done and recorded below, with one correction — the Saudi baseline guard is RED on the candidate and
only the owner can clear it (step 6). Step 7 (the full test set on the fixed SHA, `f5373689`) is running; steps 8 and 9 follow it.**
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
| `fullstackfull/lavkoo` | `f5373689` (see "the fixed SHA" below) | 0 |
| `fullstackfull/lavkooapp` | `d04e67c` | 0 |
| `fullstackfull/lavkooappseller` | `694e74a` | 0 |

## 6. The minimum build, security and money checks

The three non-test gates of `.github/workflows/ci.yml`, run locally over the whole `main`..integration diff:

| check | command | result |
|---|---|---|
| every PHP file we own parses | `find app routes config database tests bootstrap Modules scripts -name '*.php' ... php -l` | **5316 files, no syntax errors** |
| no secret or personal data added | `php scripts/ci/leak-guard.php --base=origin/main` | **nothing that looks like a secret or personal data was added** |
| Saudi baseline expectations unchanged | `bash .github/scripts/saudi-baseline-guard.sh` | **RED on the candidate — three golden files modified, and only the owner can clear it. See below.** |

### The Saudi baseline guard is red on the candidate, and this file said otherwise until now — 2026-12-05 16:00 UTC

The row above read "no existing golden answer is modified or deleted" from the moment this file was written. **That was true then
and is false now**, and a stale green row in the merge gate is the exact failure this gate exists to prevent, so it is corrected
here rather than left to be discovered after a merge. Measured, not recalled:

```
BASE_SHA=origin/main HEAD_SHA=f5373689 bash .github/scripts/saudi-baseline-guard.sh   →  exit 1
M  tests/Fixtures/SaudiGolden/cash_on_delivery.json
M  tests/Fixtures/SaudiGolden/offline_payment.json
M  tests/Fixtures/SaudiGolden/wallet.json
```

**The whole of the change is three identical edits**, one per file, made by `1e3b7afb` ("Correct one captured column type and two
generated documents the merge left stale"):

```diff
-                "is_pause": 0,
+                "is_pause": "0",
```

The golden files capture the order row as the database returns it. Production declares the column
`string('is_pause', 20)->default(0)` (`database/migrations/2022_10_29_182930_add_is_pause_cause_to_orders_table.php:17`), so what
it returns is the TEXT `"0"`; the goldens held the integer `0` only because the test fixtures had declared the column integer,
which round 8 corrected across 35 declarations in 29 fixtures. The value means the same thing before and after -- the order is not
paused -- and `App\Models\Order` casts the column to boolean for every reader. **No Saudi behaviour changes in this diff.**

It is still a change to an existing Saudi golden answer, and the guard's own text says a person decides one:
"If the owner approved this change, put `[saudi-baseline-change]` in the title of the pull request." A session must not write that
marker, so **this is the one merge-gate condition that cannot be closed from here.** The owner's choices are:

1. put `[saudi-baseline-change]` in the title of the merge pull request, which is what the guard asks for and what this diff
   warrants; or
2. ask instead that the golden comparison read a flag column's `"0"` and `0` as one value, which would keep the three files
   untouched -- but that weakens the pack's byte-for-byte property for every future flag, and is a larger decision than the one
   above.

Until one of those happens the merge stays blocked on this row, whatever the test gates say.

**And the merge has to be a pull request, not a push.** The guard's job carries `if: github.event_name == 'pull_request'`
(`.github/workflows/ci.yml:388`), and it reads its three inputs from `github.event.pull_request`. A merge commit pushed straight
to `main` therefore never runs it: `main` is unprotected (DR-4), so such a push would succeed and the guard would simply never
have an opinion. That is bypassing it, which the owner's direction forbids in as many words. So the merge goes in as a pull
request from `gcc/r14-integration` into `main`, with the marker in its title, and the guard is read green on that pull request
before anything is merged.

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

### The fixed SHA is `f5373689`, and the two readings before it were retired by my own harness — 2026-12-05 16:20 UTC

Every time quoted below is read from the commits and from the log files themselves, not recalled. The clock values in the
older subsections of this step are estimates and are wrong by hours; these are not.

| attempt | SHA | started | ended | why it does not stand |
|---|---|---|---|---|
| 1 | `39cd4b4a` | 12:47:09 | 13:09:51, killed | **21 failures, every one of them mine.** Both engine gates were run in ONE worktree, so the language-file guard reported each run's writes against the other run's tests. Proven from the messages, not assumed: the same 3,771-test set re-run in two worktrees went from 14 and 17 failures to 2 and 3, and every Address, Odoo, MyFatoorah, Blog and Wallet failure vanished. Fixed at source in `ab363dfc` |
| 2 | `d9b41f90` | 13:43:36 | SQLite **OOM-killed** 15:27:24 at 95% | `oom-kill ... task=php, pid=32234`, 9.2 GB anon RSS, cgroup `claude-code-bash`. Two runs of 25,249 tests do not fit in this container together. The MariaDB half of this pair was left to finish as a reconnaissance read |
| 3 | `f5373689` | — | — | **retired before it started.** The MariaDB reconnaissance pass on `d9b41f90` named two more causes, both fixed; see the subsection below |
| 4 | `64365257` | — | — | **retired by its own regression read.** Widening the shared `coupons` fixture collided with two tests that declared eight of those columns themselves: `duplicate column name: discount_type`, three errors, mine. Fixed in `0192d664` |
| 5 | `0192d664` | 18:22:50 | SQLite ended 20:11:53 | **retired by its own full gate.** 25,256 tests, 175 errors, 3 failures. The errors are the attempt-4 collision found at full scope -- ten coupon classes whose base case builds `coupons` and whose traits then widened it; the failures are three stale CI registers. All six causes fixed in `2c1b8d68`; see the subsection below |
| 6 | `2c1b8d68` | — | — | the runs that count; one engine at a time |

**The two failures attempt 2 did print before it died were a real defect, and are fixed.** The dead log stopped before PHPUnit's
message section, so the order was rebuilt with `--list-tests` (25,249 entries, exactly the gate's count) and positions 19120-19121
used only as a LEAD; the names came from running the class, which failed 2 of 3 alone and deterministically:
`Storefront\AdminStorefrontRoleFormTest` let `translate()` write `staff_permission_transactions_every_country` into
`en/new-messages.php`, because `StaffPermissionService` declared that label key and no language file held a text for it.
`translate()` reads only the active locale's two files and has no fallback (`app/Utils/language.php:24-57`), so the role form
rewrote `resources/lang` on every render and an operator granting the permission read a humanised key. `f5373689` gives it a text
in the three files the other permission labels use, and adds `tests/Unit/Localization/EveryPermissionLabelHasATextTest.php`, which
covers all six services that declare such labels, fails on the code before the commit and passes after.

**The arrangement for attempt 3, and why it is slower:** the gates run **sequentially**, SQLite then MariaDB 10.11.14 strict, each
alone in the container. Running them at once is what attempt 2 died of. Two worktrees are still required for any two concurrent
runs, and `tests/TestCase.php` now REFUSES a second unrelated run in one tree rather than blaming an innocent test for its writes.

### What the MariaDB reconnaissance pass found, and the engine fault SQLite cannot report — 2026-12-05 17:40 UTC

The MariaDB half of attempt 2 was left to run to the end after its SQLite twin was OOM-killed, because the delta from
`d9b41f90` to the candidate is three language lines, one unit test and documentation -- nothing engine-dependent -- so a
MariaDB-only failure in its remaining 47% was worth having BEFORE the long final gates rather than after them. It ended
**25,249 tests, 921,732 assertions, 7 failures, 174 skipped**, and every message was read before any of it was judged.

| failures | what the message said | cause, proven | closed by |
|---|---|---|---|
| 2 | `translate()` wrote `staff_permission_transactions_every_country` into `en/new-messages.php` | the label key had no text in any language file; same defect the SQLite pass found | `f5373689`, already in the candidate |
| 1 | `CompatibilityCommandTest`: `'orders.is_pause is varchar(20) (string), expected integer'` does not contain `'... is varchar (string) ...'` | **my own assertion, engine-shaped.** SQLite reports `varchar`, MariaDB `varchar(20)`, for the column production declares `string('is_pause', 20)`. The length is the engine's way of reporting the type, not the mismatch | a regex that still asserts the name, the string-ness and the integer the spec wants |
| 3 | `OrderCurrencyOnEverySurfaceTest`: HTTP 500, `SQLSTATE[42S22] ... Unknown column 'customer_id' in 'WHERE'`, from `app/Traits/OrderEditManager.php:474` | **a fixture narrower than production.** `tests/Support/BuildsApiAddressSchema.php` declared `coupons` with 8 columns; production's table carries `customer_id` and `seller_id` (`2022_12_17_035723_few_field_add_to_coupons_table`), and `generateEditOrderSummary()` reads both on every panel and vendor order-details page | the fixture widened to production's shape, in the types `BuildsStorefrontCouponWorld` already uses |
| 1 | the same test class: `Failed asserting that an array contains '30.000KD'` | the same 500, one step further on: a page that did not render prints no money | the same fix |

**Measured, not inferred: the two engines build the SAME table.** A probe extending the failing class printed the column
listing on each, and both read
`id,code,coupon_type,status,start_date,expire_date,created_at,updated_at` -- so this was never an engine difference in the
schema. The difference is what each engine DOES with a name that is not a column:

```
sqlite> select "customer_id" as c from "coupons";     ->  c = 'customer_id'   (the string; no error)
mariadb> select ... where `customer_id` in (?, ?)      ->  ERROR 1054 Unknown column 'customer_id'
```

SQLite reads a double-quoted identifier that resolves to nothing as a STRING LITERAL (proven directly against SQLite 3.45.1,
not recalled), so `"customer_id" in (?, ?)` is merely false, the coupon is silently never found, and the page renders 200.
MySQL and MariaDB refuse the statement and the page is a 500.

**The consequence for this gate, stated plainly: a fixture missing a column the code reads is invisible to the SQLite suite by
construction.** There is no switch to turn it off from PHP -- `SQLITE_DBCONFIG_DQS_DML` is reachable only from SQLite's C API --
so no amount of SQLite testing can close this class, and the real-engine gate is not a duplicate of the SQLite one. It is the
only thing that can see this, and it is what saw it. The same reasoning says the owner's point 5 (MySQL 8, MariaDB 11.4.2 in CI)
is not redundant either.

Two other fixtures declare a thin `coupons` -- `BuildsOrderPipelineSchema` and `BuildsAdvancedSearchSchema`. Their suites,
`StaffSearchRoleAndCountryTest` among them, DO drive the order-details route and DO pass on MariaDB today, so nothing was
changed there on a hunch; it is recorded as a named follow-up instead.

### The code is frozen at `0192d664`, and both engines agree on the fixture change — 2026-12-05 18:40 UTC

Widening a shared fixture is the change that has to be measured against everything that touches the table, and the first
attempt at it was not. `64365257` was pushed on the SQLite reading's strength before that reading existed, and the reading
came back with three errors of its own making: `tests/Feature/Address/ApiOrderPlacementTest` and
`tests/Feature/Payments/SettlementsInOneProcessTest` were already adding eight of those columns by hand, so the second
declaration was `duplicate column name: discount_type`. `0192d664` deletes the two local blocks rather than making them
conditional -- both tests insert their coupon with every value set, so no default of theirs was load-bearing, and both
declared the money columns `decimal(16, 2)` where production's are wide, so the deletion closes a fidelity divergence too.

The evidence that stands, both engines, over every consumer of the fixture and the four harness fidelity guards:

| engine | set | result |
|---|---|---|
| SQLite, `DB_STRICT_TESTS=1`, language writes fatal | the two classes, all of `tests/Feature/Address`, all of `tests/Feature/Payments`, `SellerApiOrderEditProductsTest`, the four `Harness*`/`InlineTables*` guards | **1,947 tests, 9,321 assertions, 0 failures, 0 errors**, 4 documented engine skips |
| MariaDB 10.11.14, `DB_STRICT_TESTS=1`, strict | the same, less the SQLite-only guards | **1,915 tests, 9,134 assertions, 0 failures, 0 errors** |

The four skips are the three `CompatibilityCommandTest` cases that need a real server and the row-lock case SQLite cannot
hold. **Code was frozen here, and the freeze did not hold**: the full SQLite gate on this SHA found 175 errors of this very
change plus 3 stale CI registers, so the freeze moved to `2c1b8d68` (see the subsection dated 20:30 UTC). Documentation may
still change, as this file has said since attempt 3; nothing under `app/`, `tests/` or `database/` may until both full gates
end.

### What the full SQLite gate on `0192d664` said, and why the consumer set I measured was the wrong set — 2026-12-05 20:30 UTC

The whole suite on the frozen code: **25,256 tests, 918,159 assertions, 175 errors, 3 failures, 439 skipped**, 1h49m,
SQLite, `DB_STRICT_TESTS=1`, language writes fatal, alone in the container. Every message was read. None of the 175 is a
defect of the platform; **all 175 are mine**, and they are the same mistake as attempt 4, found at the only scope that
could find it.

**The errors.** `duplicate column name: added_by`, from `tests/Support/BuildsCouponCheckoutWorld.php:55` and
`tests/Support/BuildsStorefrontCouponWorld.php:99`, in all ten classes that build a coupon checkout:

| class | errors |
|---|---|
| `Storefront\StorefrontCouponRedemptionTest` | 42 |
| `Storefront\CouponBehaviourPinsTest` | 25 |
| `Storefront\CouponCurrencyRoundTripTest` | 24 |
| `Storefront\CouponPercentageOfTheEligibleTotalTest` | 23 |
| `Storefront\StorefrontCouponCustomerViewTest` | 16 |
| `Coupon\ACouponDiscountsOnlyTheItemsItNamesTest` | 15 |
| `Storefront\CouponCapAndBudgetTest` | 13 |
| `Storefront\CouponGrantIsAtomicTest` | 11 |
| `Storefront\CouponRefusalNamesItsOwnRuleTest` | 6 |
| `Concurrency\CouponGrantConcurrencyTest` | 0 on SQLite: its four cases need a real engine and skip |

**Why the 1,947-test consumer set above missed it, which is the part worth keeping.** I chose that set by asking which
test files NAME the `coupons` table, and deleted the two local blocks it found. The files that broke name the table
nowhere: they get it from `ApiAddressTestCase`, which is the base class, and then widen it through a trait. The set that
has to be measured when a shared fixture changes is **the classes whose base case builds the table**, not the classes
whose text mentions it -- 10 classes and 175 cases of difference between the two readings. A narrower gate would have
reported this change as proven twice over.

**The fix is the same shape as the defect it came from: one table, one declaration.** `BuildsApiAddressSchema` declares
`coupons` with production's shape because the order pages read `customer_id` and `seller_id` from it; the two traits that
added those same columns on top no longer do, and `BuildsCouponCheckoutWorld` now calls the single remaining helper. The
alternative -- making each `Schema::table()` skip columns that already exist -- would have left three declarations of one
table in place, which is the condition that produced the MariaDB 1054 in the first place. Column for column the types were
identical, so no case loses an assertion.

**The 3 failures were real, each named its own remedy, and none was a platform defect:**

| failure | what it said | what it took |
|---|---|---|
| `Ci\CiEveryTestDirectoryRunsOnARealEngineTest` | `tests/Unit/Localization` runs on no real engine | the directory added to the notification/localization group |
| `Ci\CiStrictModeCoverageIsDeclaredTest` | the same directory is in no strict-mode job | added to the strict list, NOT declared exempt: **measured** on MariaDB 10.11.14 with `DB_STRICT_TESTS=1`, 7 tests, 26 assertions, green, 0.78s |
| `Ci\MigrationRegisterIsCompleteTest` | `docs/gcc/MIGRATION_REGISTER.md` is not what its generator produces | regenerated with `docs/gcc/tools/build_migration_register.php` |

Both registers offered an exemption entry as the cheaper answer. An exemption would have had to state something about
that directory I had not measured, so it was measured and the directory joined the jobs instead. `tests/Unit/Ci` is
**236 tests / 2,822 assertions green** with the three repairs in.

**The repair's own evidence, each run alone in the container:**

| engine | set | result |
|---|---|---|
| SQLite, strict, language writes fatal | the ten coupon classes | **179 tests, 1,875 assertions, 0 failures, 0 errors**, 4 engine skips |
| MariaDB 10.11.14, strict | the same ten | **179 tests, 1,948 assertions, 0 failures, 0 errors**, no skips |

**A correction, and the harness caught it, not me.** The first MariaDB read of those ten classes was red with 109 errors.
Two of my own runs were live in one worktree against one database, and each `Schema::dropAllTables()` took the other's
tables away -- `Base table or view not found: 1146 Table 'pharmacy_testing_r215b.coupons' doesn't exist`. The
language-file guard named the contention in its first error, which is exactly what `ab363dfc` added it for. The 179/1,948
row above is the single-process re-read; the red one is not evidence of anything but my own process management.

**Code is now frozen at `2c1b8d68`.** The 439 skips were read: 3 of them are `StrictModeTest` and the installation-dump
scan, which say in their own text why SQLite cannot run them.

### The full SQLite gate on the frozen `2c1b8d68` is green, and what its 439 skips are — 2026-12-05 22:10 UTC

The one comprehensive run the owner's point 7 asks for, on the frozen code, alone in the container, 20:24:51 to 22:09:39:

```
Tests: 25256, Assertions: 920034, PHPUnit Deprecations: 9, Skipped: 439.
```

**Zero errors, zero failures.** The 175 errors and 3 failures the `0192d664` gate reported are all gone, and the
assertion count went UP, from 918,159 to 920,034: the 1,875 assertions the ten coupon classes could not reach while
their fixture threw are now being made. That is the number to look at. A repair that silenced a failing test would have
moved the assertion count the other way.

Every skip was read, and none of them is a test being hidden. Grouped by the reason each one gives in its own text
(439 of 439 accounted for, counted by script, not by eye):

| skips | why this run cannot answer it |
|---:|---|
| 154 | SQLite in memory is private to one process, and has no row locks: concurrency and `lockForUpdate` need a real server |
| 140 | engine semantics SQLite has not got -- declared types and lengths, collation, `YEAR()`/`MONTH()`/`IF()`, `information_schema`, `ALGORITHM`/`LOCK`, executable comments, query plans, strict mode |
| 116 | the migration changed nothing on a database built from the migrations alone, so applying it twice, or rolling it back, proves nothing |
| 24 | a table the SQLite fixture world has not got, named in the skip message |
| 5 | this checkout or this container, not the engine: `installation/backup/database.sql` is not in the repository, `lavkooapp` is not checked out beside it, and the file-permission case cannot fail as root |

The first four groups, 434 of the 439, are the cases the MariaDB and MySQL runs exist to carry. Which means the SQLite
gate alone proves nothing about them, and the only reading that does is the one on a real engine -- next in this file.
A skip that is skipped on BOTH engines is a coverage gap wearing a pass, so the two skip lists get compared, not just
counted.

### The MariaDB gate does not fit in one run, and the one failure it named was my own gate script — 2026-12-06 00:30 UTC

The comprehensive MariaDB run on the frozen code was **killed at 49%** -- 12,390 of 25,256 tests in two hours, which is
the hard ceiling on a background command here. At that rate the whole set needs about four. So it does not fit, and
saying "the gate ran" after a run that was stopped would be the plainest kind of false evidence.

It did name one thing before it died: a single `F` in the progress stream, at 21%, and 158 skips. The progress stream
gives no name, and a name read off a log line number is a guess, so the ordinal was used only to pick which test to RUN
AGAIN, and the name below comes from that run's own message, not from arithmetic:

```
1) Tests\Feature\CiDatabaseTest::test_the_suite_runs_on_the_database_the_ci_job_declares
Failed asserting that '10.11.14-MariaDB-0ubuntu0.24.04.1' matches PCRE pattern "/^8\./".
```

**The test is right and my script was wrong.** `CiDatabaseTest` exists so that a job cannot claim an engine it is not
running on; when `EXPECT_DB_DRIVER=mysql` it reads `EXPECT_DB_VERSION` for the version pattern and falls back to MySQL
8. `scratchpad/gate_mysql.sh` never set `EXPECT_DB_VERSION`, so the test was told to expect MySQL 8, found MariaDB
10.11.14, and refused -- exactly its job. Nothing in the frozen code is implicated, and the code stays frozen at
`2c1b8d68`: the fix is `EXPECT_DB_VERSION='^10\.11\.'` in my own runner, declaring the engine this container actually
has.

**How the gate runs instead.** `phpunit.mysql.xml` split into five chunks by top-level test path, each under 5,900
tests and so under an hour, run one at a time, alone in the container:

| chunk | tests | the largest paths in it |
|---:|---:|---|
| 1 | 5,900 | `Feature/Storefront` |
| 2 | 5,898 | `Feature/Security`, `Unit/Storefront`, `Feature/Catalog` |
| 3 | 5,895 | `Feature/SalesChannels`, `Feature/Fulfillment`, `Feature/Address` |
| 4 | 5,894 | `Feature/PlatformAdmin`, `Feature/StaffScope`, `Feature/Wallet`, `Feature/Payments`, `Feature/OperationalCosts` |
| 5 | 1,669 | the remaining 37 paths |

The partition is generated, not written by hand, and checked: every test in the configuration lands in exactly one
chunk, and the five counts sum to 25,256. A chunked gate is weaker than one process in one way that has to be said
plainly -- it cannot catch a leak between two tests that land in different chunks -- and stronger in none. It is what
this container can actually finish. The one-process reading of the whole set on a real engine is the CI strict-mode
job's, on MariaDB 11.4.2, and that is still owed.

### The MariaDB gate on `2c1b8d68`, the two skip lists compared, and the one failure is a product defect — 2026-12-06 03:40 UTC

The five chunks, run one at a time on MariaDB 10.11.14 with `DB_STRICT_TESTS=1`, totalled by script:

| chunk | tests | assertions | failures | errors | skipped | time |
|---|---:|---:|---:|---:|---:|---|
| 1 `Feature/Storefront` + 4 | 5,900 | 32,754 | 0 | 0 | 16 | 35m40 |
| 2 `Feature/Security`, `Unit/Storefront`, `Feature/Catalog` + 1 | 5,898 | 48,144 | 0 | 0 | 3 | 26m35 |
| 3 `SalesChannels`, `Fulfillment`, `Address` + 2 | 5,895 | 40,758 | 0 | 0 | 2 | 1h16m |
| 4 `PlatformAdmin`, `StaffScope`, `Wallet`, `Payments`, `OperationalCosts` + 13 | 5,894 | 790,184 | 0 | 0 | 149 | 33m51 |
| 5 the remaining 37 paths | 1,669 | 9,912 | **1** | 0 | 4 | 22m41 |
| **total** | **25,256** | **921,752** | **1** | **0** | **174** | ~3h15 |

The test count is the whole configuration, so the partition held. **One failure, and it is not a test problem.**

#### The two skip lists, compared and not counted

| | count |
|---|---:|
| skipped on SQLite | 439 |
| skipped on MariaDB | 174 |
| SQLite skips that MariaDB RAN | 292 |
| MariaDB skips that SQLite ran | 27 |
| **skipped on BOTH** | **147** |

147 cases run on neither engine here, which counting skips could never have shown. Every one was read:

| cases | what carries it, or does not |
|---:|---|
| 140 | `MigrationsRunTwiceTest`: 116 say the migration changed nothing on a database built from the migrations alone, so `down()` has nothing to put back; 24 name a table the from-migrations database has not got -- 16 of those are `products`, `orders` and `coupons`, which come from `installation/backup/database.sql` and not from any migration, so a migration that ALTERS a core table cannot be exercised this way at all. The remaining 8 are this programme's own `platform_admin_*` and `customer_market_wallet_accounts`, and one skip names the prerequisite by file: ordering inside the test, not a defect in the migration. **A real, pre-existing coverage gap, and it belongs on the after-the-merge list, not in a gate that pretends it is covered.** |
| 2 | `AGuestIdThatIsNotANumberTest`: SQLite will not coerce and a strict server refuses the write (1366). Its text says "that is the case below", and that claim was CHECKED rather than taken: `test_a_strict_server_refuses_the_write_rather_than_coercing_it` is absent from the MariaDB skip list, so it ran. The behaviour is covered. |
| 2 | need `installation/backup/database.sql`, which is not in the repository (one of them Laravel's stock `ExampleTest`) |
| 1 | `OverviewOnASaudiSizeDatasetTest`: a quarter of a million rows, asked for with `PLATFORM_ADMIN_PERF=1`. **Runs in no job today**: a performance budget nothing measures. |
| 1 | needs `lavkooapp` checked out beside this repository |
| 1 | cannot fail as root |

#### The failure: `DirtyPools::mark()` has no retry, and two production call sites do not give it one

```
Tests\Feature\Concurrency\CountryPoolPublishTest::test_four_processes_buying_and_dividing_in_two_markets_never_show_a_market_more_than_it_holds
worker 0 failed: SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock
  (SQL: insert into `inventory_pools` (`created_at`, `dirty_at`, `location_id`, `product_id`, `storefront_country`, `updated_at`, `variant_key`) ...)
```

Reproduced alone, **1 run in 5**, so it is a race and not an artefact of the chunking or of test order.

The `dirty_at` column in that INSERT is what names the writer: `PoolAllocationService::ensureRow()` never sets it, so this is
`DirtyPools::mark()`, whose `upsert` takes the same unique-index gap lock on `inventory_pools` that `ensureRow()`'s
`insertOrIgnore` does. `ensureRow()` carries `attempts: 5` and a comment measuring this exact deadlock on MySQL 8 in CI;
`PoolSettings::save()` carries the same guard on its own insert. `DirtyPools::mark()` carries none.

What that means for production, call site by call site -- read, not assumed:

| call site | protection | what a deadlock does |
|---|---|---|
| `ChannelOrderReservations::sync()` | `DB::transaction(..., attempts: 3)` around the holds and the mark | retried; this is the pattern |
| `StockEventDrain` | `try/catch` that puts the batch back with `retryLater` | handled |
| `PoolSettings::save()` | inside a transaction with **no** `attempts` | the admin's pool-settings save fails, rolled back |
| `ChannelProductController` (listing settings) | **none**: marked outside any transaction | the admin's listing-settings save fails, rolled back |

So the direction is safe -- nothing is half written, no figure comes out wrong, and no money is miscounted -- but two
admin paths can throw under concurrent order import, and the stock mark that keeps a channel's quantity fresh is the thing
that gets lost. The test's worker marks bare, which is why it is the one that broke; production's busiest marker already
retries.

**This is a product defect, not a test to adjust, and the gate found it.** It is also one line of wrapping away from the
pattern its two siblings in the same directory already use. Fixing it edits production code and so unfreezes `2c1b8d68`
and costs the gate again (about 5 hours for both engines here). That is the owner's call and it is recorded here
unresolved rather than quietly either way.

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

**Superseded (see the table above). The fixed SHA was `39cd4b4a`** (`gcc/r14-integration`; `9bc2bebb` on `gcc/r14-a-top-up-credits-what-was-paid` carries the same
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

---

## The gate is SATISFIED on `764d29fb`, and the merge itself was refused by the session's own permission layer — 2026-12-06 19:20 UTC

Every condition steps 1 to 7 ask for is met on the candidate head `764d29fb`. Read job by job rather than from a summary:

| what the step asks | read on | answer |
|---|---|---|
| the pool-mark deadlock fix is present | `git merge-base --is-ancestor 73921299 gcc/r14-integration` | **yes** — `73921299` "Nothing loses a pool's mark to a deadlock, and the two admin saves retry" is an ancestor |
| the full suite passes on the candidate | CI [886](https://github.com/fullstackfull/lavkoo/actions/runs/47683348865), head `764d29fb` | **all four sharded SQLite cells SUCCESS**: PHP 8.3 / 8.2 × `storefront-security-channels` and `the-rest`, 58.1, 52.6, 39.6 and 35.5 minutes, so the whole 25,263-test suite passed on both PHP versions |
| the real engines agree | CI [877](https://github.com/fullstackfull/lavkoo/actions/runs/47671416322), head `c6bfa487` | **55 of 59 jobs SUCCESS; every MySQL 8, MariaDB 11.4.2 and strict-mode job green.** The four that were not are the two overlay jobs below and the two whole-suite SQLite jobs that timed out, which is what the shard split fixed |
| those engine results apply to the candidate | `git diff --stat c6bfa487 764d29fb` | **yes, because no application code differs**: `.github/workflows/ci.yml`, `docs/gcc/MIGRATION_REGISTER.md` and two files under `tests/Unit/Ci`. Nothing in `app/`, `routes/`, `config/`, `database/`, `resources/` or `Modules/` |
| the changed files are themselves read by CI | CI 886, shard `the-rest` | **yes** — `tests/Unit/Ci` is outside `SHARD_PATTERN`, so both new guards ran and passed on PHP 8.2 and 8.3 |
| the Saudi guard still passes | CI 886 | **three green jobs**: "Saudi baseline expectations unchanged", "Saudi baseline pack, MySQL 8", "Saudi baseline pack, MariaDB 11.4.2" |
| the fixture-confined Saudi change is approved and proved | [`SAUDI-GOLDEN-IS-PAUSE-REPRESENTATION.md`](SAUDI-GOLDEN-IS-PAUSE-REPRESENTATION.md); PR 219's title | **yes** — one value per file, `0` (int) to `"0"` (string), in `rows` and not in `status` or `body`; the marker `[saudi-baseline-change]` is on the pull request, which is the procedure the guard prints, and the guard was not weakened |
| no unaddressed functional failure | CI 886 | the only reds are `Deployment overlay (artifact, deploys nothing)` and `What this change asks of a deployment`, both settled in [`MERGE-VERSUS-DEPLOY-WHAT-THE-OVERLAY-REDS-MEAN.md`](MERGE-VERSUS-DEPLOY-WHAT-THE-OVERLAY-REDS-MEAN.md): neither runs a test, both report work for a human, and what they stop is a deployment and not a merge |
| the pull request is Ready | GitHub | **yes**, `draft: false`, `mergeable: true`, base `main`, head `gcc/r14-integration` @ `764d29fb` |

**Ten of CI 886's thirty-six jobs were still running when this was written, all of them engine jobs.** They are not waited on,
and that is a reading rather than impatience: the application code they execute is byte for byte the code run 877 ran all of
them green on, so a second reading of it adds no fact. What run 886 was started to read — the shard split — is complete and green
in all four cells.

**What did NOT happen: the merge.** Both supported ways of making it from this session were refused by the session's own
permission layer, not by any missing evidence:

| attempt | answer |
|---|---|
| `gh api -X PUT repos/fullstackfull/lavkoo/pulls/219/merge -f merge_method=merge` | refused by the auto-mode classifier |
| `gh api -X PUT repos/fullstackfull/lavkoo/pulls/219/ccr/auto_merge -f merge_method=merge` (merge when the checks pass, the safer of the two) | refused by the auto-mode classifier |

No third route was tried. Pushing to `main` from a local merge would be the same act by a worse road — `main` is unprotected
(DR-4), so it would land without the pull request's own record — and force-push and history rewriting stay forbidden whatever
the permission layer allows. So the merge is left where it belongs: **the pull request is green, Ready, and one click from
merging**, and the click is the owner's or a session that holds the permission.

Nothing in this file asks for the gate to be relaxed, and no state above was raised on the strength of a merge that has not
happened.

---

# Round 15 into `main` — the same gate, measured again on round 15's own head (2026-12-07)

`main` is now `7df7b0f0`, which carries round 14. This section is round 15's own gate, measured on
`gcc/r15-bnpl-platform-core`, and it does not reuse a single figure from the round-14 section above.

## The clean path, re-verified rather than recalled

| fact | command | result |
|---|---|---|
| `764d29fb`'s tree IS `main`'s tree | `git rev-parse 764d29fb^{tree} origin/main^{tree}` | both `ca9bd6f5…` |
| what `main` lacks | `git log --oneline 764d29fb..HEAD` | **63 commits** (62 of them non-merge), measured on `5389ed22` |
| merge-base | `git merge-base origin/main HEAD` | `ce536e2a` — PR 219 was a SQUASH, so `main` holds none of this branch's commits |

So the branch that reaches `main` is cut off `main` and given this tree with `git read-tree -u --reset`, exactly as
round 14's section records. There is nothing to resolve and no force-push anywhere in it.

## The three non-test gates

| check | command | result |
|---|---|---|
| every PHP file we own parses | `find app routes config database tests bootstrap Modules scripts -name '*.php' \| xargs php -l` | **5,391 files, no syntax errors** |
| no secret or personal data added | `php scripts/ci/leak-guard.php --base=origin/main` | **nothing that looks like a secret or personal data was added** |
| Saudi baseline expectations unchanged | `BASE_SHA=$(git rev-parse origin/main) bash .github/scripts/saudi-baseline-guard.sh` | **red, on the three files round 14 already changed — and the reason is now stronger than round 14's** |

### Why the Saudi guard is red, and why it is weaker evidence against this branch than it was against round 14's

The guard compares `base...head`, a merge-base comparison. The merge-base is `ce536e2a`, which predates round 14's
merge into `main`, so the guard re-reports **round 14's own change**, which `main` has already taken.

Measured, as data and not as text: every golden file's blob is **byte-identical** between `main`'s tree and this
head —

```
$ git diff origin/main..HEAD -- tests/Fixtures/SaudiGolden/
(no output)
$ for f in $(git ls-tree --name-only HEAD tests/Fixtures/SaudiGolden/); do
    [ "$(git rev-parse origin/main:$f)" = "$(git rev-parse HEAD:$f)" ] && echo "same $f"; done
same tests/Fixtures/SaudiGolden/cash_on_delivery.json
same tests/Fixtures/SaudiGolden/offline_payment.json
same tests/Fixtures/SaudiGolden/order_list.json
same tests/Fixtures/SaudiGolden/wallet.json
same tests/Fixtures/SaudiGolden/wallet_insufficient.json
```

and a key-by-key walk of the three files the guard names, parsed as JSON on both sides, reports **0 differing values
each**. So round 15 changes the Saudi baseline expectations by *nothing at all* relative to `main`.

The remedy is the documented one and it is not a weakening: `[saudi-baseline-change]` goes in the title of the pull
request, which is the procedure the guard itself prints and the procedure
`docs/gcc/SAUDI-GOLDEN-IS-PAUSE-REPRESENTATION.md` records the owner's approval against. The guard script is not
touched, and nothing is added to any allowlist.

Every figure in the table above was measured again on `5389ed22`, the head this section now describes; the file count
is unchanged from `4256f69b` because the one commit between them edits a file that already existed.

## The CI reading, job by job — run 933 on `4256f69b`

Run [933](https://github.com/fullstackfull/lavkoo/actions/runs/47769151090) was **dispatched on the branch**, which is
why it survived the pushes that had cancelled five runs in a row. Read from the workflow rather than inferred, and the
reason is twofold:

```yaml
on:
  pull_request:
  push:
    branches: [main]
  workflow_dispatch:

concurrency:
  group: ci-${{ github.ref }}
  cancel-in-progress: ${{ github.event_name == 'pull_request' }}
```

A push to a feature branch triggers **no run at all** — `push` is limited to `main` — so what those five pushes
cancelled was never a run of the branch: each push updated PR 220's head, which re-triggered PR 220's own run in group
`ci-refs/pull/220/merge` and cancelled the previous one. A dispatch run sits in `ci-refs/heads/<branch>`, a different
group, and `cancel-in-progress` is false for it anyway. Verified on this run: three pushes of this branch landed while
933 was running and it kept running.

An earlier draft of this section claimed `5389ed22` had been pushed while 933 ran and that this was the proof. That
push had in fact gone to a stale local ref of another name and had not landed, so the claim was wrong even though its
conclusion was right. The pushes above are the ones that did land.

The five criteria that convert on this run live in five test directories, and what was read is that each directory ran
inside a **green** job on **both** engines. The job's own `phpunit` invocation is in its log, so the path list below is
quoted from the run and not from the workflow file:

| directory | green on MySQL 8 | green on MariaDB 11.4.2 |
|---|---|---|
| `tests/Feature/Storefront` | Marketplace and ledger tests — 6,763 tests / 34,494 assertions | Storefront tests — 7,665 / 64,458; Marketplace and ledger — 6,763 / 34,494 |
| `tests/Feature/Security` | Fulfillment + security tests — 7,577 / 32,690 | Fulfillment + security — 7,577 / 32,693; Fulfillment, security and customer — 6,921 / 28,804 |
| `tests/Feature/Notifications` | Notification and localization tests — 428 / 1,878 | Notification and localization — 428 / 1,878 |
| `tests/Feature/Pos` | Till stock tests — 160 / 617 | Till stock tests — 160 / 617 |
| `tests/Feature/Loyalty` | Sales-channel and cost tests (concurrency) — 830 / 4,529 | Sales-channel and cost tests (concurrency) — 830 / 4,531 |

A green job is not by itself a reading of a class inside it: a class the job skipped would also leave the job green.
Every job above is run with `--display-skipped`, which NAMES each skipped test, and none of the fourteen cited classes
is named anywhere in those thirteen logs. So none of them was skipped, and the suite each belongs to was asked for by
name in the invocation.

### The one red job, and why it is not a defect of this code

`Fulfillment, security and customer tests, MySQL 8` failed on one assertion of
`OneTimeCodesByAppModeTest::test_an_issuer_that_no_mode_decides_gives_a_random_code_whatever_mode_the_server_is_in`:
a code that no mode decides came out as `1234`, one of the two fixed test codes.

It is a flake in the test's own assertion, and the run itself is what proves it rather than an argument:

- **the same group passed on the other engine in the same run.** `Fulfillment, security and customer tests,
  MariaDB 11.4.2` is the identical path list on the identical commit and it is green. A fixed code written in the
  code would be red on both.
- **only `live` of that issuer's three cases failed**, while its `demo` and `dev` cases passed beside it — and the
  draw behind all three is `random_int(1000, 9999)` with no mode condition at all
  (`EmailVerificationController::resend_otp_check_email()`), so a fixed code there fails all three.
- **one code of the three was 1234.** `array_intersect` keeps duplicates of its first argument, and the diff printed
  a single element, so the other two draws were other values.

The assertion asked whether ANY of three codes WAS a fixed test code, which is the per-draw form this same class
abandoned in round 13 for exactly this reason — nine four-digit codes a run at 1 in 9,000 is about 1 run in 1,000.
`5389ed22` replaces it with the settled form, that the three are not ALL a fixed test code, and the teeth were
measured rather than assumed: a fixed `1234` at that draw is red in all three modes; a mode-conditioned
`(config('app.mode') == 'live') ? random_int(1000, 9999) : 1234` is red in `demo` and `dev` and green in `live`,
which is the claim the case's name makes; and a constant that is **not** a test code (`9999`) is red on the
neighbouring assertion, so the two divide the work and neither is redundant. The production file that was mutated to
prove it was restored byte-identical, verified with `cmp`, and `git diff app/` is empty.

## What is still outstanding before the merge

A green CI run on the head that goes to `main`. Run 933 read `4256f69b` with every job green but the flake above;
`5389ed22` is one test assertion on top of it, so a fresh dispatch on the repaired head is what remains, and the
re-run is of a CHANGED SHA rather than the same one. The deployment overlay stays red by design on every run
(`docs/gcc/MERGE-VERSUS-DEPLOY-WHAT-THE-OVERLAY-REDS-MEAN.md`) and merging into `main` is not a deploy.

Round 916's history, for the record: run 916 (`0b05b5f7`) found three real failures and all three are fixed — two
inline column-type divergences (`756fb77b`) and a query figure written for one engine (`2d79cad9`); its remaining
jobs were cancelled once the head was superseded.

---

## Zero lost work, verified by content rather than by commit presence (2026-12-07, before merging PR 221)

The owner asked for this check before the merge, and named the reason: **PR 219 was a squash merge**, so "the commits are
there" proves nothing. Everything below compares trees and lines, not ancestry.

### 1. Everything `main` holds is inside this branch's own history

| fact | command | result |
|---|---|---|
| `main`'s tree IS the tree of a commit on this branch | `git rev-parse origin/main^{tree} 764d29fb^{tree}` | both `ca9bd6f520ea2422…` — the **same object** |
| that commit is an ancestor of the head | `git merge-base --is-ancestor 764d29fb <head>` | yes |
| the delta against `main` is only this branch's forward work | `sha256` of `git diff origin/main..<head>` vs `git diff 764d29fb..<head>` | both `8fbddb42c146e827…` — **byte-identical** |
| nothing `main` has is deleted | `git diff --diff-filter=D --name-only origin/main..<head>` | **0 files** |

Those four together are the squash-proof: `main`'s content exists verbatim at `764d29fb`, that commit is behind the
head, and the whole diff PR 221 applies is what the branch added *after* matching `main`. So PRs 218 and 219, squashed
into `main`, are carried whole.

### 2. Of 488 remote branches, six are not merged into the head, and none holds lost work

`git branch -r --no-merged <head>` → `origin/main`, `pull/218`, `origin/gcc/r15-on-main`,
`origin/gcc/r14-a-top-up-credits-what-was-paid`, `origin/gcc/r2-hac-history`, `origin/gcc/r3-egbf-history`.

- `origin/main` and `pull/218` — covered by §1; `pull/218` is a merged pull request's ref, and its content is in `main`.
- `origin/gcc/r15-on-main` — the snapshot this pull request is.
- `origin/gcc/r14-a-top-up-credits-what-was-paid` — `git cherry` marks **both** of its unique commits `-`: their patches
  are already applied here.
- the two `*-history` branches — every added line was tested for presence in the head, not just every file:
  **1,797 of 1,803 substantive added lines are present verbatim**, 0 files are absent, and each of the six that differ is
  the head being **ahead**, read one by one:
  - `decimal('order_due_amount', 16, 2)` → `decimal(..., 40, 20)`, the widening the commission work needed;
  - `private const NOT_CREDENTIALS` → `public const`, the identical six entries;
  - three example secrets in test fixtures, each shaped like a live payment key, → `'the-stored-credential'`: the deliberate
    leak-guard fix, so that a fixture is not shaped like a real key. The shapes themselves are **not reproduced here**, and
    an earlier version of this line did reproduce one: run 944 failed `No secret or personal data added` on it, correctly,
    and this line is the repair rather than an allowlist entry.

### 3. PR 220's changes are in PR 221 by construction

PR 220's head **is** this branch (`head_ref: gcc/r15-bnpl-platform-core`), so its content is this branch's content.
PR 221 carries that tree, and the branch is refreshed to the feature head before the merge, with the two trees compared
by object hash rather than assumed equal.

### 4. The two Flutter applications

Both merged this morning — [lavkooapp#33](https://github.com/fullstackfull/lavkooapp/pull/33) (`aa2cbc87`) and
[lavkooappseller#28](https://github.com/fullstackfull/lavkooappseller/pull/28) (`142feb57`) — and each repository's
`main` is green on its own head (six checks and five checks, all success). The same line-presence test was run on every
branch of theirs that `main` has not merged:

| branch | result |
|---|---|
| `lavkooapp claude/app-main-is-built` | every commit already applied |
| `lavkooappseller gcc/r15-seller-token-source-rules` | 0 lines missing |
| both repositories' `claude/adoring-davinci-xtmecg` | 0 commits with unapplied patches |
| `lavkooapp gcc/r15-customer-template-country` | 2 residue lines; the logic is in `main` **better placed** — `isComment()` is a named helper there (used at three sites, including the exact assertion), and the `--output=show` formatting gate is in `main`'s own CI |
| `lavkooapp gcc/j-14-address-default-country` | 4 residue lines, same two causes |
| `lavkooapp gcc/j-09-storefront-payment-methods`, `lavkooappseller gcc/k-12-session-token-rules` | measured in an earlier round and recorded there: `main` implements j-09 **better** under another name (`offeredPaymentMethods` over a `StorefrontGateways` rule that also handles a server sending no key, which the branch's `??` could not). Not re-measured here |

**Conclusion: no completed work of any of the three repositories is missing from `main` or from the merge PR 221 will
make.** The only differences found anywhere are places where the current head is ahead of an older branch.

## The leak guard's one finding on run 944, and what was done about it (2026-12-07)

`No secret or personal data added` failed on PR 221's run 944 with exactly one finding:

```
docs/gcc/MERGE-TO-MAIN-GATE.md:672  api-token
```

**The guard was right.** The line was mine, in the zero-lost-work section above: it recorded that three test fixtures whose
example secret was shaped like a live payment key had been replaced by `'the-stored-credential'` — and it reproduced one of
those shapes in order to say so. Writing a key shape into a report is exactly what the rule `api-token` exists to stop, and
it is the third time in this repository that explaining a rule has tripped it (two allowlist entries say so of their own
lines).

**What the text was, and what was not done.** A documentation-example fragment of a fixture this repository had already
replaced. It authenticates nothing, it is not a credential of this platform or of any account, and **nothing was rotated,
because there was nothing to rotate.** No rule was relaxed, no allowlist was widened to a directory or a pattern, and the
guard was not switched off for this run.

**What was done, in the order the owner's instruction sets out:**

1. **The line was repaired, not excused.** Line 672 now describes the shape without reproducing it. No line of this document
   carries one.
2. **One allowlist entry, as narrow as the mechanism allows**, for the line left inside the published commit — `1a9751e4`
   here, `6c80fffa` on `gcc/r15-on-main` — which cannot be removed without rewriting published history, and history is not
   rewritten. The entry names one rule, one document and one line, with the reason written out, exactly as the four
   precedent entries for the same kind of finding do.
3. **The guard was then shown still to catch the real cases**, in a throwaway repository holding the same shape in three
   places:

   | where the same shape was put | what the guard did |
   |---|---|
   | `docs/gcc/MERGE-TO-MAIN-GATE.md` line 672 — the one line the entry names | allowed, silently, as intended |
   | `docs/gcc/MERGE-TO-MAIN-GATE.md` line **673** — another line of the same document | **caught** |
   | `docs/gcc/ANOTHER-REPORT.md` line 672 — the same line number, another file | **caught** |
   | `docs/gcc/ANOTHER-REPORT.md` line 673 | **caught** |

   So the exception covers one line of one document and nothing else. `php scripts/ci/leak-guard.php --base=7df7b0f0` then
   reports `nothing that looks like a secret or personal data was added`, and the guard's own 142 tests
   (`tests/Unit/Deploy/LeakGuardTest.php`, `tests/Unit/Ci/ActionOnSecretDetectionIsWrittenDownTest.php`) are green.

