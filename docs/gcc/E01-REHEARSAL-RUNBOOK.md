# E-01 — the rehearsal runbook, for an operator with a shell

**The owner authorised the structure-and-data copy on 2026-12-20** («أصرّح بنسخة البيانات»), which is **step 1** of the
transition plan in [`OPEN-E01-DECISION-BRIEF.md`](OPEN-E01-DECISION-BRIEF.md). This file is what that authorisation
makes possible, written so a person with a shell can carry it out without re-deriving any of it.

**What it authorises:** taking a structure-and-data copy of the real database, and running the reconciliation, the
backfill rehearsal and the two switches **on that copy**. Steps 1, 2, 3, 5 and 6. Step 4 is already done in code.

**What it does NOT authorise, and this is unchanged:** step 7 — listing a real market in `writes_for` so real balances
move. That is a separate owner decision, it comes after this rehearsal reports, and **Saudi Arabia is switched over
last, or never**. Nothing in this runbook writes to the real database, and no step here changes a customer's balance.

## Before anything: which checkout this is run from

**Use a checkout that holds this paragraph, never an older one.** Until 2026-12-22 `wallet:backfill-market-accounts` checked the database
that `--connection=` named and then wrote through the application's own connection, so on a host whose application was still pointed
somewhere else, a run "on the copy" would have checked the copy and filled the other database. The command now does everything on the one
database it was given, and with `--write` it refuses unless `--expect-database=` names that very database, asked of the server itself. It was
found by reading, before any rehearsal was run: no run of it on real data is recorded anywhere in this repository.

## 0. Why a session cannot do this, and who must

**This cloud session cannot take the copy, and should not be given the means to.** Three reasons, each sufficient:

1. **No route.** The session's network allows GitHub, package registries and a handful of named hosts. No production
   database host is reachable from it, and widening that allowlist to reach one is not a thing to do for a rehearsal.
2. **No credentials, and asking for them would be the wrong move.** A production database password handed to a session
   is a credential that then exists in one more place than it did.
3. **Real customer financial data must not land in a session container.** The container is ephemeral, it is not a
   controlled environment for personal and financial records, and a copy taken into it would be an export of production
   data in all but name — which the charter forbids without its own approval, separately from this one.

So: **an operator runs sections 1 to 6 below on infrastructure you control.** They report the figures back here, and
this track does the rest — reading the reports, moving the marks that the evidence then supports, and saying which it
does not. Nothing below needs a session.

## 1. The copy

- **Structure and data, from a backup or a replica — not from the live primary under load.**
- Restore it onto a host that is **not** the production host, with its own credentials, reachable by nobody who does not
  need it, and **scheduled for deletion**: this is a disposable copy and its value is that it can be thrown away.
- **Point the application of that host at the copy, and at nothing else**: `DB_*` in its `.env` is the copy, and no line of that file names
  the real database. Every command below also takes `--connection=` (another connection of the same application, when you have named one)
  and **`--expect-database=`**: the second one refuses to run unless the connected database has exactly the name you give, which is the
  guard against running any of this against production by a tired mistake. **Use it on every command.** The one that writes will not run
  without it.
- `APP_ENV` on that host should not be `production`. If it is, each command needs its own
  `--allow-production-read-only` / `--allow-production` flag, which is a flag you should have to think about.

**Do not run a bare `php artisan migrate` on it** and do not run it empty: the copy is production's schema already, and a bare run would apply
every migration the server has not had. The one migration this rehearsal needs is run by its name in section 3.

## 1b. Make the copy harmless before the application starts on it

A restored database arms whatever production had armed: its mail, its push keys, its payment gateways and its message provider are rows of the
database, not lines of `.env`, and sections 5 and 6 below move money for real customers of the copy. So, before the first page is opened or
the first queue worker or cron line starts:

```
php artisan fulfillment:sanitization-plan --connection=<copy> --expect-database=<copy_db_name> > sanitize.sql
```

It prints statements and runs none. Read them, run them on the copy as its database administrator, and then prove it:

```
php artisan fulfillment:outbound-audit --connection=<copy> --expect-database=<copy_db_name> --production-host=<the shop's host name>
```

**What must come back: no failure.** It reads the host's own environment as well as the database, so expect it to ask for `APP_DEBUG=false`,
`MAIL_DRIVER=log`, `DEVELOPMENT_ENVIRONMENT=true` and no cloud or gateway credential in that `.env`. The plan replaces names, addresses and telephone numbers and empties queued jobs, tokens and gateway keys.
It changes no wallet, no points and no ledger row, so the figures below are still production's.

## 2. Reconcile the copy — read-only, and the gate for everything after

```
php artisan wallet:reconcile --ledger=both --connection=<copy> --expect-database=<copy_db_name> --list-unexplained=50
```

It reads and writes nothing. It proves stored balances equal the ledger rows behind them, classes every difference
A to F, and matches wallet debits to the orders they paid.

