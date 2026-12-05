# The admin earning report: a line per currency, and the two unordered reads found doing it

The last buildable group of the currency task. The other eight cells of the census cannot be closed by code at
all — see `../2026-12-04-product-money-cells/README.md`.

## What was wrong

Every column of this report is a PERIOD total of the shop's own money — in-house earning, commission, shipping,
the courier's incentive, discount given, tax, refund given, and the total of all of them. A platform selling in six
markets has six currencies inside one period, and the report added them up as stored numbers and printed the result
under one symbol. Measured through the real export route, one Kuwaiti sale of 30 dinars and one Saudi sale of 100
riyals in the same month:

```
before   0.00SAR, 487.50SAR      <- 30 added to 100, and the 130 printed as riyals at today's rate
after    30.000KD, 0.000KD, 375.00SAR, 0.00SAR
```

The screen was handed the same thing: **one** row, `[null, 130.0]`, where it is now handed `[null, 100.0]` and
`['KWD', 30.0]`.

## Why it was blocked, and why it no longer is

Recorded at the time (`4b7b0105`): the report's five date branches had to move together, because the dispatcher
sends three of the five to branches holding fifteen of this file's entries in the strict-refused `'%D'` register.
Splitting only the conformant branch would have given the same report a different row model and different figures
depending on which date filter was chosen. That batch is closed — all 33 statements repaired with figures measured
(`e57cf1c1`, `c7f2e923`) — so the branches can move together now.

## How it is done, and why not the way the vendor report was

The vendor earning report groups in SQL, so it added `currency_code` to eight group-bys and joined on
`earningRowKey`. This report does **not** group in SQL: six of its eight tables are fetched whole and bucketed in
PHP by a period label, and that bucketing is written out five times, once per date branch, inside
`EarningReportsService`. Adding a currency dimension to forty PHP loops would have rewritten every figure's
arithmetic.

So the currency is **narrowed, not grouped**: one pass of the existing filter per currency the window holds, with
the arithmetic left exactly where it is.

- `inEarningCurrency()` narrows a query to one currency. Only `currency_code` is narrowed on — the one column all
  three tables carry — and the rate is read from the orders themselves and decides nothing but how the figure is
  printed, which is `orderMoney()`'s own contract. A pair whose code is null is the group of rows that record no
  currency; it stays its own line rather than being claimed for a currency nobody recorded.
- `earningReportCurrencies()` asks all three tables, because a tax or a refund row can be in a currency no ORDER of
  the window is in, and a line that left one out would be a line of its own money with somebody else's refunds
  taken off it. Its window comes from `ReportWindow`, which is equal to or wider than every branch's own: a
  currency it offers that the branch finds nothing for prints a line of zeroes, where one it missed would silently
  drop money.
- `earningRateOf()` returns the one rate the window's orders record for a currency, and **null when they do not
  agree on one** — a figure is never re-scaled by a guess.
- `inhouseEarningPerCurrency()` concatenates the passes' lines, each carrying its own currency.
- The forty query entry points of the five branch builders each gained the narrowing call, and nothing else.
  `$earningCurrency` of null narrows nothing, which is every window of today's platform, so the report reads exactly
  as it always has.

**The chart and the cards above the table are not changed.** They are added back up from exactly the passes the
table is built from, so they hold the figures they hold today. The layout question they raise — one series and one
card per currency, or one mixed line — is the owner's, and it is item 1's neighbour in
`../../OWNER_DECISION_REGISTER.md`. What is COUNTED rather than earned (`total_in_house_products`, `total_stores`)
is read from one pass instead of being multiplied by the number of currencies, and a case asserts that.

## Two unordered reads, found by the tests rather than by reading

**A pre-existing flake, fixed at its cause.** `test_the_vendor_earning_screen_hands_the_page_one_row_per_currency`
failed about one run in six — measured 1 in 6 with this change and **1 in 6 with the change reverted**, so it is
not this work's. The cause: `seller_earning_query_table` ordered its orders by `created_at desc` alone, and
`created_at` is stored to the second, so two sales of one second are a tie and whichever group the loop met first
decided the order of the whole table. A tie-break by `id` makes it a total order — the same repair `d5f3dc0e` gave
the vendor report's grouped rows — and the row order is now the newest sale first, deterministically, which is what
that column has always meant. With the tie-break in and before the test's expectation was updated, the case failed
8 times out of 8: that is what proves the nondeterminism is gone rather than merely unobserved.

