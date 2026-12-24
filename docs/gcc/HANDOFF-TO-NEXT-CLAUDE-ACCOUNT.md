# Handoff to the next Claude account

Rewritten 2026-12-01, during round 10, while work was still in flight — deliberately, because an account can stop at
any moment and a handoff written only at the end is one that does not get written. **Everything named here is
pushed.** The previous version of this file (round 9's) is in the history of this path; what it said about branches
and CI is superseded below.

## 1. Where the work is

| repository | branch | head | what it is |
|---|---|---|---|
| `fullstackfull/lavkoo` | **`gcc/r10-integration`** | **`92fe7673`** | **Start here.** Rounds 6–9 plus **all five round-10 tracks** |
| `fullstackfull/lavkoo` | `gcc/r10-{m,id,hac,klj,egbf}` | see §4 | each track's own history, kept, all merged into the above |
| `fullstackfull/lavkooapp` | `gcc/r10-customer-app` | `7b30be4` | Customer Flutter. One new test (J-09.5); CI read green |
| `fullstackfull/lavkooappseller` | `gcc/r10-seller-app` | `bab2957` | Seller Flutter. Created, **no commits**: every open seller criterion is owner-blocked |

**`main` is NOT what the older documents say.** Measured 2026-12-01: of the 170 pull requests of `lavkoo`, **none is
open** and **78 are merged into `main`**, the last stage on 2026-11-25 (`ce536e2a`). The claim "nothing is merged,
`main` is untouched" is false and load-bearing — a reader who believes it mis-reads every criterion that cites a
draft pull request. `docs/gcc/OPEN-MAIN-HAS-RECEIVED-THE-WORK.md` has the measurement, what it does **not** establish
(who merged them, under what authority — **this session merged nothing into `main`**), and the proof that the
integration branch is missing none of `main`'s content (its four extra commits are all merge commits).

## 2. The numbers

`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php` on `92fe7673`. **Never hand-type a figure**; if a
written one disagrees with the script, the script is right.

| | start of round 10 | now |
|---|---|---|
| MET (proven) | 1,443 — 82% | **1,476 — 84%** |
| CODED (written, unproven) | 190 | **157** |
| MISSING | 125 | **125** |
| in code | 1,633 — 93% | 1,633 — 93% |
| launch-ready requirements | 45 | **48** |

Per axis now: A 156/8/9, B 80/4/7, C 91/0/3, D 149/20/10, E 68/5/15, F 72/2/3, G 93/1/9, H 145/2/10, **I 141/38/6**,
J 92/3/3, K 91/5/8, L 87/0/7, **M 211/69/35**.

**MISSING did not move, and that is the finding of round 10, not a failure of it.** All five tracks triaged their own
MISSING pool against the code rather than against its gap text, and between them found **nothing closable by a test**:
every one needs production code (not a lane's to write), an owner decision, a production read, a device, or an outside
party. The remaining work that a lane CAN do is in the CODED pool — **I (38) and M (69) hold 107 of the 157.**

## 3. CI, said precisely

- **Dispatch once, on a head that is finished.** Measured on 2026-12-01, because the round-9 handoff had it half right: a second
  dispatch on the same ref **CANCELS a run of that ref that is still queued** (run 700 died that way), while a run already **in
  progress** survives, because `cancel-in-progress` is true only for `pull_request`. So the newest dispatch is the one that lives, and
  a dispatch on a moving branch throws away the queued run you were waiting for.
- GitHub's shared runners were **hours behind all of 2026-12-01**. Run 697 sat queued for ~7 hours. Expect this.
- **Run 697** (`gcc/r8-integration` `0c32a92c`, a round-9 head): failed. Read job by job, its failures are the same
  four classes round 10 repaired, **plus one that was new information**: `Checkout, payment and permission tests` red
  on both real engines over a stale pin (see §4, track M, item 5).
- **Run 698** (`gcc/r9-klj` `ad26806c`): failed, same classes. **Run 699** was dispatched on `034a1a29` and was still
  queued when this was written.
- **Run 701 on `e1627e73` IS read, job by job: 47 success, 3 failure, 2 skipped, and the three failures are one
  failure** — the seller-v3 shop-audit shape, `subject_id: int` against a `string` answer, which this round's harness
  correction caused and which is fixed in `bb84eb2a` (backend) and `9bfff08` (seller app). **`Tests, SQLite (PHP 8.3)`
  is green: 24,012 tests, 913,767 assertions, 409 skipped.** A run on the FIXED head has not been dispatched yet;
  that is the first task in §6.
- **Read a failure job by job.** `There were N errors:` in a job log is followed by the SKIPPED list in the same
  shape; counting those as faults is how 39 errors reads as 150.

## 4. What round 10 did, per track

**Track M (coordinator, `gcc/r10-m`, merged).** Five CI repairs, each at its root cause, and five criteria raised:

1. Two registers were stale against the owner's task B; one had the same allow-list entry pasted twice under one key.
2. The customer-table guard refused the owner's widening of `orders.transaction_ref`. The decision is now written
   down twice — `NAMES_A_CUSTOMER_TABLE`, and a new `RETYPES_A_CUSTOMER_COLUMN` whose exact statement a test reads
   back out of the migration, so a narrowing or a different width takes the allowance away.
3. **A test that assumed the month it was written in.** The cost-reversal export test reads the NOVEMBER export and a
   reversal is dated the day it is MADE. It is December. Measured at three clocks. The clock is frozen now. **Look
   for more of these.**
4. **Two fixtures declared as integers what the platform writes as text** — 39 errors and 4 failures of the
   strict-mode storefront job, every one reported as `1305 SAVEPOINT trans<n> does not exist`. **That message is the
   rollback failing, not the fault**: a write was refused with 1366, the rollback could not find its savepoint, and
   the real error never reached the log. `audit_logs.subject_id` is a string in the platform's own migration (a
   lifecycle decision's subject is the MARKET, `'AE'`); `vendor_ledger_entries.reference_id` is written as
   `'pending-' . uniqid()` by `PayoutService`. 39+4 → **52 green**.
5. A pin whose defect had been fixed: `PaymentsPanel::REFERENCE_WIDTH` is 100 now, so a 32-character capture with no
   order is **reported**. The pin asserted the old exclusion and was red on both real engines while **passing as a
   skip on SQLite** — which is how a stale pin hides.
   Criteria raised: M1-V2 (the action on detection, now written for all three repositories), M2-16 (what `down()`
   actually does — two deliberate exceptions found and recorded), M3-03 and M3-04 (a product from before the country
   marker, read back as the database's own text), M1-01 (the PR ledger, regenerated: 170 rows, `check_pr_ledger.py`
   exits 0, was 136 recorded / 5 moved / 34 missing).
   Also: `docs/gcc/SECRET-SCAN-ACTION-ON-DETECTION.md`, and a characterisation test of the push-topic mismatch below.

**Track I/D (`gcc/r10-id`, merged).** 12 criteria of axis D, each with "CI not read" replaced by a read run on SQLite
and MariaDB, plus the nine suites run together under `DB_STRICT_TESTS=1` (100 tests / 287 assertions, zero skips).
Raised nothing in axis I and said why: its reasons are owner decisions and Flutter work, not absent runs.

**Track E/G/B/F (`gcc/r10-egbf`, merged).** 6 criteria (B, F). Full triage of its 34 MISSING: 17 need production
code, 17 need an owner or an outside party, **none closable**. Correction worth keeping: B-168's creator list was
stale — six writes in five files, not five.

**Track H/A/C (`gcc/r10-hac`, merged).** 5 criteria, each a round-9 blocker re-measured rather than carried over.
**Two real defects, measured and not repaired** — see §5.

**Track K/L/J (`gcc/r10-klj`, merged).** 4 criteria. **It reviewed the J-12.2 work the previous account left
unreviewed and found it complete and honest** (CI 46483505794 green on its exact SHA, no skip, drives the real
repository) — what was stale was the J-12 card's own fields, which read "none for the temporary_token hand-off" and
now name the test and the run. Two evidence corrections on measurement, one of them its own first draft, which
**passed vacuously** because the route answered 500. All seven L criteria are blocked on one thing:
`PlatformAdminGrantService` refuses any level but 1 by design.

## 5. Open for the owner (nothing here is a lane's to decide)

1. **`vendor_ledger_entries.reference_id`: varchar or integer in production?** One read-only `SHOW COLUMNS` settles
   it. The owner authorised the read and set six conditions on 2026-12-01 (expand-only widening on a development
   branch if it is an integer, proven against a double reserve, a double debit and both engines in strict mode; no
   migration to production without separate approval; and **if the type cannot be read, the item stays open and no
   money rule moves on a guess**). This session has no production access, so condition 6 governs.
   `docs/gcc/OPEN-VENDOR-LEDGER-REFERENCE-ID-TYPE.md`.
2. **The push topic case** (settled: the customer app's `main` writes the code in capitals since 2026-12-06) — the server publishes `sixvalley_KW`, the app subscribes `sixvalley_kw`. An FCM topic
   admits both and nothing folds them: a Kuwaiti push is accepted, delivered to a topic with no subscribers, and
   **reported as sent**. Latent only because the flag is off. Must be settled before
   `GCC_STOREFRONTS_ENABLED` goes on anywhere. `docs/gcc/OPEN-PUSH-TOPIC-CASE-MISMATCH.md`, and
   `tests/Feature/Notifications/MarketPushTopicCaseMismatchTest` pins both spellings.
3. **The seventh market** — the customer app lists and offers a market it cannot then serve, silently.
   `docs/gcc/OPEN-SEVENTH-MARKET-CHOICE-REVERTS.md`.
4. **Were the 78 merges into `main` all authorised?** The history shows them; this session can only report it.
5. Still open from before: the wallet debit at `OrderManager.php:2322` with no order written; the mixed-currency
   analytics history; the one-time-code block 60× shorter than configured; `CompatibilitySpec` versus the varchar
   `products.discount`/`tax`; a channel account with no currency; **the Zender admin test-send still logs a live
   one-time code and a phone number** (re-confirmed 2026-12-01); the three unconfirmed Amazon marketplace ids; and
   the read-only production questions — `A-464` and `H-713` each unblock several other items.

## 6. The first four tasks

1. **Dispatch CI once on the current integration head and read it.** Run 701 is read and had one real failure, now
   fixed; what has not been proven is a run with that fix in it. Dispatch on a head that is finished — a second
   dispatch cancels the queued run of the same ref.
2. **The November-clock sweep is done**: the whole suite has been read on both sides — locally (23,818 tests) and in
   CI (24,012, green). One clock was found and frozen; no other test in the suite depends on the month.
3. **Attack the CODED pool: axis I (38) and axis M (69) are 107 of the 157.** A criterion is CODED because its
   evidence cites a head nobody can still name, or a run nobody read. Proving it is usually reading the code and
   writing the test that was never written — not new features.
4. **Do not spend the round on MISSING.** Five tracks measured it independently: nothing in it is closable by a test.

## 7. Working in this container

- The three repositories are at `/home/user/{lavkoo,lavkooapp,lavkooappseller}`. Worktrees for the tracks at
  `/home/user/wt/{m,id,hac,klj,egbf,int}`.
- **Give every worktree a REAL `vendor/`**: `cp -al /home/user/lavkoo/vendor <worktree>/vendor` (hard links, no
  disk). A SYMLINK makes PHP resolve `__DIR__` through it, so Composer's base directory is the main checkout and
  **every `App\*` class loads from there** — a lane would measure code it did not write, and a mutation would prove
  nothing. Found by track I/D by mutating a class and watching its tests stay green.
  `docs/gcc/OPEN-WORKTREE-RUNS-LOAD-THE-SHARED-CHECKOUT.md`.
- `composer install` falls back to git clones through the proxy and leaves ~10 GB of `.git` inside `vendor`. Delete
  them (`find vendor -name .git -type d -exec rm -rf {} +`): 11 GB → 1.5 GB.
- **`php8.3-bcmath` is needed** and is not in the base image. Without it two refund cases error with
  `Call to undefined function bcadd()` and read as a defect; CI has had bcmath all along.
- **The clone is shallow.** `docs/gcc/tools/tracker-generator/gen_pr_ledger.py` aborts with `baseline anchor no
  longer holds at c5c04b7b...`, which does not say that the commit is simply absent. `git fetch --unshallow`.
- MariaDB locally: `mariadbd --user=root --socket=/run/mysqld/mysqld.sock &`, root password `ci-root-password`, one
  database per lane (`pharmacy_testing_<lane>`). It is **10.11.14**; CI's strict job is **11.4.2**, so a strict
  result here is indicative and the job is the evidence.
- A real-engine run: `DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=pharmacy_testing_<lane>
  DB_USERNAME=root DB_PASSWORD=ci-root-password EXPECT_DB_DRIVER=mysql vendor/bin/phpunit -c phpunit.mysql.xml`, plus
  `DB_STRICT_TESTS=1` for the strict gate.
- **Run `tests/Unit/Ci` before every push.** It is the cheapest suite here and its whole job is to notice that a
  change to a statement, a migration or a test directory is a change to a register. A new test directory must be
  named in a real-engine group **and** in the strict-mode job, or declared with a reason.
- `docs/gcc/EXECUTIVE_ASSESSMENT.md` is **generated**: `php docs/gcc/tools/refresh_executive_assessment.php`. Never
  edit it, and never resolve a merge conflict in it by hand.
- Four cores. Five lanes at once thrash; three heavy runs plus the coordinator is the practical ceiling.

## 8. Rules that were each learned by paying for them

- **A green SQLite run does not prove a column exists in a `WHERE`, nor a decimal's scale, nor that text is refused
  by an integer column.** Every money defect of these rounds hid behind exactly that.
- **A skip is not a pass, and a skipped case is where a stale pin hides.** Two of round 10's reds were green on
  SQLite because the case skipped there.
- **Before changing a behaviour, grep for a characterisation test OF THAT BEHAVIOUR**, not for callers of the
  function. Names in this suite are sentences.
- **A run is evidence only once its result has been read.** A timeout is not a pass; an abandoned run is not a
  result.
- **Assert against the database's own text** when the question is whether a value changed. `assertEquals` calls
  `10.00` and `10.0` the same thing; a rewrite that changes a stored form is exactly what you are looking for.
- **One phpunit per worktree, and check before you start one.** `pgrep -af phpunit` (not `pgrep -c phpunit`: the
  process is named `php`). Two runs in one worktree share `resources/lang` and the schema, so a measurement taken
  while another run is going attributes one process's writes to the other. It cost a false culprit in round 10's
  language-key hunt, and `scripts/ci/gate-in-chunks.sh` exists to refuse exactly that.
- **Never fix production code to make a test green.** Write the reproducer, record it in a
  `docs/gcc/OPEN-*.md` with the exact measurement, leave the criterion honestly CODED or MISSING, and move on.