**What must come back: zero unexplained.** If it is not zero, this stops here and the differences are settled first —
that is what the classes are for. A difference an operator has investigated and can explain with evidence goes in a
file, one user id a line, passed as `--explained=<file>`; **an id put in that file without evidence is the one way this
whole rehearsal can lie to you.**

Keep the report. It is the evidence the next step refuses to run without.

## 3. Backfill one market's accounts, dry first

**The accounts have to exist first.** Their tables are created by one migration that production has not had, unless you know otherwise
(`SELECT migration FROM migrations WHERE migration LIKE '2026_12_05_120000%';` answers it). On the copy only, read its SQL and then run it:

```
php artisan migrate --database=<copy> --path=database/migrations/2026_12_05_120000_create_customer_market_balance_accounts.php --pretend
php artisan migrate --database=<copy> --path=database/migrations/2026_12_05_120000_create_customer_market_balance_accounts.php
```

It creates two empty tables and one empty column on each ledger, and moves no balance.

**And three switches have to be on, on the copy's host only**, or the command says which one is off and stops:

```
GCC_STOREFRONTS_ENABLED=true
GCC_STOREFRONT_CURRENCY=true
GCC_MARKET_ACCOUNTS=true
```

Then:

```
php artisan wallet:backfill-market-accounts --market=SA --ledger=both --connection=<copy> --expect-database=<copy_db_name>
php artisan wallet:backfill-market-accounts --market=SA --ledger=both --connection=<copy> --expect-database=<copy_db_name> --write
```

The first has no `--write` and therefore writes nothing: it says what it would do. The second does it.

**The command refuses to write unless the balances reconcile with nothing unexplained** — it runs the same proof as
section 2 itself, so it cannot be talked past. If it refuses, read what it says: it names which of its three
conditions failed.

**What must come back: the accounts hold what the columns hold, sum for sum**, and `refused` is 0. A non-zero `refused`
is named by reason in the report; nothing partial has been left behind, because each refusal leaves its own account
untouched.

## 4. The write guard — already done, nothing to run

`app/Services/Wallet/MarketBalanceAuthority` enforces, in code rather than in configuration, that a market reads its own
account before it writes to it, that the account must already be open or the movement is REFUSED and logged, and that
the mirror stands down for a listed market. Driven by `MarketWritesToItsOwnAccountTest`,
`EveryWalletWriterWritesToTheMarketsAccountTest` and `MarketPointsStayInTheirMarketTest`. It ships off.

## 5. Switch READS for one market, on the copy

With the three switches of section 3 still on, on the copy's host only, list the one market in
`gcc.storefronts.market_accounts.answers_for` in `config/gcc.php`, for example `['SA']`.

Then read the wallet, the loyalty, the checkout and the point-of-sale surfaces for a customer of that market.

**What must come back: the same figures as before the switch**, for that market. Nothing has moved — the column is
still written and is still the sum — so a difference here is a reading bug and not a migration.

**The way back:** take the market out of `answers_for`. Nothing was written, so nothing is lost.

## 6. Switch WRITES for the same market, on the copy

List the same market in `writes_for` as well. **Rule 1 means a market not in `answers_for` is ignored here**, so the
order cannot be got wrong by configuration alone.

**Not before section 1b has come back clean**: these are real writes for customers of the copy, and each of them sends what production would
send. Then drive, for a customer of that market: a credit, a debit, a refund, a points conversion and a point-of-sale sale.

**What must come back, per movement:** the account moved, AND the `users` column still equals the sum of the accounts,
**inside one transaction**.

**Measure it on MySQL 8 and on MariaDB — not on SQLite**, where the row locks are no-ops and a test that passes proves
nothing about concurrency.

**The way back:** take the market out of `writes_for` and re-sum its account from its ledger. Nothing real moved.

## 7. Report back

Send, for each of sections 2, 3, 5 and 6: the command as run, the figures it printed, and the engine. **Send them privately**: the three
repositories are public, and a total of customers' balances is not a thing to put in an issue, a pull request or a tracker. What goes into
the tracker is that the rehearsal ran, on which commit and engine, on which day, and whether it passed.

**What waits on that report is step 7 and nothing else.** A mark in the tracker does not: by the rule of 2026-11-22
([`DECISIONS.md`](DECISIONS.md)) a behaviour that ships switched off is proved by its own test at a named commit, so a criterion of E-01 that
is still CODED or MISSING is so because a piece of code or a test is missing, and its own row says which.

## What stays forbidden until you say otherwise

- **Step 7**: listing a real market in `writes_for` on the real database. A separate decision, after this report.
- Saudi Arabia going first. It goes last, or never.
- Dropping the rule that **the column is maintained as the sum of the accounts for as long as any market is listed**.
  That one property is what makes every row of the brief's way-back table true; drop it for performance and option 2
  becomes option 3, which was not approved.
