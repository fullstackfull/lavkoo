# Every vendor's shipping earnings are credited to one vendor in the vendor earning report

**Status: FOUND, REPRODUCED, FIXED ON THIS BRANCH (`gcc/r13-tracker`). NOT MERGED.** Found on 2026-12-04 while reading
`ReportController::seller_earning_query_table()` toward the per-currency work on this report's eight columns. No
production access was used and no production data was read. The fix is one line of attribution inside a report; it
moves no money, writes no row and changes no balance. Merging it is still a reviewed step, because CLAUDE.md puts
financially sensitive work behind review even when branch development is delegated.

Read first: the reproducer, `tests/Feature/Reports/VendorEarningReportAttributesEachFigureToItsOwnVendorTest` (3
cases), whose docblock carries this finding and whose assertions record the measured figures.

## The finding in one paragraph

`seller_earning_query_table()` builds eight per-vendor tables. Seven of them key on the vendor of the row being read.
**The shipping-earnings table does not.** Its loop keys on `$sellerId`, a variable bound only by the method's FIRST
loop — over a different query — and never rebound inside the shipping loop:

```php
foreach ($orders as $order) {          // first loop, orderBy('created_at','desc')
    $sellerId = $order->seller_id;     // ...bound here, and left behind
    ...
}
...
foreach ($shipping_earns as $order) {  // shipping loop, a DIFFERENT query
    if ($order->shipping_responsibility == 'sellerwise_shipping') {
        if (!isset($shippingEarnTable[$sellerId])) {   // <-- the stale vendor, for every row
```

So every vendor's shipping earnings were added together under **whichever vendor came last out of the first query**,
and every other vendor was shown nothing in that column. Which vendor receives everyone's money is an artefact of
`orderBy('created_at', 'desc')` on an unrelated statement: it is the vendor of the **oldest** delivered order of the
period. Change the period and the beneficiary changes.

## What it reaches

`getSellerEarningFormattedData()` (line 1182) reads `$shipping_earn_table[$key]['amount'] ?? 0` with `$key` the vendor
of each row, so the wrong figure lands in two printed columns, on **both** surfaces:

| surface | route | columns affected |
|---|---|---|
| the screen | `admin-views.report.seller-earning` | `earn_from_shipping`, and `total_earning`, which adds it |
| the Excel export | `vendor-earning-excel-export` → `VendorEarningReportExport` | the same two |

Nothing else reads these tables — checked, not assumed: the only references outside this controller are the route and
the staff permission map (`StaffOrderRoutes.php:268`). **No payout, invoice or transfer is computed from this method**,
which is why this is a reporting defect and not a money-movement one.

## Measured, before the fix

Two vendors, one earning 10 of shipping on an older order and one earning 20 on a newer one:

| | expected | what the report printed |
|---|---|---|
| vendor 11 | 10 | **30** |
| vendor 22 | 20 | *nothing* |

The free-shipping branch of the same `if` (`extra_discount`, where the vendor bore the delivery) was wrong in exactly
the same way: 7.5 and 20 came out as 27.5 against one vendor.

## What it is NOT, checked rather than assumed

**It is never an undefined variable, and the platform's total was never wrong.** The shipping statement adds
`order_type = default_type` on top of the first statement's conditions, so its rows are a strict SUBSET of the first
statement's rows. Two consequences follow, and both matter to how serious this is:

1. `$sellerId` is always set by the time the shipping loop can run, so this has never raised a warning or an error.
   The figure was attributed to a real vendor — just not the one who earned it.
2. The stale key was always a vendor the report already had a row for, so `$total_shipping_earn` and the report's
   grand total summed the right money. **The platform-level figure was correct; only the split between vendors was
   wrong.** On a single-vendor platform the defect is invisible, which is the likeliest reason it has lasted.

## The fix

One line, in the shipping loop, under a name nothing else shares — because the defect was a shared variable:

```php
$shippingSellerId = $order->seller_id;
```

and the three uses inside that loop keyed on it instead of on `$sellerId`.

**Teeth.** Put `$shippingSellerId = $sellerId;` back and all three cases of the reproducer go red, deterministically,
with no timing in them. The third case is the one that holds the fix honest in the other direction: it asserts the sum
of the printed column is still 30, so a later change cannot redistribute the money *and* move the platform total.

## What is NOT changed

The seven columns that were already right, the grand totals, the earning formula, `getEarnFormOrderAmount`, currency
handling anywhere (that work is separate and comes after this), the Saudi behaviour of the report, the export's
layout, and the report's row ORDER — which follows `orderBy('created_at','desc')` on the shipping statement and is
asserted by nothing here, because these cases establish nothing about it.

## Evidence

| what | where | result |
|---|---|---|
| the reproducer | `tests/Feature/Reports/VendorEarningReportAttributesEachFigureToItsOwnVendorTest` | 3 cases, green with the fix, 3 red without it |
| the suite it joins | `tests/Feature/Reports` | 33 green on SQLite and 33 green on MariaDB 10.11.14 |
| the screens that visit these reports | `StaffReportScreensTest` + `StaffSixCountryReportMatrixTest` | 44 tests, 497 assertions, green |

