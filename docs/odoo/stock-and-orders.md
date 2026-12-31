# Stock and orders

Part STOCK AND ORDERS of [PROGRAM.md](PROGRAM.md). Code `app/Services/Odoo/StockAndOrders`, tests `tests/Feature/Odoo/StockAndOrders`, tables `database/migrations/2027_07_03_100000_create_the_stock_and_the_orders_shared_with_odoo.php`.

## Where it stands

Passed on the engine's in-memory Odoo over JSON-2, **not switched on anywhere**:

- a place: one shelf of ours that one location of Odoo counts, with a named owner of the balance, the hold, the shipping and the receiving;
- the net figure: ten, two sold, Odoo says eight: eight, however often it says so;
- the longest age of a figure, lots and expiry, damaged goods and goods of another owner apart.

**Next, first step for whoever goes on:** the sales orders, `app/Services/Odoo/StockAndOrders/Orders`.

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

There is no second counter. A figure of Odoo lands in `inventory_location_balances`, and the store's number is worked out from it whole each time.

## How a figure is made

`free in Odoo + units held for customers who are paying − our sales Odoo does not show yet`.

Which sales Odoo shows is looked up one by one, by the sale and its transfers, and kept with the figure (`odoo_counted_units`). It is never guessed from a time or a difference. The promises are read before and after the quantities; if anything moved in between, the earlier figure stays. A quantity that Odoo took off its list is zero only where goods of that product passed the shelf before; otherwise nothing is known and nothing is written. A figure older than the place allows is not sold from, and is kept.

## Switches

Nothing happens until: the engine is open for the domain `stock` (see [engine.md](engine.md)), and a place has every owner named, a longest age, and is opened. Closing it gives the shelf the count it had.

## Decisions, each of which can be taken back

1. Two shops on the same units: a location of their own in Odoo each, or one hold in Odoo. No percentages: nothing would keep them true.
2. One open place feeds a product in the store. Opening takes over only products that are tied, physical, ours, and of no provider.
3. A figure is whole units, rounded down. Kits are not covered.
4. Goods of another owner in Odoo are not sold.
5. A sale of a till is not told to Odoo by itself, so its units stay "not shown yet" until it is.

## Taken from Premier Dash

Nothing.
