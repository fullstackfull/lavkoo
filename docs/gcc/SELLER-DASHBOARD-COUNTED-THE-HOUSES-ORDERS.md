# A vendor's dashboard counted the platform's own sales as that vendor's

**Status: FIXED on `gcc/r7-seller-isolation`, under the standing development delegation of 2026-11-12. Not merged to
`main`, not released.** Reproduced first, then fixed, then verified on both engines. The reasoning and every measured
number live in `tests/Feature/Security/VendorDashboardCountsOnlyTheSellersOwnOrdersTest`; this document is the part
the owner needs rather than the part a reviewer needs.

## What was wrong

`orders` identifies a sale by a **pair** of columns. `CartManager.php:593` and `OrderManager.php:3049` both write

    'seller_id' => ($product->added_by == 'admin') ? 1 : $product->user_id

so the platform's own in-house orders are stored as **`seller_id = 1`** with `seller_is = 'admin'`, while a vendor's
carry that vendor's user id with `seller_is = 'seller'`. **Seller 1 is an ordinary registered vendor** — whoever
registered first. A query on `seller_id` alone cannot tell that vendor's sales from the house's.

Three queries in `app/Services/Vendor/VendorDashboardStatsService.php` filtered on `seller_id` alone:
`salesSummary()`, `salesSummaryByCurrency()` and `hasOrdersBefore()`. They feed the vendor dashboard's revenue card,
its order count and its month-on-month comparison.

## What seller 1 has been seeing, measured

Each line below is a failing assertion from the reproducer on the unfixed tree, not an estimate.

| What the seller was shown | What is true |
|---|---|
| revenue **1,400.00**, 2 orders | 400.00, 1 order — the other 1,000.00 is the house's |
| revenue **1,000.00** on a month they sold nothing | 0.00 |
| **no revenue at all**, "currencies differ" | 400.00 SAR — withheld because the house took one AED order |
| previous month **9,200.00**, trend **96% down** | previous month 200.00, trend 100% up |

The third row is the one worth pausing on. With `gcc.seller.revenue_by_currency` on, a window holding two currencies
correctly carries no combined figure — adding riyals to dirhams is not addition. So an in-house order in another
currency did not merely inflate this seller's revenue, it **suppressed** it: a seller trading only in riyals was told
their currencies differ and shown nothing, because of an order that was never theirs.

The fourth row is a fabricated trend of exactly the kind `salesWithComparison`'s own docblock says it refuses to
print, because "a fabricated trend makes a seller distrust every number on the page".

## Two things this is

1. **A wrong financial figure** on a seller-facing screen, in both directions.
2. **A disclosure.** A vendor could read the platform's in-house trading — monthly revenue, order count, and with the
   currency switch on, which currencies the house sells in — off their own dashboard. Those are the owner's figures,
   not that vendor's, and the two are separate legal entities.

## The fix

`->where('seller_is', self::A_SELLERS_OWN_ORDER)` on all three queries, with the constant carrying the reason. No
new query, no schema change, no migration.

The platform already knew this everywhere else, which is why the fix is this short rather than a redesign:
`OrderDetail::ofSeller` pairs the columns; `tests/Feature/Security/SellerApiOrderScopingTest` already asserts the
seller API refuses the in-house order sharing its id; `VendorDashboardStatsService::inventoryAlerts()` pairs
`user_id` with `added_by = 'seller'` in the method **directly above** the ones that were wrong; and the schema
carries `idx_orders_seller_is_seller_id` (migration `2026_02_25_163505`), which says the pair is the access key.

## Why no existing test caught it

`BuildsSellerMarketWorld` seeds an in-house order deliberately — `sellerId: self::SELLER, sellerIs: 'admin'` — but
`SellsInSeveralCurrencies::buildASellerSellingInAnyCurrency()` clears every seeded order so each test can state
exactly what was sold. That is correct for what those tests are about, and it removed the single row that would have
shown this. The new tests state their in-house rows explicitly, and each asserts the in-house row **is** in the
table before asserting it is not counted, because "excluded" and "never inserted" give the same number.

## Nothing else has this shape

Every query in `app/` and `Modules/` that starts from `orders` or `Order::` and mentions `seller_id` was read. Ten
other sites matched a first pass and all ten are something else: nine are the **delivery man's** `seller_id` (which
delivery team owns a courier — a different column on a different table) or a `hasMany` relation definition, and one
is `PurchaseOrder`, matched inside its own name. The two sibling services in the same family, `HomeMetrics` and
`DailyBriefingService`, pair the columns correctly in all four of their order queries.

## What the owner may want to check, read-only

Whether seller 1 exists and trades:

    select id, seller_is, count(*) from orders where seller_id = 1 group by seller_is;

If there is no vendor with id 1, nothing was ever disclosed and the defect was latent. If there is, that vendor's
dashboard has been showing the house's figures for as long as both have been trading. **No production access was
attempted and none is needed for the fix.**

## Verified

- 8 new tests. Six of eight failed on the unfixed tree, each with the number in the table above; all eight pass after
  the fix. 25 assertions SQLite, and green on MariaDB 10.11.
- The existing `SellerRevenueNamesItsCurrencyTest` and `SellerRevenueDormancyPinTest` alongside them: 35 tests / 137
  assertions on SQLite, 35 / 125 on MariaDB (the pin skips on a real engine, by its own design).
- `SellerRevenueDormancyPinTest`'s dashboard digest **moved, once and on purpose**, and both values are recorded in
  that file with the reason. It is still three statements in the same order with the same three schema questions; the
  whole difference is the one predicate, confirmed by **reading the statements**, not by trusting a hash:

      select COUNT(*) as order_count, COALESCE(SUM(order_amount), 0) as revenue from orders
        where seller_id = ? and seller_is = ? and created_at between ? and ? limit 1
      select exists(select * from orders where seller_id = ? and seller_is = ? and created_at < ?) as exists
      select COUNT(*) as order_count, COALESCE(SUM(order_amount), 0) as revenue from orders
        where seller_id = ? and seller_is = ? and created_at between ? and ? limit 1
