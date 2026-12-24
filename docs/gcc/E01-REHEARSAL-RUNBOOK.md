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
every migration the server has not had. The migrations of this programme are rehearsed one by one in section 1c, by the command written for it.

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

## 1c. Rehearse the migrations, one by one

First compared, then written:

```
php artisan gcc:migrations:rehearse --connection=<copy> --expect-database=<copy_db_name>
php artisan gcc:migrations:rehearse --connection=<copy> --expect-database=<copy_db_name> --write --report=<a file outside the web root>
```

The first writes nothing. It compares the copy with every table and column that the pending migrations of this programme rely on, names what is missing and
exits 1: a real table that is not what the code was written over stops the rehearsal here, before anything is changed. The second makes the same comparison and
then, for each pending migration, applies it, takes it back and applies it again, and says how long each took. It refuses in production and has no option for it.

**What must come back: no failure from the first, and every migration passed from the second.** Afterwards the copy holds all of them, so the `migrate` lines of
sections 3 and 3b answer that there is nothing to migrate. **To rehearse section 3 the way the real day goes, take a fresh copy, or restore this one**, and leave this
section out of it.

For each migration that passed, one line goes into `database/data/migrations/rehearsals.json`: its name, the commit, the engine with its version, the date and
"passed". No figure of the shop goes there. With `GCC_MIGRATIONS_ONLY_REHEARSED` on, the panel and the release package refuse a migration that has no such line.

**The tests over the real tables need the structure alone**, without one row: `scripts/deploy/export-structure.sh` writes it, and
`docs/gcc/tools/run-packs-over-a-structure.sh` runs the Saudi golden answers and the pilot server's tests over it. Taking that file from the live server is a step the
owner approves first; from this copy it is not.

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

**Then the orders, their payments and their refunds, the same way:**

```
php artisan orders:reconcile --connection=<copy> --expect-database=<copy_db_name> --list-unexplained=50
```

It writes nothing either. It reads every order, not a sample: its total against its lines, tax, delivery and discounts; a paid order against the
payment that was captured for it; what is still due; a delivered order against the row its delivery settled; and every refund against its order
and the way it was paid. It reads the other way too: a line or a settlement whose order is not there is a difference. It answers per market and
per currency, compares each amount in the smallest unit of its own currency, and never adds two currencies.

**What must come back: every line of class E at zero**, which is what exit code 0 means. Each line of class E is one kind of difference, by its
name, with how many rows have it. Class C is rounding that the platform's own arithmetic leaves: it is counted by itself and does not stop you,
and it has not been explained to you either. Class B is what the command cannot judge, and `php artisan help orders:reconcile` says why for each:
read it before you call the report clean. `--explained=<file>` takes the ids of orders here, or of a payment that no order
carries, and the warning above about evidence is the same warning.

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

## 3b. Name the market of the rows sold before there were six

Every order, payment, wallet row and point written before the platform had markets names none, and an empty market means "nobody has said". This
fills it: in batches, each written down in a journal with the rows it wrote and a fingerprint of them before and after. It moves no money and
changes no amount.

**After section 3 and not before**: the column of the two ledgers comes from the migration of that section. The other four migrations are these,
on the copy only, each with its SQL read first (`--pretend`):

```
php artisan migrate --database=<copy> --path=database/migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php
php artisan migrate --database=<copy> --path=database/migrations/2027_02_07_100000_create_storefront_backfill_journal_table.php
php artisan migrate --database=<copy> --path=database/migrations/2027_03_09_110000_add_storefront_country_to_payment_requests_table.php
php artisan migrate --database=<copy> --path=database/migrations/2027_03_09_110100_let_the_storefront_backfill_journal_name_its_rows.php
```

They add columns that are empty and one empty table. **The one on the payments touches a large table: write down how long it took**, because that is
the figure the real day needs.

Then dry, then written, then checked:

```
php artisan gcc:storefront:backfill-saudi --connection=<copy> --expect-database=<copy_db_name>
php artisan gcc:storefront:backfill-saudi --connection=<copy> --expect-database=<copy_db_name> --apply
php artisan gcc:storefront:backfill-saudi --connection=<copy> --expect-database=<copy_db_name> --verify
```

The first writes nothing and says how many rows it would give to which market. **Read that line before the second one**: a payment that recorded its
own market, or whose order has one, is given that market and not Saudi Arabia; an order a marketplace sold is given the market of its account; and
a marketplace order whose account does not say which is **left alone and counted**, for a person to answer.

