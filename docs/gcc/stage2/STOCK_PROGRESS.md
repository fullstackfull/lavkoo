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

- The cost of the goods (`CostOfTheGoods`): goods received write `products.purchase_price`, a weighted average over the units on the shelf, because one dear delivery does not make the cheap units beside it dear. Units whose cost nobody knows say nothing. Only an order in the product's own money, of the same shop, with a cost, has a say; nothing is converted. A product with several variants has one average for all of them.
  - The product page shows it, and takes a typed one, for a role with `operational_costs`, on goods of the house only. A figure nobody typed over keeps what a delivery made of it meanwhile.
  - `LeastMargin`: a percent over the cost, in the product settings, 0 (off) until it is set. After a product is saved or goods are received the same role is told when the cheapest variant, less the product's discount, sells below it. No price is changed and no sale is refused; nothing is asked on a sale or a refund.
  - No migration: the column was there, and the setting is a row of `business_settings`.

## Who is answered the cost
Measured by asking every GET address of the router (`TheCostOfReceivedGoodsReachesNoCustomerTest`); `NothingPrivateReachesAPublicAnswerTest` asks the same with a mark in every column, posts included.
- The key is in the answer and reads 0, because released apps need it (`ProductAsOthersReadIt`): customer API v1 `cart`, `flash-deals/products`, `deals/featured`, `dealsoftheday/deal-of-the-day`, `products/{latest, new-arrival, featured, top-rated, search, details, related-products, best-sellings, home-categories, discounted-product, just-for-you, most-searching, theme-shelf}`, `categories`, `categories/products`, `brands/products`, `customer/order/details`, `banners`; the web `quick-view`; the riders' `order-details`; for another shop, seller API v2 and v3 `products/list`, `products/stock-out-list`, v3 `products/stock-limit-status` and `pos/product-list`.
- The true figure: a shop on its own product, in its own panel and its own app (v2, v3); the staff panel.
- Not at all: pages, feeds, sitemaps, invoices, exports, webhooks. No export of the panel has a column of it.
- The panel's notice of a product that runs out answered the whole product to any employee; it answers the name now.

## Next
Nothing of this package. Open to choose: a cost for each variant (`variation` can hold one), and a report of the profit made with it.

## Red (guards; their lists were not edited)
By this package, each asks its keeper for a row:
- `GccMigrationsContractTest` (no change on the way up): 2027_04_03_100000 widens four amounts from two decimals to three.
- `NoSecondStockEngineTest`, `TableOwnershipTest`: `checkout_holds` (units kept while paying, no second stock; owner by product_id).
- `EveryReaderOfTheStorefrontKey...`, `EveryWriterOfAPaidOrDeliveredOrder...`: `TellTheSellersSystem` took over two readings of the observer.
- `ASilentColumnReadIsRefusedLocallyTest`: a row for `tests/Feature/Security/TheCostOfReceivedGoodsReachesNoCustomerTest.php`; it opens the whole shop, and SQLite reads `json_each.value` of a JSON search as a missing column, as in `NothingPrivateReachesAPublicAnswerTest`, which is on the list.
Red with files of stage 1 or of the people and shops: `ProductCodeLookupGuardTest` (`ProfileGoods.php`), `CiStrictModeSplitRunsEveryDirectoryTest` (`tests/Feature/Profiles`), `EveryAddressThatWritesOnAGet`, `EveryAmountIsWritten...`, `NoJobRemovesAHistoricalRecord`, `LedgerRowsAreAppendOnly`, `TheRedesignLosesNoFunction`, `EveryRefusalOneSideMakesAlone`, `NoWordIsAskedForInASpelling` (1287 of 1281; five came with the pages of people and shops, none with the cost), `TheArabicTextsSpellAWordOneWay`, `ThePanelsWearTheirOwnSources`, and `closed_customer_accounts` in `TableOwnershipTest`.
In `tests/Feature/StaffScope`: two tests of `StaffJobInventoryTest`, `StaffOrderRouteInventoryTest`, `StaffOrderRoutesTest`, two of `StaffScopeDocTest` ask for jobs, a controller and routes this package does not have. Told apart by reading; stage 1 alone was not run beside it.
After the cost: `tests/Unit/Architecture`, `tests/Unit/Ci` and `tests/Unit/Localization` ask for no other row for it.
Folders run at the end and otherwise green: Inventory, Analytics, Refund, Checkout, Fulfillment, Pos, Marketplace. Payments and OperationalCosts were run earlier, before the two events. After the cost: Inventory, Marketplace, Settings and Catalog, green but for the two named above.
