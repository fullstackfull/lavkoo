# Handoff to the next Claude account

Written 2026-11-30 while work was still in flight, deliberately rather than at the end: the account can stop at any
moment and a handoff written only when the credit runs out is a handoff that does not get written. **Everything named
here is pushed.** Verified, not assumed: at the time of writing, all nine backend worktrees and both app checkouts
reported zero uncommitted changes and zero unpushed commits.

## 1. The three repositories and where the work is

| repository | branch | head | what it is |
|---|---|---|---|
| `fullstackfull/lavkoo` | **`gcc/r8-integration`** | **`4da30304`** | **Start here.** Rounds 6, 7, 8 and **all five of round 9** merged, plus the owner's tasks A/B/C of 2026-11-30 |
| `fullstackfull/lavkoo` | `gcc/development` | `b397dcb8` | NOT yet fast-forwarded to the integration branch. Older than it |
| `fullstackfull/lavkooapp` | `gcc/r3-customer-app` | `b84ad8f7` | Customer Flutter. CI green as of run 79 on an earlier head |
| `fullstackfull/lavkooappseller` | `gcc/r3-seller-app` | `bab29576` | Seller Flutter. CI green as of run 86 on an earlier head |

`main` is untouched in all three. Nothing has been merged to it and nothing may be without the owner's word.

## 2. The numbers

Measured with `php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php` on `4da30304`:

| | |
|---|---|
| in code | **1,632 of 1,758 — 93%** |
| MET (proven) | **1,443 — 82%** |
| CODED (written, unproven) | **190** |
| MISSING | **125** |
| launch-ready requirements | **45** |

The run of this session: 1,211 MET at its start (69%), 1,319 after round 8 (75%), **1,443 after round 9 (82%)**.
CODED fell 417 → 190, MISSING 130 → 125. The three states always sum to 1,758; if they do not, something is wrong
with the count and not with the plan.

Round 9 per track, each verified by the coordinator on the track's own tree rather than taken from its report:
axis **M 51% → 65% proven** (46 criteria, the largest single move of the session), **E/G/B/F 37**, **H/A/C 22**
(axis C has no CODED left at all, 97%), **I/D 10**. None moved a criterion backwards and no track changed an
application file in round 9.

**What blocks 100% is the CODED pool, not the MISSING one.** Most of the 126 MISSING wait on an owner decision, a
commercial choice or an outside party — all five tracks measured this independently in round 8 rather than assuming
it. The 313 CODED are written code with no evidence a reader can still check, and that is where the next account's
time pays best.

## 3. What is done and pushed

Rounds 6–8, all on `gcc/r8-integration`:

- **Four financial or security defects found and fixed**, each with a reproducer that fails without the fix: the
  Channel Hub answering 500 on every real engine (two sources named a `state` column neither table has); a vendor's
  dashboard counting the platform's own in-house sales as that vendor's (a disclosure between two legal entities);
  Seller Home's top-products card that had never produced a row on any engine; and a credential leak — five
  credential values written verbatim into `audit_logs`.
- **RF-07, approved by the owner on 2026-11-30**: exact decimal comparison with no rounding
  (`App\Services\Money\DecimalAmount`). The owner's correction is in it — `sprintf('%.20F', 1.234)` prints a float's
  binary expansion, so floats are rendered by their shortest round-trip decimal; `null` and invalid values are not
  amounts and equal nothing, not even themselves; and every sum that moves reads the raw column text, byte for byte
  what it was before the cast.
- **The strict-mode blockers opened at the query, not by relaxing the mode** (`config/database.php` untouched):
  StaffScope 4 failures → 0, PlatformAdmin 23F+13E → 0, Storefront 2E → 0, Security 46F+3E → 6F. 16 statements in 11
  files, errors 1055/1140/1366.
- **The owner's tasks A, B and C of 2026-11-30**: a 40-character sentinel into a `varchar(32)` that only a strict
  engine refused; `orders.transaction_ref` widened 30 → 100 so a 32-character gateway reference is not cut and a
  refund finds its payment; and the month chart now puts each day's takings under its own date, with the month total
  unchanged.
- **Harness truth**: 35 fixture declarations across 29 fixtures corrected to the type production actually has —
  including `products.discount`, which is a **varchar** and has been since 2021, so a guard comparing harness
  decimals against production decimals could not see it.
- **A measurement bug in `count.php` itself**: its evidence classifier ignored commit SHAs and feature branches, so
  704 criteria whose proof cites a commit scored as "naming no evidence". 251/626/751 became 1060/130/438; the
  MET/CODED/MISSING totals did not move.

## 4. Work in flight, and the WIP branches

**All five round-9 branches are merged into `gcc/r8-integration` and every one is pushed.** The session ended on the
account's weekly limit (resets 6 December, 15:00 UTC) while tracks I/D and K/L/J were mid-task; both had pushed after
every completed task, so nothing was lost — verified, not assumed: at the end, all nine backend worktrees and both
app checkouts reported zero uncommitted changes and zero unpushed commits.

