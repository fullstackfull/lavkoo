# Stock and orders

Part STOCK AND ORDERS of [PROGRAM.md](PROGRAM.md). Code `app/Services/Odoo/StockAndOrders`, tests `tests/Feature/Odoo/StockAndOrders`, tables `database/migrations/2027_07_03_100000_create_the_stock_and_the_orders_shared_with_odoo.php`.

## Where it stands

Built, passed on the in-memory Odoo, and verified on a test Odoo 17.0, 18.0 and 19.0 for what the last table says. **Not switched on anywhere.**

- **Stock**: a place is one shelf of ours that one location of Odoo counts, with a named owner of the balance, the hold, the shipping and the receiving. The net figure: ten, two sold, Odoo says eight: eight, however often it says so. Longest age, lots and expiry, damaged goods and goods of another owner apart.
- **Hold**: two shops on the same units keep them in Odoo while a customer pays, with a stated answer when Odoo is silent.
- **Sales**: each order is told as one `sale.order`, its total compared with what the customer pays before it is confirmed; changed and cancelled under the settings of the shop.
- **Deliveries**: each part of a split shipment and what waits is a row of its own; the number of the parcel reaches the order, and no second shipment is made.
- **Returns**: with quantity and condition, both ways, bound to the movement that took the goods there. Money given back moves no goods.
- **Orders that begin in Odoo**: only with the mark of the shop's channel, else not read; in doubt they wait for a person.
- **Matching** (kind `sales`; the invoices and the money of the orders are the kind `order_documents`) and the financial events `sale.order_placed`, `stock.cost_of_goods_sold`, `stock.value_lost_or_found`.
- **Panel**: shelves, one shelf, sales, deliveries, what was set aside. Accounting → Odoo → Stock and orders, permission `operational_costs`.

**Next, first step for whoever goes on:** read `OnARealOdooTest`, then try a marked order of Odoo and a hold of two shops on the lab; the lab has no field for the mark yet.

## Who owns what today

| balance or stage | owner | where |
|---|---|---|
| what the store sells from | the shop | `products.current_stock` and `qty` in `products.variation`; taken when the order is placed (`OrderManager::addOrderDetailsData`), given back by `order_details.is_stock_decreased` |
| a product assigned to Torod Point | Torod, while its synchronisation is on and fresh | `ProviderStockOwnership`, `InventorySyncService` |
| a product of M5AZN | M5AZN, by its own flow | `InventorySyncService` |
| what a marketplace may sell | the shelf, less the holds of store and marketplaces and the reserve | `PoolNet`, `ReservationService`, told through `StockEventOutbox` |
| goods at a marketplace (FBA, FBN) | the marketplace | `inventory_locations.source_of_truth = channel` |
| units of a customer who is paying | the shop | `UnitsHeldWhilePaying`, `checkout_holds` |
| batches and expiry | the shop | `ProductBatch`, `BatchesFollowTheStock`, first expired first out |
| the order of a marketplace that we ship | the marketplace's order; ours is made from it | `ChannelOrderMaterializer`, `external_order_mappings.order_id` |
| shipping | the provider of the product | LogesTechs is a carrier and keeps no balance |
| goods that come back | the shop | `ReturnLogisticsService`; money given back never restocks |
| **a shelf opened for Odoo** | **Odoo** | `odoo_stock_places`, `inventory_locations.source_of_truth = odoo` |

**The owner's rule for all shops (2027-01-01): the shop counts its goods, sends them and takes them back; Odoo is told.** So no shelf has to be opened. Opening one stays possible and is the exception. What no shelf of Odoo feeds:

- a sale is not held because Odoo has too few units; only a delivery that left here and is short there is shown to a person (`left_here_short_there`);
- its delivery is done in Odoo when it has left here, and its return goes back the way it left, with the kind of receipt that Odoo names on the delivery (`return_picking_type_id`). Damaged goods wait for a person, for no place for them is named.

There is no second counter. A figure of Odoo lands in `inventory_location_balances`, and the store's number is worked out from it whole each time.

## How a figure is made

`free in Odoo + units held for customers who are paying − our sales Odoo does not show yet`.

Which sales Odoo shows is looked up one by one, by the sale and its transfers, and kept with the figure (`odoo_counted_units`). It is never guessed from a time or a difference. The promises are read before and after the quantities; if anything moved in between, the earlier figure stays. A quantity that Odoo took off its list is zero only where goods of that product passed the shelf before; otherwise nothing is known and nothing is written. A figure older than the place allows is not sold from, and is kept.

## How a sale is told

`RecordsSales` records the event in the transaction of the order; `TellsSales` reads the order as it is now and brings Odoo there. The prices are ours, each discount is a line of its own, and nothing is left to a price list of Odoo.

