# Seller Home's top-products card had never produced a row, on any engine

**Status: FIXED on `gcc/r7-seller-isolation`, under the standing development delegation of 2026-11-12. Not merged to
`main`, not released.** Measured first on both engines, then fixed, then measured again.

## What was wrong

`HomeMetrics::topProducts()` joined `products` onto the line query `Revenue::lines()` builds, and that query filters
`created_at`, `delivery_status` and `seller_id` **unqualified**. `products` carries a `created_at` of its own, so the
predicate became ambiguous the moment the table was joined and the statement failed before returning anything:

    SQLite           ambiguous column name: created_at
    MySQL / MariaDB  1052 Column 'created_at' in WHERE is ambiguous

Both measured, by running it. This is one of the few findings in this project that SQLite does **not** hide — it
fails identically everywhere, which is why "it has never worked" can be said flatly rather than per engine.

## Why nobody reported it

`Seller\HomeController:46` wraps each metric in `safely()`, which returns `null` on any throwable, and
`seller-views/home.blade.php:151` renders `null` as `<x-sc.skeleton>`. So the card showed **a loading shimmer that
never resolved**. Not an error, and not the empty state either: `[]` was unreachable, so every seller — with sales or
without — got the skeleton, which reads as "still loading" rather than "broken".

The page is live: `routes/seller/routes.php:58`, `Route::get('overview', HomeController::class)->name('home')`,
loaded by `RouteServiceProvider:198`.

**Two corrections to the earlier record**, which said the card showed "its empty state" and that nothing renders
`seller-views/home.blade.php`. Both were wrong: it showed the skeleton, and the view is served at
`seller/overview`. Corrected in `SellerRevenueNamesItsCurrencyTest`'s docblock as well, where the claim was made.

## The fix, and the condition that came with it

Two parts, because the first one alone would have broken the owner's rule.

**1. The query.** `products` is joined as a derived table of the four columns the card reads, under aliases, so
nothing collides. `Revenue::lines()` is deliberately untouched: qualifying its columns would rewrite the statement
every other caller issues, which `SellerRevenueDormancyPinTest` exists to prevent.
`Revenue::totalsByCurrency()` already solves the same problem the same way for `orders`, and its docblock names this
exact trap — so the fix follows a pattern that was already in the file next door.

**2. The currency.** The earlier record set this as the condition for any fix, and it was right: *"whoever fixes it
must make the figure currency-aware in the same change, because a product sold in Riyadh and in Dubai would then be
one row of two currencies."* Making the query work without that would have put a cross-currency `SUM` on a seller's
screen — the one thing the owner's instruction forbids — on a card that previously showed nothing at all.

So `topProducts()` now returns `{rows, currency_code, refused_because}`, and the card has four states instead of
three:

| state | what the seller sees |
|---|---|
| `null` (the service did not answer) | the skeleton, as before |
| `refused_because` set, no rows | the reason, in the same words the other six surfaces use |
| `rows` empty | the empty state — **reachable for the first time** |
| `rows` | the ranking, with the currency code beside the revenue heading |

**With the switch on and more than one currency in the window, the card refuses.** It does not rank by units or any
other quantity instead: "top products by revenue" needs one currency to be a ranking at all, there is no exchange
rate in this change, and inventing a second meaning for "top" would be a product decision rather than a technical
one. A refusal a seller can read is worth more than a list they cannot trust.

**With the switch off — the default, and the platform today — nothing above runs.** One market means one currency, so
there is nothing to withhold, and the card is the plain ranking it was always meant to be. The extra query that
decides the currency question is only issued while the switch is on.

## Verified

- 12 tests, 28 assertions, green on SQLite and on MariaDB 10.11. They cover the ranking, repeat lines of one product
  summed into one row, the window, the cap, a product nobody bought, another seller's sale, **the house's sale** (the
  same `seller_id` collision as the vendor dashboard — kept out here by `OrderDetail::ofSeller`), the empty state that
  used not to exist, the switch-on single currency, the switch-on refusal, and the switch-off mixed sum.
- **Both teeth checked, each mutation confirmed landed by grep before the run.** Put the plain `join('products', …)`
  back: 8 errors. Put `@foreach ($topProducts as $product)` back in the Blade: the render test errors. Neither the
  service fix nor the view change can be removed without a test noticing.
