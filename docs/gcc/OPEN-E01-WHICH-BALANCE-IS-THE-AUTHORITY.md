# Open, and it is the owner's: which balance is the authority once a market has its own account (E-01)

Written 2026-12-01 in the code-completion phase, once, so that it is not re-asked after every batch.

**Round 12, 2026-12-01: the owner asked for the comparison with the impacts, the risks, the transition and the way back.** It is [`OPEN-E01-DECISION-BRIEF.md`](OPEN-E01-DECISION-BRIEF.md), beside this file: this one states the question and what is built, that one states what each of the three options costs to carry out and to undo. Neither chooses.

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

### What is NOT being done meanwhile

No session will choose between these, and nothing in `app/` has been changed on the strength of one. The dormant halves stay dormant: the
switches ship off, the Saudi platform reads and writes exactly the one balance it reads and writes today, and the mirror never fails a
write it was following.

**If the owner picks option 2**, the first task is not code: it is the backfill rehearsal on a disposable copy of the real database, which
needs the owner's separate authorisation under the charter. The code for the write path is a day's work once the rule is chosen; the proof
that no balance moved is the longer half.

## The two defects in the same axis that are also the owner's, and are already written up

Not re-asked here, only pointed at: the **double conversion** of E-371 (measured, loses money at a setting the admin field allows — open
financial decision 1) and **what a refund does to points that would go below zero** (refuse, clamp, or allow and report — E-326). Both are
pinned by tests that record today's behaviour without endorsing it.