**And one this work would have introduced.** `earningReportCurrencies()` reads its codes with `DISTINCT`, and no
engine promises an order for that, so one window's lines could have come out in a different order from one read to
the next. They are sorted: the recorded currencies alphabetically, then the group that records none.

## Measured

| surface | before | after |
|---|---|---|
| the export sheet | `0.00SAR, 487.50SAR` | `30.000KD, 0.000KD, 375.00SAR, 0.00SAR` |
| the screen's rows | `[[null, 130.0]]` | `[[null, 100.0], ['KWD', 30.0]]` |
| the chart's total | `130.0` | `130.0` — unchanged, and asserted |
| a Saudi-only window | `375.00SAR` | `375.00SAR`, figure for figure |

**Teeth, both halves.** Make the split return one pass and the export and screen cases redden while the Saudi-only
case and the chart case stay green — which is itself the proof that the chart holds the same figure either way. Put
one of the sheet's eight cells back on the session pair and it prints `112.50SAR`, the 30 dinars at the riyal's
rate, reddening exactly one case.

Green: `OrderCurrencyOnEverySurfaceTest` 47 tests / 269 assertions on SQLite — run three times for the ordering —
and on MariaDB; Reports, Marketplace, StorefrontCurrency and AdminProductMoney 370 / 1,233; doc and architecture
guards 572 / 2,979.

## Found here, fixed in the commit after this one

`getInhouseEarningFormattedData()` added the wrong column into one of its totals:

```php
$totalShippingEarn        += $shippingEarn[$key];
$totalDeliverymanIncentive += $shippingEarn[$key];     // the shipping earnings, not the incentive
```

So `total_deliveryman_incentive` carried the shipping total, while the table's own per-period
`deliveryman_incentive` column was right. One word, older than this work, nothing to do with currency — so it got
its own commit with its own measurement rather than riding along inside a change about money's labels.

**What it was worth, corrected first:** the figure is LATENT. The admin earning screen
(`admin-views/report/admin-earning.blade.php`) reads six keys out of the statistics array and
`total_deliveryman_incentive` is not one of them; the Excel export
(`file-exports/admin-earning-report.blade.php`) reads no statistics at all — only the per-row columns, which were
already right. So nothing printed the wrong number today. What was wrong was the number a **public** method
returns: the next surface to read it, and the next report built on it, would have got the shipping total under the
courier's label. That is worth one word.

**Measured**, in `tests/Feature/Reports/EarningReportFiguresPerDateFilterTest`, on one delivered in-house sale
carried by the platform's own courier with the two figures deliberately apart — the shop charged 20 to carry it and
paid its courier 7 of that:

| figure | before | after | right |
|---|---|---|---|
| row's `earn_from_shipping` | 20.0 | 20.0 | 20.0 |
| row's `deliveryman_incentive` | 7.0 | 7.0 | 7.0 |
| `statistics.total_shipping_earn` | 20.0 | 20.0 | 20.0 |
| `statistics.total_deliveryman_incentive` | **20.0** | **7.0** | 7.0 |

The case fails `asserting that 20.0 is identical to 7.0` against the unfixed controller, which is what makes it a
test rather than a restatement. A second case puts both figures at zero, so the repair cannot be a constant.

**Why the case lives in that file and not in the currency one:** that file already owns this report's figures per
date filter and already builds the courier world (`delivery_men`, `delivery_type`, `shipping_responsibility`,
`deliveryman_charge`). It gained two fixture tables, `products` and `sellers`, because the two COUNTS beside the
report's money run unconditionally and no date grouping can move them, so the file had never needed them.

Both engines: 61/61 on SQLite (13 skipped, the strict-server cases) and 61/61 on MariaDB 11.4 with nothing
skipped, so the figure is measured on the engine that actually groups by `DATE_FORMAT`.
