# E-01 decision brief — which balance is the authority

Written 2026-12-01, round 12, at the owner's request: **a short decision comparison with the impacts, the risks, the
transition plan and the way back for each option.** It chooses nothing. The question itself, and what is already
built, are in [`OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md`](OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md); this file
is the part that was missing from it — what each option costs to carry out and to undo.

## The question in one line

A customer has one `users.wallet_balance` and one `users.loyalty_point`. Per-market accounts exist beside them
(`customer_market_wallet_accounts`, `customer_market_loyalty_accounts`), are filled by a backfill command, and are
written as a **mirror** of every ledger movement. Reads can already be switched over one market at a time
(`gcc.storefronts.market_accounts.answers_for`, empty as it ships). **No slice was ever named in which a market's
account becomes the authority for a WRITE**, and six MISSING criteria wait on exactly that.

## What is in the tree today, measured

| | figure |
|---|---|
| files in `app/`, `Modules/` and the views that name `wallet_balance` | 33 |
| the same for `loyalty_point` | 58 |
| places that actually MOVE `users.wallet_balance` | 5 |
| customer app (`lavkooapp`) files naming a wallet balance | 4 |
| seller app (`lavkooappseller`) files naming a wallet balance | 4 |
| markets listed in `answers_for` | 0 |
| markets whose accounts have been filled on real data | 0 (the backfill has never run outside tests) |

The asymmetry between 33 **readers** and 5 **writers** is the whole shape of the decision: changing who the
authority is for a write touches five places; changing who the authority is for a read touches dozens, in three
repositories, two of them shipped to app stores.

## The three options side by side

| | 1. the column stays the authority | 2. account becomes the authority, market by market | 3. accounts are the only authority |
|---|---|---|---|
| **what changes in code** | nothing | a `writes_for` list beside `answers_for`; the 5 writers write the listed market's account first and keep the column as the SUM | every reader of the two columns in 3 repositories; the columns are dropped |
| **the six MISSING criteria** | not achievable as written; they are closed by correcting their wording to what the platform offers (one balance per customer, attributed per market) | achievable, one market at a time, as each market is listed | achievable |
| **two sources of truth during the move** | never | yes, deliberately and reversibly, per market | yes, until the last reader is moved |
| **needs the backfill on real data** | no | **yes, rehearsed first** — separate owner authorisation under the charter | yes |
| **app releases needed** | none | none (the column keeps answering, so old app versions keep working) | both apps, and old versions break |
| **cost of being wrong** | the criteria stay open and the wording changes | one market's balances have to be re-summed from its ledger; the column is still there to fall back to | the column is gone; nothing restores it but a backup |
| **reversible** | n/a | **yes, by removing the market from the list** | **no, once the first market diverges** |

## Risks, named

**Option 1 — the column stays.** No technical risk. The risk is a commercial and legal one and it is the owner's to
weigh: six markets share one balance, so a customer's Kuwaiti money and Saudi money are one number held by whichever
legal entity the record says, and the per-market accounts remain a classification of movements rather than a
separate liability per company. Anything a regulator or an auditor asks about money held per legal entity is
answered from the ledger attribution, not from a balance.

**Option 2 — market by market.** Four risks, each with something already built against it:

1. *A market listed before its accounts are filled reads as a customer with nothing.* Guarded by order of
   operations only: the backfill must run, and reconcile, before the market is listed. Nothing in the code enforces
   that ordering today — **that is the one guard this option would have to add before it is used.**
2. *The column and the accounts drift.* The mirror already compares the two on every movement and reports divergence
   (`MarketShadowWrite`). Keeping the column as the SUM of the accounts means one more locked write inside the same
   transaction as the movement, which is where a deadlock would show up first; the invoice-series deadlock of round
   11 is the precedent for taking that seriously on a real engine rather than on SQLite.
3. *The backfill is run on live data without a rehearsal.* The command already refuses to write unless the balances
   reconcile against their ledgers with nothing unexplained, refuses without `--write`, and is safe to run twice (a
   customer who already has an account is left alone). It does not, and cannot, refuse to be pointed at production:
   that is the charter's job and the owner's authorisation.
4. *A market is switched over while its wallet is closed.* A market trading in its own currency has its wallet
   CLOSED today (GCC-05 slice 5b), so the first market listed for writes must be one whose wallet is open or the
   switch proves nothing. This interaction is the reason E-02's conversion criterion is blocked twice over.

**Option 3 — accounts only.** The risk is the one the table states: irreversibility. It also forces both app
releases and breaks every app version already installed, which collides with the seller-app version gate that is
itself still unverified against the live published minimum.

## ANSWERED 2026-12-19 — option 2, and where the plan below has got to

**The owner chose option 2** (decision 1 of the closure report, recorded in [`DECISIONS.md`](DECISIONS.md)), and **explicitly did not
authorise the backfill on real data**. Measured against the plan below on 2026-12-20:

