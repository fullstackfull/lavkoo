# The money cells that print a PRODUCT's price, and what is left after them

> **Read with the change of 2026-12-22** (DECISIONS.md, §3.7, the report screens): `total_discount_given` and the seller product sale report print one figure per currency under `gcc.reports.how_a_total_over_many_currencies_is_printed`. The text below is the count of 2026-12-04.

The direction's currency task says to start from the corrected census and, for every use, **examine the enclosing
function rather than count the calls**. This is that examination of the eleven documents the census named, and the
six cells it closed.

## What the census said, and what reading each cell says

The corrected census (`gcc/r13-tracker` @ `455a8313`) left **34 cells across 11 documents**. Three of those
documents are already at zero raw calls — `vendor-earning-report`, `refund-request-list` and `vendor-report`, closed
by earlier commits of this round — so **22 raw `setCurrencySymbol(` calls in 8 documents** were what actually
remained. Read one by one, they are not one kind of work. They are three:

| document | cells | what the figure is | so |
|---|---|---|---|
| `product-list` (export) | 2 | a product's own `unit_price` and `discount` | **a product's price — closed here** |
| `product-report-export` | 3 | that product's `unit_price`, the total it sold for, and that total over its quantity | **a product's price — closed here** |
| `customer-review-list` | 1 | the `unit_price` of the product reviewed | **a product's price — closed here** |
| `admin-earning-report` | 8 | a PERIOD's totals over every market at once | the (duration × currency) row model — buildable, see below |
| `customer-transactions` | 3 | a wallet's credit, debit and running balance | the wallet question (E-01) — **credit and debit closed on 2026-12-22**, in the movement's own money; the balance stays the platform's until the market keeps its own |
| `delivery-man-order-history` | 3 | a courier's `total_earn`, `withdrawable_balance`, `total_withdraw` | the wallet question |
| `delivery-man-withdraw-request` | 1 | a withdrawal's `amount` | the wallet question |
| `vendor-withdraw-request` | 1 | a withdrawal's `amount` | the wallet question |

## The six cells closed, and why a product's own currency is the right one

GCC-05 settles it: *"A storefront other than the default one trades in its own currency. The prices of its catalog
are entered and shown in that currency, and nothing is converted from another storefront's amounts."* A product
belongs to one catalogue, so its price is in one currency — its own country's — and a sheet that lists the products
of several countries at once cannot put a single currency in force for the whole page. That is the same shape
`orderMoney()` already answers for a page of many sales, and slice 4 already answered it for the admin product list
SCREEN.

`productMoney($product, $amount)` is that expression, in one place: `app/Utils/currency.php`, beside `orderMoney()`.
It asks `ProductCountry::isTracked()` and reads `StorefrontCatalog::COLUMN`, so it is dormant exactly where the
screen was dormant, and a product that records no country reads as it always did — the same two helpers, in the same
order, with the same arguments, under whatever money the request already had in force. Nothing is converted and no
rate is introduced.

**The screen's inline copy is gone.** `admin-views/product/list.blade.php` held the whole expression inline; it now
calls the helper, so the screen and the three sheets cannot drift apart. The two cases that already covered that
screen pass unchanged, which is what proves the de-duplication kept its behaviour.

### The sales totals, and why they belong to the product's currency too

`product-report-export`'s second and third cells are `SUM(qty * price)` over that product's delivered lines, and
that sum over its quantity. A product sells only from the storefront whose catalogue it is in, so a total of ONE
product's own sales is a total in one currency — its own. Where an order recorded nothing, the row reads as before,
as everywhere else.

## The SCREEN of the same report, which disagreed with the sheet

The census counted export documents. Examining the SCREENS afterwards found the all-product report's own page
printing the same three figures the sheet prints — `unit_price`, the total the product sold for, and that total
over its quantity — and printing them in the wrong money, because the sheet had been corrected and the page had
not. A reader who opened `admin-views/report/all-product.blade.php` and then downloaded
`file-exports/product-report-export.blade.php` was shown one Kuwaiti sale as **SAR13.12** on the page and
**KD3.500** in the sheet.

