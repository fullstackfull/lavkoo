# The money cells on the admin SCREENS, which the corrected census never counted

> **Read with the change of 2026-12-22** (DECISIONS.md, §3.7, the report screens): the seller's copies, the refund, customer and courier screens were outside this census and print each sale's own money now; the panels hold six figures and not five; every figure over many orders follows `gcc.reports.how_a_total_over_many_currencies_is_printed`; and of `seller-earning` only the three wallet figures keep the platform's currency (E-01). The text below is the count of 2026-12-04.

The corrected currency census (`gcc/r13-tracker` @ `455a8313`) counted **export** documents: 34 cells in 11 sheets,
of which the product cells and the admin earning report's were closed on 2026-12-04 and 8 remain, all waiting on
E-01. Reading the screens afterwards found a second lane the census had not looked at: **101 raw
`setCurrencySymbol(` calls across 17 documents under `admin-views/report/` and `admin-views/transaction/`** — and
several of them are the same table, from the same builder, as a sheet that was already put right.

## What a screen cell is, read one by one

The rule that decides each cell is the one GCC-05 already settled and `orderMoney()`/`productMoney()` already
express: **a figure that belongs to ONE sale or ONE product is written in that sale's or that product's money; a
figure summed over every market at once has no single currency to be written in and keeps the platform's own.**

So the census below is not a count of calls, it is a count of each cell's SUBJECT.