- **Lines**: every line of the sale is tied to its line in Odoo (`order`, line = `order_details.id`; `channel_order`, line = `external_order_lines.id`), read back after each write by the reference in the last row of its description (`name`, the one field all three releases have). The delivery is the line `shipping`, a discount `discount-1`, `discount-2`, `discount-invited`, and on a marketplace's order `discount-<line>`. An edit writes a tied line in place; a line that is gone here stays there with no units. Where two lines of an older sale say the same, or somebody copied a line, the sale waits as `lines_not_matched` until a person writes the reference, which the page shows, into the description; `odoo:note-sales` looks again each hour.
- **Sales sent before lines had references** are found by `odoo:note-sales` and tied by product, units and price, without a second sale.
- **For the invoice**: a discount is a line of the sale, so an invoice that tells the goods net of it has to name that line too, in a row of zero (`sale_line_ids`, quantity 1). Otherwise Odoo keeps the sale `to invoice`.
- **Taxes**: our own tax where it is tied to one of Odoo (`tax` in [SHARED_NAMES.md](SHARED_NAMES.md)); else what the [tax part](taxes.md) decided of the same sale; else the setting for a sale without a recorded tax. What none of them answers holds the sale, and that is also what happens where a shop says nothing.
- **Confirming**: as soon as it is placed, where a shop says nothing else (owner, 2027-01-01); or when paid, or never. Before it, the total of Odoo must be that of the customer, to the decimals of the currency; the allowed difference is nothing until somebody types one.
- **A confirmed sale changed or cancelled here** is changed or cancelled there, where a shop says nothing else (owner, 2027-01-01). Goods that left are never cancelled. A sale that has an invoice is not written again and waits (`changed_after_it_was_invoiced`). One that is cancelled then is cancelled there too, its invoice stays, and the documents write the credit note once the money went back.
- **Which sales**: all of them (owner, 2027-01-01): of the shop, of sellers, of tills and of marketplaces. Each of the last three has a switch to leave it out. A sale of a marketplace names no tax of ours: it waits until the tax part or the accountant said which. Its invoice is not written here. A seller's sale, at a till too, waits until the page of choices says whose it is (`seller_policy_not_set`): one our company sells is told, one sold for the seller is no sales order, and the documents write its receipt.
- **An order made to fulfil a marketplace's order** goes under the marketplace's order (`channel_order`), so it is never a second sale.
- **From Odoo** nothing moves the status of an order, a payment, a refund, a shipment or a message. What a person did to our sale there is shown and not followed.

17.0 rounds a price to two decimals until its setting `Product Price` is raised; a shop with three decimals is then held by the comparison of the total, not told wrongly.

## Switches

Nothing happens until: the engine is open for the domain `stock` (see [engine.md](engine.md)), and a place has every owner named, a longest age, and is opened. Closing it gives the shelf the count it had.

| ability | switch | off |
|---|---|---|
| sales told | domain `sales`, and its day of beginning | no event is told |
| confirming, changing and cancelling in Odoo | settings of the sales page | they follow the owner's rule, and nothing is told while the domain `sales` is off |
| deliveries, returns | domains `fulfilment`, `returns`; the steps `send_delivery`, `receive_return` each have their own | nothing is validated in Odoo |
| hold in Odoo | the place says `central_hold` | our own hold alone, as today |
| orders from Odoo | mark and value typed, and "make orders" | not read; with a mark alone they wait for a person |

A sale, a return or a payment that came to nothing goes on when its note for Odoo fails: the failure is reported, and `odoo:note-sales` finds within the hour what was not noted. Only a deadlock or a lost connection inside the shop's transaction is passed on, for the transaction is gone already and has to begin again (`Support/BesideTheSale.php`).

Commands, each doing nothing while no place is open or no sale is told: `odoo:read-stock`, `odoo:note-sales`, `odoo:let-holds-go`.

## Decisions, each of which can be taken back

1. Two shops on the same units: a location of their own in Odoo each, or one hold in Odoo. No percentages: nothing would keep them true.
2. One open place feeds a product in the store. Opening takes over only products that are tied, physical, ours, and of no provider.
3. A figure is whole units, rounded down. Kits are not covered.
4. Goods of another owner in Odoo are not sold.
5. A ticket of a till is a sale of its own, and the one invoice of the day names its lines. Where the step `send_delivery` is closed, Odoo keeps such a sale `to invoice`, for its goods have not left there. Where a shop leaves the tills out, their units stay "not shown yet".
6. A hold in Odoo is a reserved transfer, not a sale. Four seconds to ask, ten in all; without an answer the units are refused, or sold down to the margin that was typed.
7. An order that began in Odoo is made only where a shelf of Odoo feeds its goods, and only for a country that orders record.
8. The number of a parcel that Odoo gives for an order of a marketplace is shown, and not sent on to the marketplace by itself.
9. An employee who is limited to a country or a company does not see these pages: they show the whole connection.

