# Handoff — Round 14, the merge gate: where it stands, and the four things left

**Written:** 2026-12-06 13:15 UTC · **Branch:** `gcc/r14-integration` · **Base:** `main` (unprotected, DR-4)
**Code frozen at:** `73921299` · **Branch head when this was written:** see `git log -1` (documents only on top of the frozen code)

Read this first. Everything below is measured and every log is in
[`docs/gcc/audits/2026-12-06-round-14-gates/logs/`](../audits/2026-12-06-round-14-gates/logs) (gzipped, as the runs printed them),
with the exact runners in [`../scripts/`](../audits/2026-12-06-round-14-gates/scripts). Do not re-derive any of it.

## 1. The owner's standing decision, verbatim in effect

`FIX DEADLOCK → VERIFY FINAL SHA → MERGE MAIN → COMPLETE REMAINING PLAN`, from the owner's message of 2026-12-06
(`OWNER DECISION — FIX THE DEADLOCK BEFORE MAIN`). It carries:

- **Pre-approval to merge into `main`** once the final gates pass. No new question needed for the merge itself.
- **Pre-approval for the Saudi golden change**, conditional on proof that the diff is confined to fixture representation. That proof is
  done, in [`docs/gcc/SAUDI-GOLDEN-IS-PAUSE-REPRESENTATION.md`](../SAUDI-GOLDEN-IS-PAUSE-REPRESENTATION.md). The marker
  `[saudi-baseline-change]` goes in the MERGE PULL REQUEST title. **The guard must not be disabled.**
- Still forbidden: force push, production deploy, production database, real payments, activating any unsettled money path.
- After the merge: do not stop. Go to the 130 CODED / 89 MISSING route in
  [`docs/gcc/AFTER-THE-MERGE-WHAT-IS-ACTIONABLE.md`](../AFTER-THE-MERGE-WHAT-IS-ACTIONABLE.md).

## 2. The deadlock fix — DONE, and proven both directions

`73921299`. `DirtyPools::mark()` upserts into the unique key of `inventory_pools`; an insert into that key's gap loses a deadlock to a
process marking a neighbouring key. Its two siblings already carried `attempts: 5`; marking carried nothing.

| file | change |
|---|---|
| `DirtyPools::mark()` | `DB::transaction(..., attempts: 5)`, same bound as its siblings |
| `PoolSettings::save()` | `attempts: 3` on the settings transaction (it had none) |
| `ChannelProductController::settings()` | save + audit + mark + outbox in ONE transaction, `attempts: 3`, `refresh()` first |

**The rule that shaped it, and that a later change must not break:** Laravel rethrows a concurrency error from a NESTED transaction
without retrying (`ManagesTransactions::handleTransactionException`), because InnoDB has already rolled the outer one back. So a retry
inside `mark()` reaches only a caller who marks outside a transaction; every caller who marks inside its own carries the attempts
itself. All four call sites are named in `DirtyPools::mark()`'s docblock.

Proof, both directions:

| evidence | result |
|---|---|
| `AMarkLostToADeadlockIsNotLostTest` against the code BEFORE the fix | pool-settings save dies with an uncaught `DeadlockException`; listing save never comes back for its mark; order sweep PASSES (its `attempts: 3` was already right) |
| the same test after | 3 tests, 24 assertions, green |
| `CountryPoolPublishTest::test_four_processes_...` on MariaDB 10.11.14, 12 repetitions | **12/12 green, 20 assertions each** (`logs/prove_pool_fix2.log.gz`). Before the fix it lost a worker 1 run in 5 |
| the whole concurrency class + the new test, MariaDB | 7 tests, 76 assertions, green |

## 3. The gates on the frozen `73921299` — three of five chunks to finish

**SQLite, full, strict** (`logs/final_sqlite_73921299.log.gz`): `Tests: 25259, Assertions: 920058, Failures: 1, Skipped: 439`. The one
failure was `MigrationRegisterIsCompleteTest` — a GENERATED document, four "N test files" counts moved by the new test file. Regenerated
with its own tool (`8fabea4e`); `tests/Unit/Ci` 236 tests / 2,822 assertions green. **No behavioural failure.**

**MariaDB 10.11.14, strict, five chunks** (the suite does not fit one background command: 25,256 tests need ~4h, the ceiling is 2h; the
partition is generated and checked — every test in `phpunit.mysql.xml` in exactly one chunk, the five counts summing to 25,256, see
`scripts/chunks.json`):