| step | state |
|---|---|
| 1. owner authorises a structure-and-data copy of the real database | **GIVEN, 2026-12-20** («أصرّح بنسخة البيانات», recorded in [`DECISIONS.md`](DECISIONS.md)). The approval of option 2 had explicitly withheld it; it is now the owner's word, and [`E01-REHEARSAL-RUNBOOK.md`](E01-REHEARSAL-RUNBOOK.md) is the rehearsal written out for an operator with a shell. **A session cannot take the copy**: no route to a production host, no credential it should hold, and real financial records must not land in an ephemeral container |
| 2. `wallet:reconcile` and `orders:reconcile` on the copy | **authorised, not yet run.** Read-only; must return zero unexplained or this stops |
| 3. `wallet:backfill-market-accounts --market=SA` on the copy | **authorised, not yet run.** Dry first, then `--write`; the command refuses to write unless the reconciler reports zero unexplained, running that proof itself |
| 4. **add the write guard** option 2 needs and does not have | **DONE, and it was already done when this brief was being read as current.** `app/Services/Wallet/MarketBalanceAuthority.php` is the authority, and it enforces all three rules of `writes_for` in code rather than trusting the configuration — a market reads its own account before it writes to it, its accounts are proven (`wallet:prove-market-accounts`, 2026-12-23: until then a market nobody had filled could be listed), and the mirror stands down for a listed market. Driven by `MarketWritesToItsOwnAccountTest`, `EveryWalletWriterWritesToTheMarketsAccountTest`, `ProvingTheAccountsOfACountryTest` and `MarketPointsStayInTheirMarketTest`. Shipped OFF: `writes_for` is empty |
| 5. switch reads for one market on the copy | **authorised, not yet run.** The figures must be the same as before the switch |
| 6. switch writes for the same market on the copy, on MySQL 8 and MariaDB | **authorised, not yet run.** (The behaviour is driven on both engines in CI, but on a world the tests build, which is not the same thing as a copy of real data) |
| 7. the first real market, as a separate owner decision | not started, and **Saudi Arabia is switched over last, or never** |

**The one step a session could take was step 4, and it is taken.** Everything else was behind step 1, which was an authorisation and not
a task — **and the owner gave it on 2026-12-20**. So what the six criteria wait on is no longer permission but the rehearsal's REPORT; see
[`OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md`](OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md) for the row-by-row table and
[`E01-REHEARSAL-RUNBOOK.md`](E01-REHEARSAL-RUNBOOK.md) for what an operator runs. **Neither choosing option 2 nor authorising the copy
moved a mark**, and saying otherwise would be the arithmetic this programme refuses.

---

## Transition plan for option 2, in the order it would have to happen

Each step is a gate: it either produces the evidence named or the next step does not start.

1. **Owner authorises a structure-and-data copy of the real database** (this is P0-C, still blocked, and the same
   authorisation several MISSING rows wait on). Nothing before this step touches real data.
2. `wallet:reconcile` on the copy. Expected outcome: **zero unexplained differences**, or a written explanation per
   customer id in the `--explained` file. A copy that does not reconcile stops here.
3. `wallet:backfill-market-accounts --market=SA` on the copy, without `--write` first, then with it. Expected
   outcome: the accounts hold what the columns hold, sum for sum.
4. **Add the write guard** option 2 needs and does not have: a market may not be listed in `writes_for` unless its
   accounts have been filled and the reconciler reports zero for it. Shipped off, tested, and proven to refuse.
5. Switch **reads** for one market (`answers_for`) on the copy and read the wallet, loyalty, checkout and POS
   surfaces. Expected outcome: the same figures as before the switch, for that market.
6. Switch **writes** for the same one market (`writes_for`) on the copy. Expected outcome: a credit, a debit, a
   refund, a points conversion and a POS sale each move the account AND leave the column equal to the sum of the
   accounts, inside one transaction, measured on MySQL 8 and MariaDB — not on SQLite, where the locks are no-ops.
7. Only then, and as a separate owner decision, the first real market — which should be a market with no money in it
   rather than Saudi Arabia. **Saudi Arabia is switched over last, or never.**

## The way back, per step

| after step | how it is undone | what is lost |
|---|---|---|
| 1–3 (copy only) | delete the copy | nothing |
| 4 (guard added, off) | the switch stays off | nothing |
| 5 (reads switched) | remove the market from `answers_for` | nothing: no money moved, and the column was never stopped |
| 6 (writes switched, on a copy) | remove the market from `writes_for`; re-sum its account from its ledger | nothing real |
| 7 (writes switched, real market) | remove the market from `writes_for`. The column kept the sum throughout, so it is still the authority the moment the list is empty. The account rows stay and become a record again | nothing, PROVIDED the column was kept as the sum — which is why that is in the design and not an optimisation to drop later |

The single property that makes every row of that table true is **the column is maintained as the sum of the accounts
for as long as any market is listed**. If that is ever dropped for performance, option 2 becomes option 3 and the
last row of the table stops being true.

## What is NOT in this brief, deliberately

- **No recommendation.** Three sessions have now declined to choose, and this one does too.
- **No change to `app/`.** Nothing has been built on the strength of any option; the switches ship off and the Saudi
  platform reads and writes the one balance exactly as it does today.
- **The two sibling financial defects** stay where they are and are not re-asked: the double conversion of E-371
  (measured, loses money at a setting the admin form allows — open financial decision 1) and what a refund does to
  points that would go below zero (refuse, clamp, or allow and report — E-326). Both are pinned by tests that record
  today's behaviour without endorsing it. (2026-12-22: the double conversion is answered by financial decision 12.)

## What unblocks what

Answering this question unblocks, and nothing else does: E-26, E-46, E-47, E-350, E-352, E-413. Option 1 closes them
by rewording; option 2 closes them market by market after step 7; option 3 closes them and breaks both apps.
