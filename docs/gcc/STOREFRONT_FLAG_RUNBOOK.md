# Storefront flag runbook (GCC-02/03, GCC-11)

What an operator needs to know before `GCC_STOREFRONTS_ENABLED` is turned on, and how a country is switched off afterwards. Written from the
code of the draft stack #47, #48, #49, #50 and #53, and from the second and third independent reviews of it (every finding reproduced by
running it). Nothing here has been run on the pilot server or on production.

## What the flag is

`gcc.storefronts.enabled` (env `GCC_STOREFRONTS_ENABLED`, default `false`). While it is false every request is the Saudi storefront, no query
mentions `storefront_country`, no cache key changes, and the code does not read the storefront configuration: a missing, stale or wrong
`gcc` config falls back to the built-in Saudi storefront instead of failing. While it is true the same configuration is validated, and a
broken one fails the request loudly.

Each product row belongs to one country (`products.storefront_country`, default `SA`). Price, stock and availability live on the row, so they
are that country's own. A storefront request is narrowed to its country's products and cart rows; the admin, vendor and seller panels, the
seller APIs (`api/v2`, `api/v3`), queues and the console are never narrowed and see every country.

## Before turning it on

1. **Migrations have run**: #38, #43 and #47. The products migration adds one column, `storefront_country CHAR(2) CHARACTER SET ascii
   COLLATE ascii_bin NOT NULL DEFAULT 'SA'`, and no index (see "The column has no index" below). **Both engines are measured now, including
   the pilot's: the column is metadata on each of them and no table is rewritten** -- see "What the ALTER costs on each engine in use"
   below for the figures and the jobs they were read in. Before scheduling the ALTER on the pilot, read `@@version` and
   `@@lock_wait_timeout` on the server itself, and rehearse it on a staging copy. `@@alter_algorithm` is MariaDB's and MySQL 8 has never
   had it (measured: MySQL 8.0.46 answers that it has no such variable), so read it only where it exists.
2. **The stack and the search fix are merged in order**: #46 first (translated-name searches and the search category filter must go through
   `Product::active()`, which is what narrows them), then #28, #37, #38, #39, #42, #43, #47, #48, #49, #50, #53. The independent fixes #54
   (cart row ownership), #55 (referral first order) and #56 (payment hook state) do not depend on the stack.
3. **The admin and seller tools are country-aware (GCC-14).** They are unbound and list every country's products together, and nothing sets a
   product's country yet. Do not enable the flag with a non-Saudi product present before that work exists.
4. **The legal texts of every country that will sell are approved** (#42, #49). The sale routes refuse a storefront whose texts are not
   approved; the Saudi storefront is grandfathered.
5. **Currency is decided (GCC-05).** This stack separates products, prices and stock by country; it does not change how an amount is shown.
   Prices are stored in a base currency and converted for display with the session's currency, which is the system default currency unless the
   visitor picks another one. GCC-05 is a separate stack of draft pull requests behind `GCC_STOREFRONT_CURRENCY` (off by default). Slice 1: a
   storefront other than the default one reads its own currency, as stored, with its own symbol and decimals, and may not sell until that
   currency exists (`docs/gcc/GCC-05-STOREFRONT-CURRENCY.md`, `php artisan gcc:storefront:currency-readiness`). Slice 2: an order records its
   storefront, currency and rate (an additive migration of `orders`). Slice 3: a payment the gateway cannot take in the storefront's currency (and
   any currency with three decimals, until a gateway is verified for it) is refused before it starts. Slice 4: the admin product screens work in the
   money of the product's country (a price typed for Kuwait is saved as typed). Slice 5 is not built, and slice 4 leaves the bulk import and bulk
   price tools, coupons, shipping costs and promotions: wallets have no currency of their own and invoices, e-mails and exports do not read the
   order's record yet (see `docs/gcc/audits/2026-11-16-price-stock-map/`). Do not turn the storefronts on with a non-Saudi catalog before they land.
6. **Run `php artisan cache:clear` once**, after the migration is deployed and again every time the flag is flipped, in either direction. (The switch in the panel, Storefronts > selling in several countries, does it itself.)
   Products cached by the previous release do not hide the new column from JSON (`$hidden` is part of the cached object), and the
   per-storefront copies written while the flag was on are not cleared by a product edit made while it was off, so they would be served again
   after the next flip.

7. **The company that sells (GCC-13) is registered.** A separate, additive stack behind `GCC_LEGAL_ENTITIES` (off by default): each country has one
   legal company in the `legal_entities` table, which ships empty, and an order of a storefront is stamped with that company and a frozen copy of its
   identity. Fill it with `php artisan gcc:legal-entity:upsert` from the facts the owner supplies, check it with `php artisan gcc:legal-entity:list`, and
   read `docs/gcc/GCC-13-LEGAL-ENTITIES.md` (the invoice does not print it yet; `GCC_LEGAL_ENTITIES_REQUIRED` makes a missing company stop a storefront from selling).
8. **Push topics.** Ask which build of the customer app is the oldest supported one. While it still holds only the old topic, switch
   `GCC_NOTIFICATION_DEFAULT_MARKET_ALSO_ON_THE_PLATFORM_TOPIC` on together with storefronts, or Saudi customers on that build stop hearing
   Saudi broadcasts; switch it off when no supported build does. A build from before December 2026 does not hear its market's own topic.

## What the ALTER costs on each engine in use

Item 1 above carried one figure, taken by hand in a review on MySQL 8.0.46, and the sentence beside it read that MariaDB 11.4.2 -- the
engine the pilot server runs -- had never been run with this migration. The engine that had not been measured was the one the ALTER would
be scheduled on. Both are measured now, by a job, so each figure below cites a log anyone can open:
`.github/workflows/ci.yml`'s `alter-time-measurement` runs `docs/gcc/tools/measure_alter_time_on_this_engine.php` on every engine this
workflow starts a database on. Ask for it in Actions > CI > Run workflow, with "Also measure the storefront-flag ALTER" ticked.

The table it measures is built to the shape item 1's reading was taken on -- **200,000 rows, 62 columns, 15 indexes** counting the primary
key, which the engines store as 261 MiB and 332 MiB -- with the selective seller index and the three category indexes among them and index
values scattered per row, so building an index is the work it would be on a real catalogue. The statement it times is the one the migration
issues:

```sql
ALTER TABLE products ADD `storefront_country` CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'SA'
```

Three readings per engine, because none of them is legible alone: the statement **as the migration writes it**, which is what an operator
runs; the same statement with **ALGORITHM=INSTANT**, which answers whether the engine can add the column without rewriting the table (a
refusal there would be the answer and not an error); and with **ALGORITHM=COPY**, which is what that rewrite costs on the same table --
without it a reading of a few hundredths of a second says "a fast disk" as readily as "nothing was rebuilt".

| Engine | As the migration writes it | ALGORITHM=INSTANT | ALGORITHM=COPY | `@@lock_wait_timeout` | `@@alter_algorithm` | Read in |
|---|---|---|---|---|---|---|
| MySQL 8.0.46 (`mysql:8.0`) | **0.109 s** | 0.087 s | 8.129 s | 31536000 | no such variable | run 48152157354, job 147791378902 |
| MariaDB 11.4.2 (`mariadb:11.4.2`) -- the engine the pilot server runs | **0.004 s** | 0.004 s | 11.396 s | 86400 | `DEFAULT` | run 48152157354, job 147791378931 |

**What the two columns on the right of the figures mean for an operator.** Neither engine rewrote the table: the statement an operator will
run came in at a tenth of a second on MySQL and four and a half milliseconds on MariaDB, against 8.1 and 11.4 seconds for the same table
rebuilt on purpose -- 74 times and 2,553 times. `ALGORITHM=INSTANT` was accepted on both, which is the engine saying so itself rather than a
timing being read as proof. The lock each engine will wait for a metadata lock differs by four orders of magnitude (a year against a day),
which is worth knowing before scheduling anything on a busy table, and `@@alter_algorithm` exists only on MariaDB.

**What this does not answer, said rather than left to be assumed.** The table is built to the shape of this platform's `products` and is not
restored from it: the structure-only copy of the real Saudi schema is P0-C and is not available to this programme, which is why
"migrations are rehearsed on a structure-only snapshot of the real Saudi schema" and "each step is rehearsed on a disposable copy" are still
open criteria. What a measurement of this shape settles is the engine's half of the question -- whether adding this column rewrites 200,000
rows or writes one line of metadata -- which is the half an operator needs before scheduling it. A figure from a runner is not a promise
about a server whose own variables nobody has read.

The index question of the next section is **not** answered here. The plans that made the first version of this migration drop its index were
read on MySQL 8.0.46 and MariaDB was never measured for them, and that is still true: this job times the ALTER and reads no query plan.

## The column has no index

The first versions of #47 added an index on the column. The third review measured the one that was kept, `(storefront_country, id)`, on
MySQL 8.0.46 with 200,000 products: with the flag on the optimizer merged it with the selective seller and category indexes, even while every
product was Saudi, so a vendor's product list went from 7 ms to 102 ms, a category list became 5 to 6 times slower, and every count behind a
paginated list 1.6 times slower. With `index_merge_intersection=off` the plans were the flag-off plans again, which is why it was the index
and not the filter. MariaDB 11.4.2 was not measured. The migration therefore adds the column only.

What that leaves: an id-ordered public list (`ORDER BY id DESC LIMIT 20`) of a storefront whose products are older than another country's
import steps over the newer foreign rows before it finds its own. Measured earlier on the same table: 1.9 ms became 281 ms, and page 100 of the
list 8 ms became 337 ms, when most of the newer rows were another country's. Nothing is lost while every product is Saudi.

When the first non-Saudi catalogue is about to be imported, read the plans on a copy of the real data (the shop page, a vendor page, a
category page, the search page, and the count behind each). Add an index only if a list is slow, and read the plans again afterwards:

```bash
php artisan migrate --path=database/prepared/2027_03_13_100900_index_products_by_storefront.php
```

That file stands outside `database/migrations`, so no release runs it. If a list became slower, take the index away again with
`php artisan migrate:rollback --path=` and the same path, before any other migration is run.

Rolling the products migration back drops an index of that name if one exists.

## Opening one market

A market is opened from the panel once `GCC_LIFECYCLE_OPENS_A_MARKET` is on; it ships off, and until then the configuration alone says which
markets can be reached. Turning it on opens nothing by itself, except a market whose record already says active: read
`php artisan gcc:storefront:state <CC> status` for each of the five first. Then, for the one market:

1. Admin panel, Storefronts: its card lists what it still needs. Its legal texts, their review and the decision about its tax are recorded there
   or with their own commands; none of them is written by this step.
2. Mark it ready, with a reason.
3. Activate it, with a reason and where the approval is written down. Visitors and the apps reach it from the next request, and queue workers
   from their next job. No other market changes.
4. Run `php artisan channels:inventory:ensure-market-locations`, which names the markets that need a stock location, and with `--apply` makes them.

To close it, pause it from the same card. Browse only shows it and sells nothing. Maintenance answers its pages with the maintenance message and
a way to the other stores, and serves earlier orders, refunds, payments and help. Redirect sends its visitors to the default store. Resuming
opens it again. With the switch off, a card that says active also says that no visitor can reach the market.

## Switching a country off

**Set the country inactive** (`gcc.storefronts.countries.<CC>.active` false). Every storefront stays narrowed: the Saudi storefront still
shows none of that country's products, and a visitor who asks for it is served the default storefront. A payment that was started in that
country is still finished there, also if its entry was deleted from the configuration in the meantime (the recorded code is bound without
the entry). Deactivate rather than delete while the country has products, so that its path and currency stay on record and the products it
owns can still be told from a typo (the query under "What to watch" lists the codes that are not configured).

**Do not turn the flag off once another country has products — and after the owner's decision of 2026-11-24 that is a rule, not advice**
(`docs/gcc/DECISIONS.md`). The flag off means legacy mode, so the Saudi behaviour stays exactly what it is and **nothing is narrowed**: the
moment a second market holds rows, every country's products appear in every list, the cart accepts them and they are priced in the wrong
currency. The flag is therefore **not a kill switch**. A market is closed by its own country setting and its lifecycle, which the section
above describes, and `php artisan gcc:storefront:safety` says whether the platform is in that state at all — it exits 1 when it is, so a
deploy step can gate on it, and the actions that would OPEN a market (`gcc:storefront:state <CC> ready|activate`, and the same two buttons in
the panel) refuse while it holds. Pausing, resuming and switching a country off never refuse: they are the way out. A payment started in another country and finished after the flag
is off is built from every checked cart row, so before the order-time rule its order could exceed what was paid (reproduced: paid 275, order
375). It no longer can: an order whose checked rows belong to two countries is refused before anything is written (`OneSellingCompanyPerOrder`,
always on), because no company may invoice another company's sale. The customer is then left paid with no order, which a refund settles and
which is why this is still not a kill switch. The catalogue behaviour is pinned by `StorefrontKillSwitchTest` and the order-time rule by
`StorefrontCheckoutSingleCompanyTest`.

The rule holds at every writer, not only at the checkout, because four of them never call `OrderManager::generateOrder()`:

| writer | what its lines come from | how it refuses |
| --- | --- | --- |
| `Admin\POS\POSOrderController::placeOrder` | a session cart | the screen's own error toast, nothing written |
| `Vendor\POS\POSOrderController::placeOrder` | a session cart | the screen's own error toast, nothing written |
| `RestAPI\v3\seller\POSController::place_order` | a request payload | `422 order_mixes_selling_companies` |
| `SalesChannels\Dispatch\ChannelOrderMaterializer` | a channel order's lines | the dispatch is blocked with `reason_code = order_mixes_selling_companies` and is **not** retried |

A point-of-sale sale is a sale, so a till holding two countries' products sells neither of them on one receipt; each country's products can
still be rung up on a receipt of their own. A channel order that mixes two countries is not retried, because it will never stop mixing them:
the dispatch row carries the reason and waits for a person. Pinned by `PosSingleCompanyTest` and `ChannelOrderSingleCompanyTest`.

No writer is left open, and no money is either. A sale paid from the customer's wallet used to be debited before the products were read, so
every refusal that follows took the money and wrote no order: a wallet balance of 1,000 became 650 with zero orders and zero lines. That
ordering was the tills' own and predates this rule — the seller app's out-of-stock refusal sat behind the same debit, and lost 100 the same
way — so the debit now runs after every refusal and before the first write at all three tills. A refused sale leaves the balance where it was
and writes no wallet transaction; a lawful one debits exactly once. Pinned by `PosSingleCompanyTest`.

**What "a refusal costs nothing" covers, and what it does not.** It covers the refusals in the table above and the seller app's own
out-of-stock refusal: each leaves the balance where it was, writes no order and takes no stock. It does **not** mean the panel tills refuse a
line they cannot fill — **they do not refuse one at all.** A line for 99 units of a product holding 10 is sold at both the admin and the
vendor till: the order and its line are written, `current_stock` is **floored** 10 → 0 rather than going negative, and a wallet-funded sale is
debited in full. Measured at both tills, identically on this head and on `20032ba0`: toast `success`, 1 order, 1 line, stock 10 → 0, balance
1,000.00 → 900.00, one wallet transaction, debit 100.00. Only the seller app's till compares the quantity with the stock. This oversell path
is **named here, not fixed**: it predates this rule and is untouched by it, and changing it decides what an operator at a counter sees when
the shelf disagrees with the screen — a reviewable change with its own inventory consequences.

**A wallet payload with no lines writes a lineless order and is charged for it.** At the seller app's till the debit's condition reads the
payment method and the customer, not the payload, so a payload whose `modified_cart` is empty is still charged: an order row with **no
lines**, balance 1,000.00 → 900.00, one wallet transaction, debit 100.00 — measured identically on this head and on `20032ba0`. That is a
**preserved defect, not a feature.** The debit was moved to sit after every refusal, and this path charging exactly as it did before is what
makes the move behaviour-preserving rather than a change of what a lineless payload costs. It is pinned by `PosSingleCompanyTest`, so
collapsing the two conditions back into one is caught. What a lineless payload *should* answer is a separate change.

The rule reads the two halves of the selling scope apart — country against country, company against company — because a row says nothing
about a half it leaves null. That is the only state a backfill filling `legal_entity_id` row by row can be observed in: one product carrying
a company, the next not yet reached. Reading the halves as one joined string refused those two Saudi products as if they were two selling
companies', which would have refused live Saudi orders at every till, at the customer's checkout and at the channel dispatcher (where a
blocked dispatch is never retried) for the whole length of the migration. The half-backfilled state is pinned as allowed at all three tills,
at the customer API, on the checkout page and at the materializer.

The rows judged are the rows written, at four of the five writers: both panel tills and the materializer read each product once, and
`generateOrder()` asks the rule again inside its transaction, on the rows it locked, because `addOrderDetailsData()` re-reads each product
under that lock and writes the line from what it finds. The seller app's till still re-reads each product in its write loop, so a product
moved between the two reads would be judged on the old row and invoiced from the new one. That is left as it is on purpose: its write loop
does a read-modify-write of the `variation` JSON column per line, so two lines of one product rely on the second read seeing the first line's
write, and handing it one shared row would lose a variant's stock. Nothing in `app/` writes `products.storefront_country`, so no in-tree path
can move a product's country mid-call; it needs an operator's own SQL or a future "move product between countries" feature, and that feature
must fix this loop.

Rolling the products migration back is refused while a product of another country exists, because dropping the column would merge the
catalogues for good.

## What to watch

```sql
-- how many products each country has
SELECT storefront_country, COUNT(*) FROM products GROUP BY storefront_country;

