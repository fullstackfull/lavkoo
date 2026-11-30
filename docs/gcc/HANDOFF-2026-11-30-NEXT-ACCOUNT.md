# Handoff — 2026-11-30, 04:00 UTC

Supersedes `HANDOFF-2026-11-29-NEXT-ACCOUNT.md`. Read `EXECUTION_STATE.md`'s open-defects register and its
"Round 6" section before anything else; this file says only what is in flight and what to do next.

## Read this first: there is a money defect awaiting the owner

`OrderManager.php:2322` debits a customer's wallet without ever asking whether an order was written. Measured in ONE
request with no race: balance 100.00, cart 10.01, cart cleared between `generateOrder`'s two reads of it -> balance
89.99, **zero `orders` rows**, and a 403 saying the cart is out of stock.

Reproducer: `tests/Feature/Wallet/WalletIsDebitedForAnOrderThatWasNeverWrittenTest`, 6 tests / 15 assertions, green
on SQLite and on MariaDB. Recommendation: `WALLET-DEBIT-WITHOUT-AN-ORDER-FIX-RECOMMENDATION.md`, one condition, no
new lock. **No runtime code has been touched and none may be until the owner authorises it.** Do not re-derive this;
do not "tidy" the reproducer; do not widen
`WalletBalanceCurrencyConcurrencyTest`'s ledger assertion, which is deliberately red at about 2 runs in 12.

## Branch state

| repository | branch | SHA | state |
|---|---|---|---|
| `lavkoo` | `gcc/development` | `b397dcb8` | pushed; CI 685 dispatched on it |
| `lavkoo` | `gcc/r6-integration` | see `git log` | round 6, NOT yet pushed or fast-forwarded into `gcc/development` |
| `lavkooapp` | `gcc/r3-customer-app` | `6e7b107` | pushed, CI re-running after the repair |
| `lavkooappseller` | `gcc/r3-seller-app` | `4930579` | pushed, suite verified locally 2036/2 |

`gcc/r6-integration` carries: the seller-revenue-by-currency switch (dormant), Track I/D's 320 harness declarations
plus the precision guard, the concurrency observation and its record correction, the wallet reproducer and
recommendation, the chunk-file environment documentation, and the `EXECUTION_STATE.md` round-6 entry.

**Why it is not merged yet:** the full SQLite gate and the full real-engine gate have not been run on its final tip.
Do that before fast-forwarding `gcc/development` to it. Partial engine evidence already collected on that tip, all
green: `tests/Feature/Wallet` 523/2048, payments + Pos + Refund + Checkout + Cart + Coupon + Currency + Referral
1100/4987, Accounting + OperationalCosts + Unit/Wallet 1072/4973 -- **2695 tests / 12008 assertions**, which is what
matters for Track I/D's widening because SQLite declares no decimal scale and cannot see it at all.

## How to run the two gates (both have traps that cost a chunk each)

SQLite, the whole suite in 10 chunks, about 67 minutes:

    scripts/ci/gate-in-chunks.sh --chunks scripts/ci/gate-chunks.txt

Real engine, 13 chunks, money and locking first:

    mysql --socket=/run/mysqld/mysqld.sock -uroot -e "CREATE DATABASE IF NOT EXISTS pharmacy_testing_engine"
    EXPECT_DB_DRIVER=mysql EXPECT_DB_VERSION='^10\.11\.' DB_CONNECTION=mysql DB_SOCKET=/run/mysqld/mysqld.sock \
      DB_DATABASE=pharmacy_testing_engine DB_USERNAME=root DB_PASSWORD= \
      scripts/ci/gate-in-chunks.sh --chunks scripts/ci/gate-chunks-real-engine.txt --partial --config phpunit.mysql.xml

Four things that are not optional, every one of them learned by losing a run:

1. **`-c phpunit.mysql.xml`.** `phpunit.xml` pins `DB_CONNECTION=sqlite` with `<server>` entries that OVERRIDE the
   environment, so without the flag a "real engine" run is SQLite wearing the engine's name.
2. **`DB_SOCKET`, not `DB_HOST`.** `root` over TCP answers 1698 here; only the socket authenticates.
3. **`EXPECT_DB_VERSION`.** `CiDatabaseTest` defaults it to `^8\.` (MySQL 8, what CI runs). Omit it on this
   container's MariaDB 10.11.14 and the fulfillment chunk goes red for the runner, not the code.
4. **`test` in the database name**, as an underscore-delimited word. `RefusesToTouchALiveDatabase` refuses to drop
   tables otherwise: `gate_real_engine` produced 441 errors in one chunk, every one the guard working.

If MariaDB is not running: `mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld && mariadbd --user=mysql &`.

## The rule I broke, so you do not

**A worktree being gated is frozen.** I committed onto the gated tree twice mid-run before correcting it; both files
happened to be unread by the chunks already finished, so that run's evidence survived by luck. Stage integration in
its own worktree (`gcc/r6-integration` is how) and leave the gated tree alone until its run prints its totals.

Also: **a green SQLite run does not prove a query's columns exist.** SQLite reads an unresolvable double-quoted
identifier as a string literal, so `where('missing_column', '!=', 0)` matches every row instead of failing. Measured:
MySQL 500, SQLite 200 answering 5 of 5. And **never compare two responses without asserting each SUCCEEDED first** --
two failures of one address match each other, which is how a 500 survived a green suite.

## Open, in rough order of value

1. **The owner's four decisions**, listed at the end of `EXECUTION_STATE.md`'s register and in
   `OPEN-FINANCIAL-DECISIONS.md`. The wallet debit is first.
2. **Gate and merge `gcc/r6-integration`**, then dispatch CI once on the frozen tip.
3. **469 decimal declarations in 117 test files outside `tests/Support`**, built inline per file. Same hazard as the
   320 just repaired, and bigger. The guard says it does not read them rather than implying coverage.
4. **The three defects Track E/G/B/F found and correctly did not fix**: `HomeMetrics::topProducts()` has never run on
   either engine (ambiguous `created_at`, swallowed by `HomeController::safely()`); `salesSummary()` scopes on
   `seller_id` without `seller_is`, so seller 1 sees the in-house shop's orders; nothing renders
   `seller-views/home.blade.php`.
5. **The 130 missing criteria.** The clear majority wait on the owner or on outside parties; the per-criterion triage
   is in each axis tracker's dependency field, and the tracks' own reading of it has been more accurate than mine.
6. **`NothingReadsTheSharingKeyTest`'s dump scan** can never run here: `installation/backup/database.sql` is matched
   by `.gitignore`'s `*.sql` and has never been in the repository. It needs the owner's installed copy.

## Figures

**1628 in code (93%) · 1211 proven (69%) · 130 missing of 1758.** Round 6 moved none of them, by design: both tracks
repaired instruments. Re-count with
`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`, and remember that
`docs/gcc/tools/refresh_executive_assessment.php --check` goes stale on any tracker edit and tells you so.
