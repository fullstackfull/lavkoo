# Round 13, later the same round → whoever reads next

**Written 2026-12-04, after the handoff of 2026-12-03.** That one is still true about the programme; it is out of date about
where the work is, because fifteen pull requests have been opened since and it names none of them. Read that file first for
the shape of round 13, then this for the current state.

Everything below was read from GitHub or printed by a tool in this repository today. Where I had something wrong earlier in
the session, this file says so rather than quietly stating the corrected version.

---

## 1. The figures have not moved, and that is the honest headline

**1,537 MET / 127 CODED / 95 MISSING** of 1,759 — in code 1,664 (95%), proven 1,537 (87%). Printed by
`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php` (note the path: it is *not* `docs/gcc/tools/count.php`).
`php docs/gcc/tools/check_citations.php` → `unresolved: 0`.

Not one criterion changed state in the work this file covers. That is not a stall; it is what the two lanes actually contain,
and §4 gives the measurement rather than the impression.

## 2. Where the work is

`gcc/r13-tracker` @ `eda6a7f6` is the base every branch below was cut from. **Nothing has been merged into it this session.**

A four-deep stack, each PR its own subject, each merging into the one before:

| PR | head | base | subject |
|---|---|---|---|
| [192](https://github.com/fullstackfull/lavkoo/pull/192) | `b02bb354` | `gcc/r13-tracker` | every log call censused for a secret, instead of three named files |
| [193](https://github.com/fullstackfull/lavkoo/pull/193) | `ad01db8f` | 192's branch | the four refund races are fixed and proven, and three records now say so |
| [194](https://github.com/fullstackfull/lavkoo/pull/194) | `cdae06f2` | 193's branch | the release path's deletions recounted, and why the second pair differs |
| [195](https://github.com/fullstackfull/lavkoo/pull/195) | `cc810dac` | 194's branch | what j:424 is waiting for, which is E-07 and not a branch |

**Merge them in that order.** 193 was opened against `gcc/r13-tracker` by mistake, which made its diff carry 192's two file
deletions while its body said "no production code changes". Its base was moved to 192's branch and its body now says it is
stacked. Nothing was force-pushed and no history was rewritten.

Eleven more round-13 PRs, [181](https://github.com/fullstackfull/lavkoo/pull/181)–[191](https://github.com/fullstackfull/lavkoo/pull/191),
are open, draft and awaiting CI; 24 are open on `lavkoo` in all. On the apps: `lavkooapp`
[23](https://github.com/fullstackfull/lavkooapp/pull/23)–[28](https://github.com/fullstackfull/lavkooapp/pull/28), all six
**green** (runs 104, 112, 114, 116, 122, 124); `lavkooappseller` [23](https://github.com/fullstackfull/lavkooappseller/pull/23)
green (run 101) and [24](https://github.com/fullstackfull/lavkooappseller/pull/24) still running (run 103).

## 3. CI is the bottleneck, and the way to read it is not obvious

**Read run state at the JOB level, never at the run level.** A run's own `status` field reads `queued` while its jobs are
executing. I concluded from `status=in_progress` returning `total_count: 0`, with fifteen runs `queued` and the oldest 4h36m
old, that nothing was running at all and the queue was dead. It was not: run 738 had **35 jobs completed, 1 in progress and 22
queued** at that moment. The runs are contended, not stuck.

```bash
gh api "repos/fullstackfull/lavkoo/actions/runs/<id>/jobs?per_page=100" --jq '[.jobs[] | .status] | group_by(.) | map({(.[0]): length})'
```

What that contention costs, measured on three completed runs of today: 735, 736 and 737 each ran 58 jobs from about 09:10 to
between 12:50 and 13:57 — **near four hours of wall clock per run**, not the 1h33m I had been assuming.

Two consequences worth acting on:

- **A push to a pull-request head cancels that pull request's in-flight run.** `ci.yml` sets
  `cancel-in-progress: ${{ github.event_name == 'pull_request' }}`. Four runs today read `cancelled` for exactly this reason,
  and nothing was wrong with them. Before pushing a correction to a branch whose run has started, ask what it costs: run 739
  had 43 jobs done.
- **Check before you push.** `0 started of 8` means the push is free.

### The overlay job is red on every run and must stay that way

`Deployment overlay (artifact, deploys nothing)` failed on all 16 active runs. It is the guard working: it refuses, rather than
guesses, whenever a release does something an overlay cannot carry — a deleted file, a changed `composer.lock`, a file outside
the application directories. [`../RELEASE_PATH_BEYOND_THE_OVERLAY.md`](../RELEASE_PATH_BEYOND_THE_OVERLAY.md) is the procedure
that consumes its refusal list. Do not soften it, and do not read it as a regression.

You can get its list without waiting for CI, which is how PR 194's figures were obtained:

```bash
php scripts/deploy/build-overlay.php --base=698aa1e --head=<sha> --out=/tmp/overlay
```

`gcc/r13-tracker` @ `eda6a7f6` refuses **37** lines; this stack refuses **39**, the two extra being its own deletions.

### Run 739's one real failure is already fixed elsewhere

`Marketplace and ledger tests, MariaDB 11.4.2` failed on `'orders.order_group_id' => '1279-nNYQP-1796388966'` — the Saudi
dialling-code scan matching `966` inside a random order id. That is the defect PR 191 fixes, and it is the **second** sample of
it; the shipped matcher rejects that exact value. I did not re-push 739's branch for a cause already fixed on another branch at
the price of 43 completed jobs.

## 4. Both lanes are decision-bound, and this is the measurement

**The 95 MISSING.** `docs/gcc/audits/2026-12-04-missing-triage/` answers it after reading all 95: *"Not one of them is a
criterion that code alone closes."* Every row waits on a money answer (24), a non-money owner decision (25), GCC-20's reserved
write levels (6), a provider contract (8), real data or an environment nobody may touch (10), a human act (12), a device or
another repository's CI (7), or a measurement of a moment (3).

**The 127 CODED.** Triaged in `docs/gcc/audits/2026-12-04-coded-triage/`; its single actionable row (`d:629`) was closed
earlier this round. I tested that conclusion again today rather than trusting it, by reading every CODED row in the two app
axes — six rows, all six blocked on something that is not code — and then by trying to BUILD the one row whose remainder read
as pure wiring. See §5: it was not wiring.

So: the lane that is open is defects and false records, not criteria. Four of those were closed today, and §6 lists them.

## 5. j:424 is the worked example, and the lesson generalises

j:424's remainder read as developer work: wire two loyalty writers onto `CustomerMarketBalances::credit/debit` behind an
off-by-default key. I went to build it. Both halves of that sentence were wrong:

- **`config/gcc.php`'s own note on `answers_for`** says the writes are deliberately unchanged, and that *"nothing is listed
  until the backfill has been rehearsed on a disposable copy of the real database and the owner has approved it (charter
  section 4)"*. Making an account the authority for a market with history is **E-07**.
- **The wiring already exists.** `MarketShadowWriteObserver` mirrors a `LoyaltyPointTransaction` exactly as it does a
  `WalletTransaction`; `MarketShadowWrite::mirror` is kind-agnostic; `MarketShadowWriteTest` drives the loyalty kind.

I also had an intermediate conclusion wrong: `CustomerMarketBalances::answersFromAccounts()` consults only `isEnabled()` and
the table, from which I briefly had `answers_for` down as a key nothing reads. `MarketBalanceReader:69` reads it.

**The generalisable part:** when a tracker row's remainder reads as buildable, go and read the configuration comment and the
observers before writing anything. Twice today a row invited work the code had already done.

## 6. What was closed, and what each was tested with

| | what | proof |
|---|---|---|
| 192 | every log call in `app/` and `Modules/` censused for a secret | 136 calls / 3,139 files / 108 context keys, none naming a secret; 5 mutations each red; `tests/Unit/Security` + `tests/Feature/Security` **4,739 passed, 18 skipped, 19,264 assertions** |
| 193 | three records calling the refund races unfixed | the four races green on MySQL 8.0 + MariaDB 11.4.2 (run 737) and MariaDB 10.11.14 (local) |
| 194 | the release path's deletion count and the two pairs' different safety arguments | overlay list computed locally: 37 → 39, delta measured |
| 195 | j:424's remainder, and E-07 named as what it blocks | `tests/Feature/Loyalty` 93/329 and `tests/Feature/Wallet` 531/2,073 green on MariaDB 10.11.14 |

Two production files were deleted in 192: `app/Services/DeliverySyriaService.php`, which held the tree's only partial-secret
log call, and the unrouted `app/Http/Controllers/DeliverySyriaWebhookController.php`. The live `app/Services/DeliverySyria/`
namespace is a different four classes and was not touched.

## 7. A real engine is in this container, and almost nothing was using it

**MariaDB 10.11.14 is installed and running here**, reachable as root over the unix socket. This matters because CI is hours
deep and this is not:

```bash
mysql -u root -e 'CREATE DATABASE IF NOT EXISTS pharmacy_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
mysql -u root -e 'SET GLOBAL innodb_flush_log_at_trx_commit=0'   # one fsync per commit is most of the cost
export DB_CONNECTION=mysql DB_DATABASE=pharmacy_testing DB_USERNAME=root DB_PASSWORD='' DB_SOCKET=/run/mysqld/mysqld.sock
vendor/bin/phpunit -c phpunit.mysql.xml tests/Feature/Loyalty --display-skipped
```

**`-c phpunit.mysql.xml` is not optional.** `phpunit.xml` pins SQLite with `<server>` entries that override the environment,
so `php artisan test` reports four green SKIPS where a race should run. The CI step says exactly this in a comment above it;
I skipped four concurrency tests before reading it.

**Two things to know before relying on it.** `tests/Feature/Concurrency` is slow here — 63 of 768 tests in about 35 minutes,
against roughly 40 minutes for the whole group on CI's MariaDB — because each case starts four PHP processes that build their
own schema, and 4 CPUs with a load under 1 says the cost is per-test setup rather than contention. I stopped that run and ran
the targeted suites instead, which answered the same question in 21 seconds. And **never run two phpunit suites at once**:
`resources/lang`, `storage/framework/cache`, `storage/framework/views` and `bootstrap/cache` are shared, and the
`language-files-unchanged.php` gate will fail a run whose language files another run wrote.

`NothingReadsTheSharingKeyTest`'s dump case skips in **every** checkout, not only in CI: `installation/backup/database.sql` is
matched by `.gitignore:53` (`*.sql`) and is in no clone of this repository. Supplying it would be production data.

## 8. For the owner, and nothing here is assumed to be approved

Non-response is not approval. The register is [`../tracker/owner-decisions.md`](../tracker/owner-decisions.md); two entries
were sharpened today so that one approval visibly releases one criterion:

- **E-07** now names **j:424** as the criterion it blocks, with the reason — approval to rehearse the backfill on a disposable
  copy, the Saudi opening-balance rule, the cut-over date, the rollback window.
- **E-13** is what the refund work still waits on, and it is about intended behaviour, not about the races: the automatic
  refund of an admin-cancelled non-POS wallet-paid order, the points floor, the vendor-panel return credit. No test waits on it.

Still open and untouched: **E-01**, the **Console State Gate**, the **Abandoned Cart `sent_at`** meaning, MyFatoorah's
per-market minor-unit switch, D1-01's marketplace half, i:258's coupon scope, the invoice-number format and the moment of
assignment, the structure-only Saudi schema copy, and whether `ChannelRateLimiter` should fail open at all when the cache
cannot count.

Forbidden and not done: no merge to `main`, no deployment, no production database access, no migration run, no force push, no
history rewrite, no secret pushed, no seller app version change. G0 remains open.

## 9. If you are picking this up

1. `git fetch origin` and read §2's table against GitHub. Do not trust this file's SHAs without checking them.
2. Read job-level CI state, not run-level (§3).
3. Before concluding a tracker row needs code, read the configuration comment and the observers first (§5).
4. Use the local engine (§7) rather than queueing another run to answer a question.
5. A green job is not a read, a grep of a log is not a read, a test that cannot fail is not a test, and a grep count is not a
   census until you have asked what encloses each hit. Today's additions: **a substring is not a literal**, and **a run's
   status is not its jobs' status**.
