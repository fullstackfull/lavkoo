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
