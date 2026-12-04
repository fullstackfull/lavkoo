# The schema baseline is not in this repository, and that is what "one running pair" is waiting for

**What this is.** A measurement, with the script that produces it, of one fact that has shaped thirteen rounds of this programme
without being written down anywhere: **this repository cannot build the schema its own application reads.** Re-run it rather than
believe it:

```
php docs/gcc/audits/2026-12-04-the-schema-baseline-is-not-in-the-repository/measure.php
```

## The measurement, 2026-12-04

| | |
|---|---|
| migration files | **427** |
| distinct tables those migrations `Schema::create` | **146** |
| tables the application names by hand (`DB::table('x')`, `protected $table = 'x'`) | **166** |
| of those, created by **no** migration | **70** |
| `installation/backup/database.sql`, which `CLAUDE.md` says to import before migrating | **absent from the working tree, and from every ref this repository has ever held** |

The 70 are not peripheral. They include every table without which there is no application at all:

| table | a migration creates it? |
|---|---|
| `users` | no |
| `products` | no |
| `orders` | no |
| `order_details` | no |
| `currencies` | no |
| `shops` | no |
| `sellers` | no |
| `admins` | no |
| `business_settings` | no |

`migrations`, the framework's own ledger, is excluded: the migrator creates it.

## What follows from it, and what does not

**It does not mean the application cannot boot.** `AppServiceProvider` guards its settings read with
`Schema::hasTable('business_settings')` (`app/Providers/AppServiceProvider.php:193`), so an application whose database lacks it
starts and simply has no settings. That guard is why the feature suites work at all.

**It does mean no clean environment can serve this application from the repository alone.** `CLAUDE.md`'s rule — *"Never run
`php artisan migrate` on an empty database. Import `installation/backup/database.sql` first, then migrate"* — names the artefact
that holds the missing 70, and that artefact is in no ref. So the two ways to a running server are: the owner supplies the
baseline, or a world is built table by table in code.

**Thirteen rounds took the second way, and that is what the `tests/Support/Builds*` traits are.** Every feature test creates the
few tables it needs, seeds them, and boots the whole application against them. That is not a workaround anybody chose for its own
sake; it is the only way to drive a route in this repository, and it is why there are dozens of those traits.

## The two criteria this is the dependency of

`CODED` rows whose residual is, in their own words, that the halves were never driven **against each other on one running pair**:

- **`b:73`** — *"The customer app shows the chosen storefront's currency with that currency's decimals."* Both halves are built
  and each is tested alone; the card says *"the two halves have not been driven against each other end to end in this round."*
- **`b:211`** — *"The seller app lets a seller choose a market and sends it with product requests that reach api/v3."* The server
  half is driven through the real route with a real bearer token by `SellerAppMarketChoiceTest` (8 cases) and the app half by
  `test/market_selector/`; the card says *"the two halves have not been proved against each other on one running pair."*

Twenty-eight tracker lines use the phrase "end to end" or "running pair". They were read one by one rather than counted: most are
`MET` rows where it appears incidentally, and of the `CODED` ones, `d:142` waits on E-01 and the summary PDFs, `e:390` on a
swallowed commission failure, `m:777` on the Zender gateway decision, `m:960` on the overlay's by-design refusals, and `e:71` on
its own wording. **Only `b:73` and `b:211` are waiting on the pair.** A grep count is not a census until it has been asked what
encloses each hit.

## What a pair would take, now that the obstacle is named

Nothing here is blocked on a decision; it is bounded work nobody has done:

1. A world built by the existing traits **persistently** — they use `Schema::create` (DDL, which MySQL and MariaDB do not roll
   back) while `SellerAppMarketChoiceTest` wraps its rows in `DatabaseTransactions`, so the tables already survive a run and only
   the rows do not.
2. `php artisan serve` against that database, with the storefront switches given to the served process rather than set by
   `config()` inside a test, which is where they are set today (`BuildsSellerMarketWorld::switchStorefrontsOn()`).
3. The app's own client pointed at it. `DioClient` takes its base URL and its storefront switch as constructor parameters
   (`lib/data/datasource/remote/dio/dio_client.dart`), so a Dart test can build a real one against `127.0.0.1` and exercise
   `StorefrontInterceptor` rather than a hand-written stand-in. **`AppConstants.baseUrl` is `https://lavkoo.com`, the production
   host, and no test may be pointed at it.**

**Or the owner supplies the baseline**, which is already in front of them as register item 3 — *an authorised structure-only copy
of the Saudi schema (P0-C)* — listed there as unblocking five `MISSING` criteria. This audit adds that the same artefact is what
`b:73` and `b:211` are waiting for, and that it is also what any clean environment needs before it can serve this application at
all. Structure-only and data-free is enough for every use named here.

## What was not done

No server was stood up and no database was built for this note. Nothing was imported, and no production database was read: the
measurement is over the repository's own files. A throwaway local database was created and dropped for unrelated test runs the
same day; it held no production data.