Those three cells now call `productMoney($product, …)` too, so the two views of one report cannot drift apart. The
fourth raw call on that page is the `total_discount_given` CARD above the table — a sum over every market at once,
which has no one product and no one currency to be written in. It stays as it is, for the same reason the admin
earning screen's cards do.

`admin-views/report/seller-product-sale.blade.php`'s single call is the same kind: a `total_store_earning` card.
Also untouched.

The case asserting the page is in `AdminProductMoneyTest`, and it reads BOTH documents in one assertion loop, so
the next correction to one of them cannot leave the other behind. Reverted, it fails
`contains "KD3.500"` against the page; the switch-off case passes in both states and asserts `SAR13.12` is what
the page printed before, which is the before-figure measured rather than remembered.

## Measured, before and after

Each cell was reverted on its own, the suite re-run, and the figure read out of the rendered template. The world is
a platform that holds amounts in a base unit and converts at the rate of whatever currency is in force (the riyal at
3.75), with a Kuwaiti product priced 3.5 as typed:

| document | cell | before | after |
|---|---|---|---|
| `product-list` | Kuwaiti unit price | `SAR13.12` | `KD3.500` |
| `product-list` | the amount taken off it | `SAR5.62` | `KD1.500` |
| `product-report-export` | unit price | `SAR13.12` | `KD3.500` |
| `product-report-export` | total it sold for | `SAR26.25` | `KD7.000` |
| `product-report-export` | average product value | `SAR13.12` | `KD3.500` |
| `customer-review-list` | item price | `SAR13.12` | `KD3.500` |

The Saudi product is `SAR375.00` before and after, figure for figure, in every one of them.

**Teeth.** With the six cells put back on the session pair, all three new cases redden, each on the figure above;
with the switch off, all three sheets print `SAR375.00` and `SAR13.12` and no dinars at all, which is the dormancy.
`tests/Feature/Storefront/AdminProductMoneyTest.php`: 18 tests / 108 assertions, green on SQLite and on MariaDB
(three decimals for the dinar on a real engine).

Noted and deliberately not changed: a product whose `discount_type` is a percentage has that percentage printed
through the money helpers, as it always has been. That is a pre-existing oddity of the sheet and not a currency
question — this commit changed only WHICH currency the cell prints in.

## What is left in this lane, precisely

**The admin earning report's 8 cells are buildable now and are the next task.** They were blocked, and the reason
is on record (`4b7b0105`): the report's five date branches had to move together, and three of them were inside the
33-statement `'%D'` batch whose register required each site's figure measured before and after. That batch is closed
(`e57cf1c1`, `c7f2e923`), so the blocker is gone. What the work is: each row is one duration summed over every
market, so it needs the (duration × currency) row model — the vendor earning report's `earningRowKey` shape
applied to the period label instead of the vendor id, across five branch builders and the eight bucket methods of
`EarningReportsService`. The guard it needs, `earningReportSeparatesCurrencies()`, already exists.

**The other 8 cells cannot be closed by code, and the reason is a column that does not exist.** `wallet_transactions`
has a dormant nullable `currency_code` (`2026_12_05_100000_add_attribution_to_wallet_and_loyalty_ledgers`), but
`withdraw_requests`, `delivery_man_wallets` and `seller_wallets` have **no currency column at all**, and the figures
these cells print are balances and withdrawals, not per-sale amounts. A running `balance` over movements in two
currencies is not a formatting question: it is **E-01, which balance is the authority**, item 1 of
`OWNER_DECISION_REGISTER.md`. Stamping a withdrawal with a currency nobody recorded would be inventing the answer,
so these four documents are left printing what they print today, and are named here so the next reader does not
re-derive it.