| document | calls | per-row cells | cross-market cards | state |
|---|---|---|---|---|
| `report/all-product` | 4 → 1 | 3 (`unit_price`, total sold, average) | 1 (`total_discount_given`) | **closed 2026-12-04** |
| `transaction/order-list` | 21 → 5 | 16 (the settlement's own columns) | 5 (`payment_data`) | **closed 2026-12-04** |
| `report/order-index` | 18 → 8 | 10 (`$order?->…`) | 8 (`payment_data`, due/settled totals) | **closed 2026-12-04** |
| `transaction/order_wise_pdf` (+ vendor copy) | 15 + 14 | all of them — ONE order | 0 | **closed 2026-12-04, by scoping** |
| `transaction/order_transaction_summary_report_pdf` (+ vendor copy) | 14 + 13 | 0 | all of them — a PERIOD | open: needs the per-currency row model |
| `report/admin-earning` | 9 | 0 | 9 (3 earning totals, 5 payment, 1 `array_sum`) | **correct as it stands** |
| `transaction/list` | 5 → 0 | 5 (`$transaction[…]`) | 0 | **closed 2026-12-04** |
| `admin-views/vendor/view/transaction` | 5 → 0 | 5 (the same five, on a vendor's own record) | 0 | **closed 2026-12-04** |
| `transaction/expense-list` | 5 → 4 | 1 (`refer_and_earn_discount` + the two bearers) | 4 (summary) | **closed 2026-12-04** |
| `transaction/expense_transaction_summary_report_pdf` | 5 | 0 | all 5 — a PERIOD | open: needs the per-currency row model |
| `report/seller-earning` | 4 | 0 | 4 (withdrawable, pending, withdrawn, total) | wallet — E-01 |
| `report/seller-product-sale` | 1 | 0 | 1 (`total_store_earning`) | **correct as it stands** |
| `vendor-views/report/order-report` | 16 → 8 | 8 (`$order->…`) | 8 (`payment_data`, due/settled totals) | **closed 2026-12-04** |
| `transaction/order_wise_expense_pdf` (3 actions) | 1 | it — ONE order | 0 | **closed 2026-12-04, by scoping** |

`file-exports/coupon-list`'s three calls are NOT in this lane: the coupon value decision is settled in
`GCC-05-STOREFRONT-CURRENCY.md` and those uses sit inside `CouponCountry::inMoneyOf`.

## The two closed here, and why they were the two to close first

Both were a document **already corrected in its export** and left wrong in its own page, so the platform was
showing one reader two different figures for one sale:

* **`report/all-product`** prints the three figures `file-exports/product-report-export` prints. One Kuwaiti sale
  read `SAR13.12` on the page and `KD3.500` in the sheet. Closed by pointing the three cells at `productMoney()`.
* **`transaction/order-list`** is the table `file-exports/order-transaction-report-export` is. One builder serves
  both — `TransactionReportController` calls `getOrderTransactionListFormatedData()` at line 100 for the page and
  at line 197 for the sheet — so the sixteen money columns are the same sixteen. One Kuwaiti settlement read
  `112.50SAR` on the page and `30.000KD` in the sheet. Closed by pointing all sixteen at `orderMoney()`.

Nothing is converted in either change and no rate is introduced: both helpers put the record's own currency in
force for the cell and fall back to exactly what the page did before when the record names none.

## How each is proven, and the one honest limit

| document | proven by | teeth |
|---|---|---|
| `report/all-product` | rendered, both documents asserted in one loop (`AdminProductMoneyTest`) | reverted, fails `contains "KD3.500"` |
| `transaction/order-list` | the sheet rendered from the real route; the page pinned at source over BOTH documents (`OrderCurrencyOnEverySurfaceTest`) | reverted, fails on the first column |

**The limit, stated rather than papered over:** the `order-list` page's HTML is not rendered in its test. That
world creates `business_settings` in its own setUp, after the providers have booted, so the panel's chrome has no
`web_config` and the page is a 500 whatever the cells say — the same reason
`test_the_vendor_report_screen_prints_each_row_in_the_money_of_that_row` pins its screen at source. What is
measured end to end is `orderMoney` on these exact rows, from the real route, in the case directly above it; what
is pinned is that the page's sixteen cells call it. The pin asserts the sheet's sixteen too, and asserts the count
of converted cells is **zero** rather than naming sixteen it knows about, so a seventeenth column added to either
document through the platform's own currency fails the guard.

`AdminProductMoneyTest` 20/121 and `OrderCurrencyOnEverySurfaceTest` 48/303, each on SQLite and on MariaDB 11.4.

## The order report: a third document already right, and two pages left behind

`file-exports/order-report-export` prints ten per-order figures through `orderMoney()`, measured from the real
route in `OrderCurrencyOnEverySurfaceTest`. The **admin page** printed the same ten and the **vendor page** eight
of them through `usdToDefaultCurrency` labelled `getCurrencyCode()`. So one Kuwaiti sale was `30.000KD` in the
sheet and `112.50SAR` on the page it is downloaded from — and a vendor reading their own report saw the same. All
eighteen now call `orderMoney()`.

The guard over those three documents asserts two things, and the second is the one with teeth: that **no**
per-order figure in any of them is still converted at the reader's own rate
(`usdToDefaultCurrency(amount: $order`/`$item` must match **zero** times), so a cell added that way fails even
when the rest are right. Reverted, it fails `asserting that 0 is identical to 10`. Both blades were copied aside
before being reverted and `diff -q` confirmed identical on restore.

What the three keep on the platform's own currency is the same in each: `due_amount`, `settled_amount` and the
five `payment_data` cards — sums over every market at once, which no one order can be asked to name a currency
for.

### Found and NOT changed here: a FIGURE difference between the pages and the sheet

The sheet's courier column is a conditional — `$item->deliveryman_charge` where the order was carried by the
platform's own courier (`delivery_type == 'self_delivery'` and a `delivery_man_id`), **zero** where it was not.
Both pages print that column unconditionally. So eleven `orderMoney` calls print the sheet's ten columns, and for
an order carried by someone else the pages show a charge the sheet shows as nothing.

That is a difference in the FIGURE, not in its currency. It is older than this work, it is not what this criterion
asks about, and changing a figure requires that figure measured before and after — so it is written down here, and
the guard counts eleven calls for the sheet with the asymmetry explained, rather than being smoothed over by
making the three documents agree without measuring which of them is right.

## Every document whose rows are settlements, in one guard

A settlement belongs to ONE order, and `order_transactions` carries `currency_code` and `currency_rate` for
exactly that reason. The SHEETS were corrected earlier this round; the PAGES were not, which is how the platform
came to show one reader two figures for one sale. Eleven more cells were closed here:

| document | per-row cells | its sheet |
|---|---|---|
| `transaction/list` | 5 (`order_amount`, `seller_amount`, `admin_commission`, `delivery_charge`, `tax`) | none |
| `admin-views/vendor/view/transaction` | the same 5, on one vendor's own record in the panel | none |
| `transaction/expense-list` | 1 (referral + whichever bearer paid the discount and the free delivery) | `expense-transaction-report-export`, already right |

The guard is now ONE case over **six documents** — four pages and two sheets — with two assertions each. The
second is the one with teeth: `usdToDefaultCurrency(amount: $transaction…` must match **zero** times, so a cell
added that way fails even when every other cell in that document is right. Reverted, it fails
`asserting that 0 is identical to 5`; all three blades were copied aside first and `diff -q` confirmed identical
on restore.

It replaced two narrower cases that named their columns one by one. Naming a column catches that column
disappearing; a count of zero conversions catches a cell appearing — which is the failure this criterion is
actually about — and it does it for every document at once rather than the two that had been thought of.

## The per-order PDFs, closed by scoping the document rather than its cells

Four of the PDF documents are ONE order's document. Every money cell in them belongs to the single sale the
document is about — `$transaction->order->order_amount`, `$transaction['tax']`, and the sums the views compute
from that order (`$adminNetIncome`, `$vendorNetIncome`, the bearer totals). None of them was scoped at all, so the
whole document was converted at the rate of whichever currency the reader happened to be in.

So the repair is **not** a call per cell. It is the scoping
`Admin\Order\OrderController::generateInvoice` already puts around an invoice — `withinOrderCurrency` once,
around the render — applied to the five actions that produce these documents:

| action | the order |
|---|---|
| `Admin\TransactionReportController::pdf_order_wise_transaction` | `$transaction?->order` |
| `Vendor\TransactionReportController` (order-wise transaction) | `$transaction?->order` |
| `Admin\TransactionReportController::pdf_order_wise_expense_transaction` | `$transaction` (it IS an order) |
| `Admin\ExpenseTransactionReportController::generateOrderWiseExpenseTransactionPdf` | `$transaction` |
| `Vendor\TransactionReportController` (order-wise expense) | `$transaction` |

**Thirty-one cells closed by five changes**, and a figure added to any of these documents later is right without
anyone having to find it. An order recording no currency is printed exactly as it was.

**Rendered, not pinned.** These PDFs carry their own CSS and never load the panel's bundle, so unlike the report
PAGES they can be read end to end from the real route. Measured, reverted: the expense PDF of a Kuwaiti sale
printed **`18.75SAR`** where the shop charged 5 dinars — five at the riyal rate — and the order-wise transaction
PDF failed `contains '30.000KD'`. Both pass with the scoping, and every figure in both documents is asserted to
carry no `SAR` at all, so a cell left behind inside the document fails even though the rest are right.

### Found and NOT changed here: each of these actions 500s on a missing settings row

All five read their header as `BusinessSetting::where('type', 'company_phone')->first()->value`, with nothing
between that and a shop whose row is absent. It surfaced because this world does not build those rows and every
one of these routes answered 500 — which is also why the new cases insert them: a currency assertion against a
blank document would pass for the wrong reason. An installed shop always has the rows, so this is robustness
rather than a live defect; it is older than this work and is not what this criterion asks about, so it is written
down here instead of being changed in the same commit.

## What is left in this lane, precisely

1. **The three SUMMARY PDFs, 32 calls** — `order_transaction_summary_report_pdf` (admin 14 and vendor 13) and
   `expense_transaction_summary_report_pdf` (5). Every cell in them is a PERIOD total over every market at once,
   so none can be scoped to an order, and none is wrong in the way the per-order documents were: they convert
   consistently, which is what they have always done.

   Read further than the first reading above, which called this buildable with no new decision: **it is not.**
   Every surface closed in this lane was a TABLE, and a table row can carry a currency. These three are a BLOCK of
   labelled totals, so per-currency means six blocks or a column per market — a layout choice, not a technical
   one. The data side genuinely is small (`TransectionReportPdfService` accumulates sixteen totals in one loop, so
   grouping that loop by the order's currency reuses all thirteen calculators untouched), and it has deliberately
   NOT been written: an unused method with no caller is dead code, and the display shape decides what the method
   should return.

   So these three joined the vendor earning page's chart, its `total_earning` card and `total_store_earning` as
   **one question** — item 9 of `OWNER_DECISION_REGISTER.md` §1, with the recommendation (one series and one block
   per currency) and what is prepared. One answer settles all five.
2. **`report/seller-earning`, 4 cells** — a vendor's withdrawable balance, pending and withdrawn. These are the
   wallet question, blocked on **E-01** exactly as the 8 remaining export cells are: `seller_wallets` and
   `withdraw_requests` carry no currency column, so there is no record to read a currency from.

`OrderCurrencyOnEverySurfaceTest` 49/287 on SQLite and on MariaDB 11.4; with `StaffReportScreens` 89/496; the
four other suites that render these documents — `StaffSixCountryReportMatrix`, `CustomerBalanceAnswers`,
`LedgerStatementPayload`, `StorefrontStopContinuity` — 126/2699; Reports and `StaffReportScreens` 101/299.