Each track's branch is kept rather than deleted, so its own history is readable:

| track | axes | branch | state |
|---|---|---|---|
| M | security, CI, migrations | `gcc/r9-m` | **merged** into the integration branch |
| I/D | marketing/ops, orders, payments | `gcc/r9-id` | **merged** |
| H/A/C | shipping, countries, inventory | `gcc/r9-hac` | **merged** |
| E/G/B/F | wallets, permissions, products, themes | `gcc/r9-egbf` | **merged** |
| K/L/J | seller app, Super Admin, customer app | `gcc/r9-klj` | **merged** |

**Check each branch's remote head before assuming these are current** — they were moving as this was written. None
has been merged into `gcc/r8-integration`.

## 5. Tests: what passes and what does not

- **CI run 690** on `gcc/r8-klj` `98b456bd`: **green**, 28 jobs, 23,285 tests / 910,816 assertions on SQLite,
  strict-mode MariaDB 11.4.2 8,083/49,160, Storefront on MySQL 8 7,095/61,181.
- **CI run 691** on `gcc/r8-integration` `9eb17e3e`: 51 success, 1 failure, 2 skipped. The one failure was the
  `varchar(32)` sentinel, fixed in `34e1ee85`. A run was dispatched on `b87ff08d` and its result is not in this
  document — **read it; do not assume it**.
- **The local real-engine gate** (MariaDB 10.11.14, `scripts/ci/gate-in-chunks.sh`): all five chunks run on
  `0814fdfe` passed, including `marketplace-and-channels` (4,928s) and `storefront-and-platform-admin` (2,778s).
- **`tests/Feature/Concurrency` is nondeterministic on a real engine.** Two different tests have each failed once
  across two runs: `WalletBalanceCurrencyConcurrencyTest` and `CountryPoolPublishTest` (a MySQL deadlock on
  `insert into inventory_pools`). Do not treat that chunk's verdict as a gate until the nondeterminism is understood.
  The deadlock is written up in `docs/gcc/POOL-ROW-INSERT-CAN-DEADLOCK-UNDER-LOAD.md` with a one-line hardening that
  was deliberately **not** applied on one unreproduced observation.
- **`main`'s own CI is neither green nor red**: its only run has two jobs CANCELLED at their ceilings (strict mode
  110.2 min of 110; Storefront on MySQL 8 60.3 of 60), so those two gates have no completed run on main's head.

## 6. Decisions the owner has not made

Read `docs/gcc/tracker/owner-decisions.md` and `docs/gcc/OPEN-FINANCIAL-DECISIONS.md` in full. The live ones:

1. **`OrderManager.php:2322` debits a wallet for an order that was never written.** Reproduced: 100.00 → 89.99, zero
   orders, one request, no race. One condition fixes it. Nothing in that path has been changed.
2. **The mixed-currency analytics history.** The recovery window is 90 days wide and moving, because
   `analytics_events` prunes at 90 days while the totals they feed are kept 400 and 1,100 days.
3. **The one-time-code block is 60× shorter than configured.** `temporary_block_time` is labelled minutes in the
   admin settings and compared as seconds everywhere, so a five-minute block lasts five seconds. Pinned as an
   unendorsed characterisation. Reading it as minutes makes every block 60× longer on the live Saudi login.
4. **`CompatibilitySpec` declares `products.discount` and `products.tax` as MONEY** and production keeps both as
   varchar, so a readiness report against a real schema warns on them for ever. Either the spec accepts text for
   those two (the precedent is in the same file for `currencies.exchange_rate`) or the columns are migrated.
5. **A channel account may have no currency**, and its statement rows then carry an empty one while still claiming an
   assumption — and two charges in two different real currencies would share one `ChargeIdentity`.
6. **The admin's Zender test-send writes a one-time code and a phone number into the application log.** The screen
   builds a real six-digit code with `random_int`, substitutes it into the template and logs the whole payload with
   only `secret` hidden, while `ZenderOtpService` beside it redacts the message — so criterion A2-05 is false in this
   tree, in a file no test pinned. A second fault in the same method: `$testOtp` and `$message` are computed and
   discarded and the payload carries the literal `'Test SMS from Postman'`, so an operator testing SMS settings never
   exercises their own template. Pinned as today's behaviour in `OtpLoggingTest`, **not fixed**, because the same
   method decides what is really sent to a messaging gateway. Recommendation: redact both payloads AND send the
   configured template, in one change.
7. **Three Amazon marketplaces appear absent** from `ChannelAccountCountry` (Belgium, Ireland, South Africa). All 20
   listed ids read correctly, but an absent one reads as "country unknown" and matches every country's products. The
   ids were deliberately not added from memory, because a wrong one could cut off a real account.
8. **`PaymentsPanel`'s long-reference exclusion is now correct but the rows it reveals are new to the operator.** The
   widening made a 32-character capture with no order against it a genuine finding, and the panel reported none
   before. Expect the count on that page to rise once; it is not a regression.
