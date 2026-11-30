# The seller VAT report answers every market's tax to a token granted one market

**Status: FOUND, REPRODUCED, NOT FIXED. It needs the owner's decision, because the fix narrows what a seller is
answered today.** Found on 2026-11-30 on `gcc/r9-klj` while giving K-09.2 the independent pass its card asked for.
No production access was used and nothing was changed in application code.

Read first: the reproducer, `tests/Feature/Security/SellerMarketGateCoversTheWholeSellerApiTest`, whose docblock
carries the same finding and whose assertions record the current behaviour with the reason beside each one.

## The finding in one paragraph

The seller API's market gate (`seller_market` → `EnforceSellerMarketScope`) is declared on two route **groups**
(`routes/rest_api/v3/seller.php` lines 94 and 755), so whether it covers the API is a question about the routing
table. Asked of the table: **21 of the authenticated seller routes carry the token gate and not the market gate.**
One is deliberate and says so in the route file (signing out). Nineteen are the AI writing helpers of `Modules/AI`,
which take text and images from the request and read no market's rows. **The twenty-first is
`GET api/v3/seller/get-vat-tax-report-list`, and it reads money.** `Modules\TaxModule\…\VendorTaxReportController::vendorWiseTaxes`
narrows its `OrderTransaction` query by `shop_id` and by nothing else, so a seller or staff token granted Saudi
Arabia alone is answered the tax figures of **every market's** delivered orders of that shop.

It is the same shape of leak the refund decision had before PR 150 closed it, one module along — and it was missed
for the same reason the refund one was: `SellerMarketScopeTest` asks fourteen named surfaces, and a route it does not
name is a route nobody asked.

## What is measured, and where

`tests/Feature/Security/SellerMarketGateCoversTheWholeSellerApiTest` (7 cases). Driven on MariaDB 10.11.14 against
`pharmacy_testing_klj`; the four driven cases **skip on SQLite** because the report's own constructor runs
`SET sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))`, which SQLite refuses as a syntax error before
the handler is reached, so a SQLite run would record a 500 that says nothing about the market bound.

| case | what it records |
|---|---|
| the routing table | the 21 routes outside the gate, each named with why it is there; a 22nd fails the test |
| the gate needs a principal | the market gate is never declared where the token gate is not (0 routes) |
| the gate's reach | every authenticated route but the 21 is inside it, so a group losing the gate cannot go unnoticed |
| the control | a token granted SA alone is answered its own market's tax (15) |
| **the defect** | the same token is **also** answered the Emirates tax (777) of an order the orders list refuses with 404 |
| the header | `X-Storefront: QA` — refused 403 `market_scope` on all fourteen surfaces of the matrix — is **answered 200** here |
| the request field | the field, the header's twin everywhere else, is answered too |

## Why it is not fixed here

Putting the gate on the route and the bound inside the query changes **which requests are refused and which figures a
seller is shown**. A seller who opens the VAT report today, in a shop that has sold in more than one market, sees a
total that would get smaller. That is the right answer and it is still a decision about what a person is shown, so it
belongs to the owner and to whoever signs off the seller-facing figures, not to a test author. The standing
delegation of 2026-11-12 permits branch coding; it also says that for financial work the merge needs appropriate
review, and this is a change to a reported tax figure.

## The fix, when it is authorised

Two parts, neither large, and they must land together:

1. **The route**: move `get-vat-tax-report-list` inside a group that carries `seller_market`, or declare the gate on
   it. Then the header and the field are refused exactly as on the other fourteen surfaces, and
   `SellerMarketGateCoversTheWholeSellerApiTest`'s first case fails until the route is taken out of
   `OUTSIDE_THE_GATE` — which is how the two halves are kept in step.
2. **The query**: narrow `vendorWiseTaxes` by the markets the token holds, the way the refund family is narrowed —
   by the ORDER's market and not by a column of its own, because an `order_transactions` row carries no market. The
   existing helper is the one the order list uses (`narrowByOrder`), so this is a reuse and not a new rule.

Then the two `RECORDED, NOT WANTED` assertions in the reproducer flip to the assertions their reason strings
describe, in the same commit.

## What is NOT claimed

* This is a market-scope leak **inside one shop's own data**, not a cross-tenant one: the query is bound to the
  caller's own `shop_id`, so no other seller's figures are reachable. That is what makes it a K-09 question rather
  than an emergency.
* The nineteen AI routes were read, not just counted: they are writing helpers over the request's own text and
  images. They carry no market gate and read no market-scoped rows. If one of them is ever given a product id to read
  from the database, it needs the gate, and the first case of the reproducer is what will say so.
* Nothing about the vendor WEB panel is settled here. K-09.1 already records that the panel is unbound because a
  session request carries no principal, and that is a separate piece of work.
