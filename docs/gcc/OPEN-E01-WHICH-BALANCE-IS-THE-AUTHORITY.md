# Which balance is the authority once a market has its own account (E-01) -- DECIDED 2026-12-05: option 2, built and dormant

Written 2026-12-01 in the code-completion phase, once, so that it is not re-asked after every batch.

**Round 12, 2026-12-01: the owner asked for the comparison with the impacts, the risks, the transition and the way back.** It is [`OPEN-E01-DECISION-BRIEF.md`](OPEN-E01-DECISION-BRIEF.md), beside this file: this one states the question and what is built, that one states what each of the three options costs to carry out and to undo. Neither chooses.

## DECIDED 2026-12-05 under the standing delegation: option 2, and the write slice is built

The owner's standing delegation says that where two technical options exist, the least risky and most reversible is chosen,
implemented, and recorded. **Option 2 is the choice**, and it is built as GCC-15 slice 4
(`App\Services\Wallet\MarketBalanceAuthority`, `gcc.storefronts.market_accounts.writes_for`, empty as it ships).

What the choice is, stated so it cannot be read as more than it is:

- a market listed for writes has every movement of its own **applied to its own account**, and the ledger row carries **that
  account's** balance, because a statement of that market is read against it;
- the balance a debit is **judged** against is that same account -- the money the movement is about to be taken from -- and the
  market is read off the **ledger row**, not off the request, because a gateway reports a top-up back in a request that serves no
  storefront;
- **the one `users` column goes on recording every movement exactly as it does today.** That is the half that makes the choice
  reversible: the backfill fills the accounts from that column and refuses to run until `wallet:reconcile` reports zero
  unexplained, so a market is listed only from a state where the column is already the total of the accounts; from there each
  movement is applied to one account and to the column, and the two stay equal. Turning `writes_for` off leaves a column that was
  never wrong, and every reader of it -- the admin wallet report, the apps, every query in the platform that has not been moved to
  `MarketBalanceReader` -- keeps the figure it has always read;
- the mirror (`MarketShadowWrite`) **stands down** for a listed market, because the writer applies the account itself and
  mirroring would apply the movement twice;
- two rules are enforced in code and not left to the configuration: a market must already **read** its own account before it may
  write to it, and the account must already be **open** -- a movement in a listed market with no open account is refused and
  NOTHING is written, because opening one inside the writer's transaction is this platform's one documented deadlock.

**What was considered and rejected**: freezing the column for a listed market (writing only the account). It is one line shorter
and it is option 3 in disguise -- every reader of `users.wallet_balance` that has not been moved would go stale the moment a
market was listed, and nothing would restore it. `test_the_one_column_stays_the_total_of_what_the_markets_hold` is the test that
pins the choice; a build that stops keeping the column fails seven cases.

**What is still the owner's, and is not a coding question**: listing a market. That needs the backfill rehearsed on a disposable
copy of the real database (separate authorisation under the charter), `wallet:reconcile` reporting zero unexplained for that
market, and the owner's word. Until then `writes_for` is empty and the platform reads and writes exactly the one balance it does
today.

Pinned by `tests/Feature/Wallet/MarketWritesToItsOwnAccountTest` -- 18 cases, the gateway's own no-storefront-served shape
included -- with six mutations proven to bite: reading the market off the request instead of the row, judging a debit against the
column instead of the account, and stopping the column being kept.

**All five writers of this money obey it, and a sixth cannot appear quietly.** This platform holds five copies of one wallet write
(`CustomerWalletWriter`, which six callers come through, and the four originals the panels, the repositories and the order
pipeline still use) and two of one points write. Wiring some of them would be worse than wiring none: a listed market's top-up
landing in its account through the seller API and only in the one column through the admin panel would put the two figures
permanently out of step, and the backfill's reconciliation is what would then be wrong. So
`tests/Feature/Wallet/EveryWalletWriterWritesToTheMarketsAccountTest` drives each of the five through the same case -- the
market's account credited, no other market touched, the one column kept, the row carrying that market's balance -- and refuses
a market with no open account from every one of them; the points pair has the same guard in
`MarketPointsStayInTheirMarketTest`. Each file is also named in an inventory that fails when a file writes one of these two
tables and is not in it, or is in it and does not ask `MarketBalanceAuthority`. All five mutations bite: neutering the switch in
any one writer fails that writer's case alone.

