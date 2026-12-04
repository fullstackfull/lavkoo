# The money cells on the admin SCREENS, which the corrected census never counted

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
| `transaction/order_wise_pdf` | 14 | to read | to read | open, unexamined |
| `transaction/order_transaction_summary_report_pdf` | 14 | to read | to read | open, unexamined |
| `report/admin-earning` | 9 | 0 | 9 (3 earning totals, 5 payment, 1 `array_sum`) | **correct as it stands** |
| `transaction/list` | 5 | 1+ (`$transaction['order_amount']`) | to read | open, buildable |
| `transaction/expense-list` | 5 | 1 (`refer_and_earn_discount`) | 4 (summary) | open, buildable |
| `transaction/expense_transaction_summary_report_pdf` | 5 | to read | to read | open, unexamined |
| `report/seller-earning` | 4 | 0 | 4 (withdrawable, pending, withdrawn, total) | wallet — E-01 |
| `report/seller-product-sale` | 1 | 0 | 1 (`total_store_earning`) | **correct as it stands** |
| `vendor-views/report/order-report` | 16 → 8 | 8 (`$order->…`) | 8 (`payment_data`, due/settled totals) | **closed 2026-12-04** |
| `transaction/order_wise_expense_pdf` | 1 | to read | to read | open, unexamined |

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

## What is left in this lane, precisely

1. **`transaction/list` and `transaction/expense-list`** — one row cell each at least, the rest summaries; both
   need the same cell-by-cell read before anything is changed.
2. **The four PDF documents, 34 calls** — `order_wise_pdf`, `order_transaction_summary_report_pdf`,
   `expense_transaction_summary_report_pdf`, `order_wise_expense_pdf`, and the two vendor copies of the first.
   A per-order PDF may already have one order's currency in force for the whole document, which would make its
   cells correct as they stand; that has to be read rather than assumed, and a count of calls says nothing about
   it.
3. **`report/seller-earning`, 4 cells** — a vendor's withdrawable balance, pending and withdrawn. These are the
   wallet question, blocked on **E-01** exactly as the 8 remaining export cells are: `seller_wallets` and
   `withdraw_requests` carry no currency column, so there is no record to read a currency from.

`OrderCurrencyOnEverySurfaceTest` 49/309 on SQLite and the Reports suite with it 110/442 on MariaDB 11.4.