| chunk | tests | assertions | failures | skipped | state |
|---|---:|---:|---:|---:|---|
| 1 | 5,900 | 32,754 | 0 | 16 | **green** |
| 2 | 5,898 | 48,144 | 0 | 3 | **green** |
| 3 | 5,898 | 40,782 | 0 | 2 | **green** |
| 4 | 5,894 | — | — | — | **NO READING YET.** The published `mariadb_73921299_chunk4.log.gz` is a DEAD-SERVER run: this session's worker restarted, took MariaDB with it, and every test errored. It is kept only as the record of that hazard. Run it again |
| 5 | 1,669 | — | — | — | **not started** |

17,696 of 25,256 read on a real engine with nothing red. **Chunk 5 is the one that held the deadlock**, so it is the chunk that matters
most: on the frozen code before the fix it was `Failures: 1`.

Run what is left, one at a time, alone in the container:

```bash
cd /home/user/wt/r215 && DB_PASSWORD=<throwaway> docs/gcc/audits/2026-12-06-round-14-gates/scripts/gate_mariadb_chunk4.sh
cd /home/user/wt/r215 && DB_PASSWORD=<throwaway> docs/gcc/audits/2026-12-06-round-14-gates/scripts/gate_mariadb_chunk5.sh
```

**The server dies.** It happened TWICE in this session, once on its own and once when the session's worker restarted. The symptom is
`[2002] Connection refused`, or a progress stream of nothing but `E`. `sudo service mariadb start` brings it back. **A run against a
dead server is not a red gate — it is no reading at all**, and the first time it cost me twelve attempts I almost believed. So:

```bash
mysqladmin --protocol=tcp -h 127.0.0.1 -P 3306 -uroot -p<throwaway> ping   # before
...run the chunk...
mysqladmin --protocol=tcp -h 127.0.0.1 -P 3306 -uroot -p<throwaway> ping   # and after, before believing anything
```

## 4. CI on real engines — read, and what it says

| run | SHA | result |
|---|---|---|
| `47565216829` | `571ad633` (= code `2c1b8d68`, pre-fix) | **59 jobs: 56 success, 3 skipped.** The 3 skipped are the pull-request-only jobs, the Saudi guard among them. 50 engine jobs green on MySQL 8 and MariaDB 11.4.2, including four strict-mode MariaDB 11.4.2 jobs, migration apply/rollback on both, and **Saudi baseline pack on both** |
| `47627355234` | `73921299` (the fix) | 59 jobs: 53 success, 3 skipped, **3 failures — all the same register guard**, read job by job. Every one of the 50 engine jobs green WITH the fix |
| `47641267047` | `8fabea4e` (register regenerated) | dispatched; **read this one and expect it clean** |

`ci.yml` runs on `pull_request`, on pushes to `main` only, and on `workflow_dispatch`. A push to this branch creates NO run — use a
dispatch or the pull request.

## 5. The four things left

1. **Finish MariaDB chunks 4 and 5** on `73921299` (commands above). Chunk 5 is the deadlock's own chunk.
2. **Read CI `47641267047`** job by job.
3. **Merge**, which the owner pre-approved once 1 and 2 are green: a pull request from `gcc/r14-integration` into `main` whose title
   carries **`[saudi-baseline-change]`** — that marker is the only thing that clears the Saudi guard, and the guard's job only runs on a
   pull request, so a push straight to `main` would BYPASS it rather than satisfy it. Put the owner's approval and a link to
   `SAUDI-GOLDEN-IS-PAUSE-REPRESENTATION.md` in the body. No force push. Then read `main` back: SHA, tests, protection.
4. **Do not stop there.** `AFTER-THE-MERGE-WHAT-IS-ACTIONABLE.md` holds the route: the CODED criteria whose own notes say a test is
   missing first, then the MISSING ones that name no owner decision (E first, then D's BNPL). Never a documentation-only round.

## 6. Two things I could not do, so that nobody looks for them

- **Cancelling queued CI runs was refused** by this session's permission layer. Three superseded runs sat ahead of the candidate for
  hours. They have since completed on their own; if the queue starves again, a person has to clear it.
- **One performance budget runs in no job at all**: `OverviewOnASaudiSizeDatasetTest` is gated on `PLATFORM_ADMIN_PERF=1`, which nothing
  sets. And 24 `MigrationsRunTwiceTest` cases run on NEITHER engine, 16 of them because `products`, `orders` and `coupons` come from
  `installation/backup/database.sql` and not from any migration. Both are pre-existing coverage gaps, named in
  `MERGE-TO-MAIN-GATE.md`, and both belong on the after-the-merge list rather than in a gate that pretends they are covered.