-- products no storefront can show: the code is not a configured country (an import, a typo, a copy made by hand)
SELECT id, storefront_country FROM products WHERE storefront_country NOT IN ('SA','AE','KW','QA','BH','OM');
```

The column is compared byte for byte on MySQL and MariaDB (`sa` is not `SA`), as it is in PHP. Nothing in the application writes it yet, so a
value outside the six codes can only come from a direct write or from the future copy-to-country tool, which has to validate against
`gcc.storefronts.countries`.

The order-time rule reads the same column the same way, so a hand-written `sa` or an empty string makes **two** selling scopes out of one
catalogue, and a checkout holding both is refused — a live Saudi checkout among them. Keep the column NOT NULL as the migration creates it
(`char(2)` default `SA`): a row whose code is null names no scope and is not judged at all, so making it nullable would quietly stop the rule
judging those rows. Both readings are pinned by `StorefrontCheckoutSingleCompanyTest`.

## How a request is served

The storefront comes from, in order: an explicit `?storefront=`, the `X-Storefront` header (exactly one value), the first path segment, the
default country. The customer app sends the header on every API call while its own flag is on, including `POST /api/v1/digital-payment` and
`/api/v1/add-to-fund`, so a payment records its storefront without any change to the WebView it opens afterwards. A gateway callback carries
no storefront at all; the order is built in the storefront recorded with the payment (`PaymentStorefront`). Every route of
`routes/rest_api/v1/api.php` answers with `Vary: X-Storefront` while the flag is on (the module routes registered under the same prefix, the AI
auction auto-fill and the tax module, read no catalog and say nothing).

## Known limits (not defects of the stack)

- No storefront picker exists in the website or the apps. Path prefixes and the header are the only way in.
- Orders carry no country. It follows from their lines (`order_details` to `products.storefront_country`); a product never changes country.
- Wishlist and compare adds accept another country's product id and store a row for the customer's own list; they are not shown in another
  storefront. The quick view answers HTTP 500 for an id the storefront cannot see (it did so for hidden products already).
- No storefront serves a till, so the three tills do not carry `storefront.sellable`. Each asks `PointOfSaleSaleRule` about the goods on its
  counter instead, which refuses a new sale in a market that may not sell (I2-09; `GCC_SALE_GATE_AT_THE_TILL`, on as it ships).
- The marketplace order materializer and the sales-channel webhooks stand outside the sale gate, declared so in `OrderCreatorRegister`: the
  marketplace has already sold the order. One placed before its market was stopped is an obligation and is processed to the end. One placed
  after the stop is neither shipped nor refused by itself but held for a person, behind
  `gcc.sales_channels.dispatch.an_order_placed_after_the_stop` (off as it ships, and until it is on such an order is dispatched like any
  other).
- Stopping a market withdraws nothing from a marketplace. A listing already there stays on sale until somebody withdraws it or sets it to
  zero at that marketplace, so orders go on arriving after the stop.
- Currency display, an order's own currency, tax by country and three-decimal currencies (KWD, BHD, OMR) are separate work (GCC-05); see the
  first step above. A product row is not converted from one country's price to another's, but nothing yet makes a country's amount display in
  that country's currency.
- The link in an abandoned-cart email carries the storefront the cart was made in, and the first page it opens is served from it. The website
  has no storefront picker yet, so the next click goes back to the default storefront.
- The auction module's products carry no country.
- `storage/logs/order_generate_test.txt` is written by the payment hook on every paid order (customer id, guest id, address id, order ids).
  It is debugging that was never removed and should be.