## What is already built, and is not the question

| | state |
|---|---|
| per-market accounts (`customer_market_wallet_accounts`, `customer_market_loyalty_accounts`) | built, expand-only, dormant |
| the backfill command that fills them from the `users` columns | built, refuses to run unless `wallet:reconcile` reports zero unexplained |
| the shadow writer: every movement written to the `users` column is also written to the market's account in the same transaction and the two compared | built, off by default, **a mirror and never an authority** |
| the read switch, per market (`gcc.storefronts.market_accounts.answers_for`) | built, empty; a listed market answers its own account's balance and a debit of that market is judged against it |
| per-market money and loyalty settings — top-up limits, earn rate, points per unit, minimum conversion (slice 5 of the plan) | built (`StorefrontCurrency::STOREFRONT_AMOUNTS`, `LOYALTY_SETTINGS`), empty, so every market runs the platform's programme until an operator gives it its own |
| the dormant sharing key of E-02 | built, read by nothing |

So five of the six later slices the plan named (`docs/gcc/GCC-15-MARKET-ACCOUNTS.md`) exist.

## The question the plan never answered

**The plan stops at the read switch.** It names no slice in which a market's account becomes the authority for a WRITE, and that is the
one thing the following criteria wait on: E-26 (a gateway top-up of entity X credits only X's wallet), E-46 and E-47 (points earned and
converted per market), E-352 and E-350 (a reward credited to the market's wallet, one reward one amount), E-413 (the credit goes to the
market where it was made). Each is MISSING for the same reason and none of them is a coding question until this is decided:

**While `users.wallet_balance` is the authority and the accounts are mirrors, a credit cannot "go to one market's wallet only" — it goes to
the one balance, and the mirror records which market it named.** Making the account the authority means the platform has two sources of
truth during the move, and what to do with the legacy column is a financial decision, not a technical one.

### Three options, with what each costs

1. **The column stays the authority; the accounts stay a record of which market each movement named.** Nothing more is built. The six
   criteria above are then not achievable as written and should be rewritten to say what the platform really offers: one balance per
   customer, attributed per market. Cost: no migration, no risk; the six criteria are closed by correcting their wording, not by code.
2. **The account becomes the authority market by market (a `writes_for` list beside `answers_for`).** A movement of a listed market is
   written to that market's account first and the `users` column is kept as the SUM of the accounts, so every existing reader keeps
   working. Cost: the sum has to be maintained inside the same transaction as the movement (one more locked write per movement), the
   backfill must have been rehearsed on a copy of real data, and a market that is listed before its accounts are filled reads as a
   customer with nothing. This is the shape the existing switches were built for and the one this code would follow.
3. **The accounts become the only authority and the column is retired.** Cost: every reader of `users.wallet_balance` in the platform and
   in both apps changes, the column's retirement is irreversible once the first market diverges, and no rollback restores it without the
   rehearsed copy. Not recommended while anything still reads the column.

### What was NOT being done while this was open, kept for the record

Until 2026-12-05 no session chose between these and nothing in `app/` was changed on the strength of one. That is no longer the state:
option 2 is taken and built, as the section at the top of this file records. What has not changed is the behaviour of the platform --
`writes_for` is empty, so the switches ship off, the Saudi platform reads and writes exactly the one balance it reads and writes today,
and the mirror never fails a write it was following.

**The first task of listing a market is still not code**: it is the backfill rehearsal on a disposable copy of the real database, which
needs the owner's separate authorisation under the charter. The code for the write path is written; the proof that no balance moved is the
longer half and is still ahead.

## The two defects in the same axis that are also the owner's, and are already written up

Not re-asked here, only pointed at: the **double conversion** of E-371 (measured, loses money at a setting the admin field allows — open
financial decision 1) and **what a refund does to points that would go below zero** (refuse, clamp, or allow and report — E-326). Both are
pinned by tests that record today's behaviour without endorsing it.
