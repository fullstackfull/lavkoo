# Handoff — round 14, first batch — 2026-12-05 11:42 UTC

Written from `/home/user/wt/feat` and `/home/user/wt/sla`, worktrees of `fullstackfull/lavkoo`.

Nothing was merged into `main`, nothing was deployed, no migration was added and no production access was taken. The
market-account write switch is still empty, so no live figure moves.

## 1. Figures, read on this branch and not retyped

`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`:

- **MET 1,540 / CODED 130 / MISSING 89**, of 1,759 criteria over 359 requirements: **in code 95%, proven 88%**.
- Previous reading on `ca542257`: MET 1,540 / CODED 129 / MISSING 90. Two criteria moved MISSING → CODED this batch
  and one of those was counted in the earlier reading, which is why the net is one.

`php docs/gcc/tools/check_citations.php`: **unresolved 0**.

## 2. What was pushed

| branch | head | what it is |
|---|---|---|
| `gcc/r14-the-points-stay-in-their-market` | `67d67219` | the five wallet writers and both points writers obey the market switch; PR 217, draft |
| `gcc/r14-a-top-up-credits-what-was-paid` | see §5 | the display decimals taken out of the top-up's conversion |
| `gcc/r14-integration` | `67d67219`, then the above | every open head of all three repositories is an ancestor of it |

## 3. The scope error of this batch, found and closed

The wallet half of GCC-15 slice 4 was wired through **two** writers. This platform holds **five** copies of one wallet
write — `CustomerWalletWriter`, which six callers come through, and the four originals the panels, the repositories and
the order pipeline still use — and **two** of one points write.

Wiring some and not others would have been worse than wiring none. A listed market's top-up landing in its account
through the seller API and only in the one `users` column through the admin panel would put the two figures permanently
out of step, and the backfill's reconciliation is what would then have been wrong. All seven are wired now, each reads
the market **off the ledger row** and never off the request, and `MarketBalanceAuthority::balanceToJudge()` is the one
place that answers which balance a debit is judged against.

The half that survives the next person who copies a writer is the **census**: every file that writes
`wallet_transactions` or `loyalty_point_transactions` is named in an inventory, and a file that writes one of those
tables and is not in it — or is in it and does not ask `MarketBalanceAuthority` — fails. Five mutations were run: the
switch neutered in one writer fails that writer's case and only that one.

## 4. The money defect closed, and the one deliberately left

**Closed.** `add_fund_to_wallet_success` converted the payment into the default currency with `usdToDefaultCurrency()`
and the writer converted it straight back with `Convert::usd()`. Those cancel — `defaultCurrencyRate()` is the very
divisor `Convert::usd` uses, and is 1.0 while the store sells in one currency — so the pair's only effect was the FLOOR
inside `usdToDefaultCurrency()`, a cut to the number of decimals the operator chose to **show** amounts with. At
`decimal_point_settings` of 2 the floor is an identity, which is why it never showed; the admin field's minimum is 0,
and at 0 a customer charged 100.50 riyals was credited **100**. The rate is now applied on its own, the way the till
already applies it. Three new readings: the balance, the ledger row, and a bonus band that starts at 100.50, which the
payment reaching it had stopped reaching.

`amountInUsd: true` was tried first and is **not** the answer: it also settles the stored balance to two decimals,
which is right for a checkout debit of an exact minor-unit figure and wrong for a top-up, whose stored figure is
26.666667 of a unit for a 100 riyal payment under the correction of E-V2. `WhatAPaymentIsWorthTest` caught it — the
account read back 100.01 instead of 100 riyals — which is the test doing exactly what it was written for.

**Left, deliberately.** Under `multi_currency` a 100 riyal top-up still stores 100 and reads back as 375 riyals
(`Convert::usdPaymentModule`). That function is shared with every order payment on the platform and what a stored unit
is worth is open financial decision 1. It stays pinned by its own test, not fixed.

## 5. CI, which gives no signal at all right now

> **CORRECTED 2026-12-05 13:30 UTC, in the next batch's handoff and in `docs/gcc/MERGE-TO-MAIN-GATE.md`: this section is
> WRONG.** It read the QUEUE and concluded about the OUTCOMES. Runs do execute -- run `47466177886` started 04:07, finished
> 11:23 and **56 of its 58 jobs succeeded**, `Strict-mode tests, MariaDB 11.4.2` (7,279 tests / 30,923 assertions) among them.
> The queue is hours deep and effectively serial, and each push cancels the earlier run in its concurrency group, which is what
> made it look permanently stuck. Real MySQL 8 and MariaDB 11.4.2 evidence on the final SHA IS obtainable there and must be read
> before the merge. Everything below about the local gates still stands.


**16 runs queued, 0 in progress**, the oldest since 2026-12-04 22:43 UTC, while `githubstatus.com` reports Actions
operational and the queued jobs ask for plain `ubuntu-latest`. Nothing can get a verdict, on any head, whatever is
changed in the workflow — which also retires the earlier proposal to trim the engine matrix on draft pull requests: it
would not help. Only the account owner can see why (Settings → Billing, or Actions usage).

The three non-test gates were therefore run locally over the whole `main`..integration diff and all pass: `php -l` over
**5,316** files, `leak-guard.php` (nothing that looks like a secret or personal data added) and
`saudi-baseline-guard.sh` (no golden answer changed or deleted). The fourth, `Deployment overlay`, is red on nearly
every head and is **working as designed** — it measures the release against the commit the pilot server runs
(`698aa1e`, 2026-11-06) and reports the whole accumulated backlog identically for every pull request.

## 6. What the next session should pick up

1. The comprehensive gate on the **final fixed SHA**: the SQLite suite (~25.2k tests) and the MariaDB suite, neither
   re-run after the SHA is frozen. `docs/gcc/MERGE-TO-MAIN-GATE.md` holds steps 1 to 6 of the owner's nine and is
   waiting for step 7.
2. Then steps 8 and 9: the merge into `main` and reading it back. The integration branch is **1,163 commits ahead of
   `main` and 0 behind**, so the merge cannot conflict.
3. The remaining E-axis money criteria are **owner decisions**, not code: D15 to D19 and open financial decision 1.
   Axis M's 28 missing are production, staging, repository protection and CI capacity. Do not spend a round trying to
   code them.
