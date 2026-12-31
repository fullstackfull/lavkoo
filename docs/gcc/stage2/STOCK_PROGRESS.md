# Stage 2, package 2.1: correct stock

Branch `claude/stage2-stock`. Rules for who goes on: one test that fails without the repair, sqlite, only the touched folders; guard lists and pinned counts are not edited.

## Done
- A product page (both panels, seller API v2 and v3) and the quantity windows keep what was sold while they were open: `ShelfAsTheFormOpened`, `ShelfCountedByHand::saveTheForm`. An app that posts no `opened_shelf` is judged by the shelf the server gave it to edit.
- An edit in the seller app is saved through the model, so search, price history and stock notices hear of it.
- The cost of a product stays when its page is saved.
- (d577c54d2 holds the three above.)
- Goods received, corrected or written off move the variant and the total alike; where a product has several variants the screen asks which. The seller API takes `variant` on the correction. A return without an order line does not raise the total alone any more; the desk is told to correct the variant.
- Orders to suppliers keep three decimals (migration 2027_04_03_100000, run on MariaDB too).
- (49ba6944a holds the two above.)
- The last piece is kept for who is paying online: `UnitsHeldWhilePaying`, table `checkout_holds` (migration 2027_04_03_100100), 15 minutes, set in the panel under product settings, 0 switches it off. Tried on MariaDB with six at once over three pieces.
- (8aa9c54b4 holds the one above.)
- Deliveries, cancellations, returns and failed orders stand in the figures whoever makes the move; the page of revenue shows what is left after them. `OrderChangedStatus` and `ProductStockMoved` are raised after commit by the writers that have no model (claims, sales, receipts, corrections, courier reports); the visits and the seller's webhooks listen.

- (b4685245d, b4b41dbc3 and the commit of this line hold the one above, with stock given back by a status, a return or an order edit.) The seller's webhooks: `TellTheSellersSystem`.
- A figure of a warehouse (`InventorySyncService`, for M5azn and Torod Point alike), a product that leaves its warehouse and a sheet of goods raise `ProductStockMoved` too, after commit and only for another figure. An importer that saves a new product through its model is told by the model. Notices to waiting customers (a later package) should listen to it.

## Next
- The cost of a product filled from what was received (`PurchaseOrderService::receiveItem`), a field for permitted staff, and with it the margin floor. First settle which answers of the shop carry the cost, and take it only from an order in the product's own money.

## Red (guards; their lists were not edited)
By this package, each asks its keeper for a row:
- `GccMigrationsContractTest` (no change on the way up): 2027_04_03_100000 widens four amounts from two decimals to three.
- `NoSecondStockEngineTest`, `TableOwnershipTest`: `checkout_holds` (units kept while paying, no second stock; owner by product_id).
- `EveryReaderOfTheStorefrontKey...`, `EveryWriterOfAPaidOrDeliveredOrder...`: `TellTheSellersSystem` took over two readings of the observer.
Red with files of stage 1: `EveryAddressThatWritesOnAGet`, `EveryAmountIsWritten...`, `NoJobRemovesAHistoricalRecord`, `LedgerRowsAreAppendOnly`, `TheRedesignLosesNoFunction`, `EveryRefusalOneSideMakesAlone`, `NoWordIsAskedForInASpelling` (1282 of 1281), `TheArabicTextsSpellAWordOneWay`, `ThePanelsWearTheirOwnSources`, and `closed_customer_accounts` in `TableOwnershipTest`.
In `tests/Feature/StaffScope`: two tests of `StaffJobInventoryTest`, `StaffOrderRouteInventoryTest`, `StaffOrderRoutesTest`, two of `StaffScopeDocTest` ask for jobs, a controller and routes this package does not have. Told apart by reading; stage 1 alone was not run beside it.
Folders run at the end and otherwise green: Inventory, Analytics, Refund, Checkout, Fulfillment, Pos, Marketplace. Catalog, Payments and OperationalCosts were run earlier, before the two events.