## What was tried on a real Odoo

`OnARealOdooTest`, on the lab of [lab/README.md](lab/README.md), company with three decimals. It is skipped where no lab is named.

| tried | 17.0 | 18.0 | 19.0 |
|---|---|---|---|
| ten, two sold, told, confirmed at 3.409, sent in two parts: eight all along | passed | passed | passed |
| cancelled: units free again, once | passed | passed | passed |
| sent and received by the shop, one good and one damaged, no credit note | passed | passed | passed |
| units kept while paying, refused to the other shop, given back | passed | passed | passed |
| two lines alike, one added, one taken off, then changed after it was confirmed: each keeps its own line | passed | passed | passed |
| a sale sent before lines had references: tied later, one sale | passed | passed | passed |
| the same with two lines alike: held, named by a person, confirmed | passed | passed | passed |
| an invoice on the lines: it is in `invoice_ids`, and `invoice_status` is `invoiced` | passed | passed | passed |
| the shop counts, no shelf opened: told and confirmed at once, changed, sent, one returned | passed | passed | passed |
| invoiced, then changed: waits; then cancelled: cancelled there, the invoice stays posted | passed | passed | passed |

`AnOrderIsSoldSentInvoicedAndPaidTest` takes one order through this part and the documents together, on the simulator of 17.0, 18.0 and 19.0: sold, sent, invoiced, paid, and still one of each when told ten times over. The invoice names every line of the sale, the one of a discount too, and nothing is left to invoice. An order cancelled after its invoice is cancelled there and has its credit note.

Found there and repaired: the movement of a return has to name the line of the sale, or Odoo goes on counting the goods as delivered.

The last four pass on the simulator of each release too (`TheLinesOfASaleTest`), with a lost answer.

19.0 was asked over JSON-2, the two before it over XML-RPC. The tests of this folder also pass on MariaDB 10.11 and MySQL 8.0 with `ONLY_FULL_GROUP_BY`.

Only on the in-memory Odoo: lots and expiry, goods of another owner, tracking numbers (the lab has no `delivery` module), orders that begin in Odoo, matching.

## Lines proposed for the lists kept by hand

The guards are red and were not touched. A schedule of this part exists only while a place is open, so the counts of the schedule do not move for it.

| list | line |
|---|---|
| `docs/gcc/table-ownership.json` | `odoo_stock_places`: `warehouse`, by `location_id`. `odoo_counted_units`, `odoo_stock_holds`: `derived`, by `place_id -> odoo_stock_places.location_id`. `odoo_set_aside`, `odoo_deliveries`: `derived`, by `scope_id -> odoo_scopes.legal_entity_id` |
| `NoSecondStockEngineTest` | the migration `2027_07_03_100000_…`: it keeps who counts a shelf and which sales a figure holds already; the figure itself is in `inventory_location_balances` |
| `OrderCreatorRegister::CREATORS` | `app/Services/Odoo/StockAndOrders/Orders/MakesOrdersOfOdoo.php`: `RECORDS_ITS_MARKET`, `NOT_A_NEW_SALE`, because Odoo has confirmed the sale already |
| `PersonalColumns` | `odoo_set_aside.reason`, `odoo_stock_holds.reason`: a code of ours, never the words of a person |
| `ACompanyIsWrittenFromItsCountryTest` `SOURCES` | `Orders/SalesOfTheShop.php`: the company recorded on the order, or that of the marketplace's account |
| the same, `READS_ONLY` | `Fulfilment/DeliveriesFromOdoo.php`, `Orders/RecordsSales.php`, `Orders/SaleOfTheShop.php`, `Matching/OrdersToMatch.php`, `Returns/RecordsReturns.php`: they carry that company to the event and write it on no row of ours |
| readers of the storefront key, and `storefront-key-stored-readings.php` | `Orders/SalesOfTheShop.php` `ofAMarketplace` 1, the shop of the account; `Panel/ShelfPages.php` `scopes` 1, the shop of the scope, shown as a name |
| `StaffOrderInventory` | `SaleSettingsController`, `SetAsideController`: closed to an employee who is limited to a market |
| `StaffProductInventory` | `ShelfController`: the same |
| `docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md` | the twelve addresses `admin/odoo/stock-and-orders…`, each `unavailable` |
| `StaffSliceSixScreensTest` | three controllers more |

## Taken from Premier Dash

Nothing.