**What must come back:**

- the second prints the same figures as the first, under "written";
- the third says that every batch agrees with its fingerprint, and exits 0;
- the second **run again** writes 0 rows;
- **section 2 run again, both commands, still finds nothing unexplained.** With the switches of section 3 on, the wallet report now also holds
  each market's accounts against the rows that name that market, customer by customer: that comparison fails after section 3 alone, because
  until this section is done no row names one. A customer with rows in several markets is compared in each, and one more line of that report asks
  whether their one balance still records every movement of theirs: a market that is not switched over is judged by it, so that line has to pass too.

`--expect-database` refuses another database for every one of these commands, the dry ones and the check included. The check above writes nothing;
with `--apply` it also marks in the journal the batches that agreed, and then it needs what every write needs.

**The way back**, dry and then written:

```
php artisan gcc:storefront:backfill-saudi --undo --connection=<copy> --expect-database=<copy_db_name>
php artisan gcc:storefront:backfill-saudi --undo --connection=<copy> --expect-database=<copy_db_name> --apply
```

It empties the market of the rows this run wrote and still hold what it gave them, and of no other: a row written since, and a row somebody has
corrected since, are kept and counted. A row that a later run wrote is that run's: taking the earlier one back keeps it. Each run is checked by its
own name, so give `--verify` the `--run` of each. **Drive it once on the copy, and then fill again under a new name, `--run=second`**: a run that was taken back
cannot be written again under its own name, because the journal of the first one stays as it was. A migration cannot be rolled back while the rows
still hold a market, so the way back is always this command first.

Report it as section 7 asks for the others, how long each of the two writes took included.

## 4. The write guard — already done, nothing to run

`app/Services/Wallet/MarketBalanceAuthority` enforces, in code rather than in configuration, that a market reads its own
account before it writes to it, that its accounts are proven (section 5b), that a credit opens the account of a customer who has
none there and a debit never does, and that the mirror stands down for a listed market. Driven by `MarketWritesToItsOwnAccountTest`,
`EveryWalletWriterWritesToTheMarketsAccountTest` and `MarketPointsStayInTheirMarketTest`. It ships off.

## 5. Switch READS for one market, on the copy

With the three switches of section 3 still on, on the copy's host only, list the one market in
`gcc.storefronts.market_accounts.answers_for` in `config/gcc.php`, for example `['SA']`.

Then read the wallet, the loyalty, the checkout and the point-of-sale surfaces for a customer of that market.

**What must come back: the same figures as before the switch**, for that market. Nothing has moved — the column is
still written and is still the sum — so a difference here is a reading bug and not a migration.

**The way back:** take the market out of `answers_for`. Nothing was written, so nothing is lost. If the market also stands in
`writes_for`, take it out of both together, unless `GCC_MARKET_WALLETS_SHADOW` is on: with the mirror on, `writes_for` may be emptied first.

## 5b. Prove the accounts of that market, on the copy

```bash
php artisan wallet:prove-market-accounts SA --write --expect-database=<the copy's name>
```

Without `--write` it only compares. It records the proof only when no customer's account differs from what the market's ledger moved, and a
difference somebody has explained is a difference still. Without it section 6 changes nothing: the market goes on writing to the one balance and the
log names this command. **The proof ends by itself with the first movement of the market that does not reach its account.** So keep
`GCC_MARKET_WALLETS_SHADOW` on between this command and section 6. A market that has sold nothing yet has nothing to fill: prove it BEFORE its first sale.

## 6. Switch WRITES for the same market, on the copy

List the same market in `writes_for` as well. **Rule 1 means a market not in `answers_for` is ignored here**, so the
order cannot be got wrong by configuration alone.

**Not before section 1b has come back clean**: these are real writes for customers of the copy, and each of them sends what production would
send. Then drive, for a customer of that market: a credit, a debit, a refund, a points conversion and a point-of-sale sale.

**What must come back, per movement:** the account moved, AND the `users` column still equals the sum of the accounts,
**inside one transaction**. What the other markets show and let the customer spend has not moved.

**Measure it on MySQL 8 and on MariaDB — not on SQLite**, where the row locks are no-ops and a test that passes proves
nothing about concurrency.

**The way back:** take the market out of `writes_for`. The one balance was kept as the sum all along, so what a customer sees and can spend does
not change. With the mirror on, the market's account keeps following. With the mirror off, take it out of `answers_for` at the same time, and
before the market is listed again its accounts have to be filled and proven again (section 5b).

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