- The four states are asserted **through the rendered view**, not only through the service, because the shape is read
  by a Blade template and a template that indexes the wrong key fails at the seller's screen rather than in a test.
- Everything that shares the fixtures: 296 tests / 1,072 assertions on SQLite, and the same set on MariaDB.
- `resources/lang` unchanged after the runs — `translate()` wrote nothing.

## One thing left in the harness, noted not fixed

`GrantsSellerMarkets::giveProductsTheirStockColumns()` declares `products.discount` as `decimal(24, 3)` while
`unit_price`, `purchase_price` and `shipping_cost` beside it are `decimal(40, 20)`. Round 6 moved 320 declarations in
41 fixtures to the production precision; this one looks like a straggler of the same kind. It is not touched here
because it is not on this card's path and a precision change needs its own measurement.

### Measured 2026-11-30: it was not a precision straggler, and it was not alone

`products.discount` is not a decimal of ANY precision in production. `2021_06_04_195853_product_dis_tax` does
`$table->string('discount')->change()` and no later migration moves it back, so the column is a `varchar` -- which is
why `HarnessMoneyColumnsMatchProductionTest` passed on `decimal(24, 3)`: it compared harness decimals against
production DECIMALS, and a column production declares a string is in neither map, so there was nothing to compare
against and the declaration fell silently out of the guard.

Reading the migrations for every money-carrying column of that shape found **35 declarations in 29 fixtures** on four
columns, each one an early migration turned into a `varchar` and no later migration turned back:

| column | the migration that made it a string | harness declarations |
| --- | --- | --- |
| `currencies.exchange_rate` | `2021_06_03_104531_ex_rate_update` | 23 |
| `products.discount` | `2021_06_04_195853_product_dis_tax` | 9 |
| `products.tax` | `2025_08_23_235027_modify_tax_related_column_in_products_table` | 4 |
| `withdraw_requests.amount` | `2021_06_03_222413_amount_withdraw_req` | 1 |

`App\Services\Fulfillment\Readiness\Compatibility\ColumnExpectation::RATE` already states the first of those in
production code -- "the platform's own currency table keeps it as TEXT (its migration ex_rate_update.php made it a
varchar)" -- so the harness was contradicting a fact the application had written down.

**It is the same defect as a narrow decimal and it loses money the same way round.** A `varchar` keeps every digit it
is given; `decimal(16,2)` keeps two. A fixture that declares the narrow decimal makes a 2.775 KWD product tax read
back 2.78 and a 10.234 KWD flat discount read back 10.23, where production returns both whole -- the exact shape of
the `payment_requests.payment_amount` mistake, where the harness's own truncation was recorded as a platform defect.
It also hides the opposite risk: a `varchar` sorts and takes `MAX` lexicographically on MySQL and MariaDB, so `'9'`
outranks `'10'`, and a fixture that declares a decimal can never show it. (No reader in `app/` or `Modules/` sums,
maxes or orders by any of these four today; `products.discount` is read with `where('discount', '!=', 0)` and
`where('discount', '>', 0)`, which MariaDB coerces numerically.)

All 35 now declare the string the migration declares, and
`HarnessMoneyColumnsMatchProductionTest::test_no_fixture_builds_a_decimal_for_a_column_the_migrations_make_a_string`
is the guard that would have caught them: it reads the last forward declaration of every column in the four migration
trees and fails on a harness decimal over any of them. Its tripwire names the four columns, so a scan that stops
reading them fails instead of passing on an empty set. The direction is one-way and needs no exception list --
declaring the string production has is always right.

**One more fixture was wrong in a way only MariaDB could show.** `BuildsProductCatalog`'s `brands` table had no
timestamps, and `BrandManager::getActiveBrandWithCountingAndPriorityWiseSorting()` orders the brand list with
`latest()`. On MariaDB that is `Unknown column 'created_at' in 'ORDER BY'`; on SQLite the same query PASSES, because
SQLite reads the unresolvable `"created_at"` of its ORDER BY as a STRING LITERAL and orders by a constant. The brand
list test of `CategoriesAndBrandsAreCentralPerMarketTest` was green on SQLite and errored on MariaDB until the
timestamps were added.