9. Plus the read-only production questions, each a single `select`: whether `myfatoorah_refunds` holds rows the hub
   could not show; whether a vendor with id 1 exists; whether `2026_05_07_000001` has run; the live
   `seller_app_version_control` value; and whether the four indexes the platform-admin overview needs are present
   (without `orders.created_at` the same read scans 198,452 rows instead of 6,068).

## 7. The first three tasks

1. **Read the CI run dispatched on `b87ff08d`** and fix any failure at its root cause. Do not take run 690's green as
   evidence for a newer head — that mistake is explicitly called out in the owner's instructions.
2. **Merge the five `gcc/r9-*` branches into `gcc/r8-integration`**, in that order, and re-measure with `count.php`.
   Expect conflicts only in `docs/gcc/EXECUTION_STATE.md` (every track appends a section — keep both) and
   `docs/gcc/EXECUTIVE_ASSESSMENT.md` (**generated** — resolve by running
   `php docs/gcc/tools/refresh_executive_assessment.php`, never by hand).
3. **Attack the CODED pool, axis M first** (120 CODED, 51% proven, the lowest of thirteen). A criterion is CODED
   because its evidence cites a head nobody can still name; proving it is usually reading the code and writing the
   test that was never written, not new features.

## 8. Restoring the five tracks without repeating work

The worktrees exist at `/home/user/wt/{m,id,hac,klj,egbf}`, each with `vendor/` already installed and its own
throwaway database (`pharmacy_testing_{m,id,hac,klj,egbf}`). To restart a track:

```bash
cd /home/user/wt/<name> && git fetch origin && git checkout -B gcc/r10-<name> origin/gcc/r8-integration
```

Before briefing one, give it: its axes' real counts from `count.php`, what the previous round of that track already
did (its branch log), and the file-ownership list so two tracks never edit one file. **Do not re-run Discovery and do
not re-audit the architecture** — rounds 1–5 did that and the results are in `docs/gcc/`.

Four things every track must be told, because each was learned by paying for it:

- **A green SQLite run does not prove a column exists in a `WHERE`, nor a decimal's scale.** SQLite reads an
  unresolvable double-quoted identifier as a string literal, so a filter on a missing column silently matches every
  row. Every financial defect found this week hid behind exactly that.
- **The tree being measured is never the tree being worked in.** `scripts/ci/gate-in-chunks.sh` now enforces it: it
  reads `/proc/<pid>/cwd` for every other running phpunit and refuses if one is in the same worktree.
- **Before changing a behaviour, grep for a characterisation test OF THAT BEHAVIOUR**, not for callers of the
  function. Names in this suite are sentences. RF-07 was already found, pinned and reserved for the owner, and a
  track implemented it anyway because it searched for the mechanism instead of the behaviour.
- **A run is evidence only once its result has been read.** A timeout is not a pass; an abandoned run is not a
  result; and an unexecuted test is not proof.

MariaDB crashed twice on 2026-11-30 with disk and memory free, taking a gate with it each time. On
`Connection refused`, restart it with `mariadbd --user=root --socket=/run/mysqld/mysqld.sock` in the background and
re-run only the chunks that did not finish.

---

## 9. How this session ended, and the two tracks that were interrupted

The account hit its **weekly limit on 2026-11-30 (resets 6 December, 15:00 UTC)**. Two tracks were mid-task:

- **Track I/D** (`gcc/r9-id`) — its last report moved 10 criteria and it had pushed all of it; it then continued and
  pushed more, which is merged. It was writing the push-payload half of I1-10 when it stopped.
- **Track K/L/J** (`gcc/r9-klj`) — merged. It stopped partway through a J-12.2 test "driving the real repository".
  **Its work was not reviewed before it ended**, so read its last commits before building on them.

Neither left anything uncommitted. Both branches are on GitHub.

Three CI runs were in flight and their results were never read: **697** on `0c32a92c` and **698** on
`gcc/r9-klj` `ad26806c`. A dispatch on a ref cancels the previous one on that ref — runs 695 and 696 died that way —
so dispatch **once**, on `4da30304`, and read it before trusting anything about this tip.

## 10. What is NOT verified about `4da30304`

Said plainly, because the temptation is to assume a merged branch is a tested one:

- **No comprehensive CI run has been read on it.** `tests/Unit/Ci` is green (200 tests / 1,787 assertions) and
  `EXECUTIVE_ASSESSMENT.md --check` passes, and that is all.
- **No real-engine gate has been run on it.** The last full engine gate was on `0814fdfe`, five chunks, all PASS.
- The round-9 tracks changed **ten application files** between them, all of them report or repository SQL plus
  `AuditTrail` and `CustomerBalanceLock`. Each track measured its own on MariaDB 10.11.14; nothing has measured them
  **together**.

So the first task in §7 stands: dispatch CI once on `4da30304`, read it, and fix the root cause of anything red.
