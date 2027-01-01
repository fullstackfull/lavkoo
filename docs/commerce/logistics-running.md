# From the order to the settlement, with any company

The part RUNNING of [PROGRAM.md](PROGRAM.md): what happens to goods and money after somebody decided who ships. What stood for OTO is used and not written a second time; OTO's own parcels, pages and figures are as they were. No live account was used. "Simulated" means the companies made up in `tests/Support/Fulfillment`.

## Done

| What | How far |
|---|---|
| A parcel of our own goods with any company: one reference, locks, sent from the queue, a lost answer waits for a person | simulated, two at once on MariaDB |
| The decision kept with the parcel: account, role, service, price, rule, address, units | simulated |
| The kept decisions of an order become its shipments, once; the sweep makes what was not ready | simulated |
| The price of the contract goes with a decided parcel as an estimate, unless the company itself told one; only who may read the costs sees it on the page of the parcel | built, tested |
| The basket divided by owner, place and who brings it; goods of two further accounts of M5AZN, or of two of its services, leave apart | built, tested |
| A road and its cash are asked of the account that carries the goods: in the basket, at the methods of payment and before booking | built, tested |
| Goods from abroad: a parcel of their own, never cash | built, tested |
| Goods nobody cleared for a road wait; a clearance is written on the Places page with what proves it | built, tested, page built |
| Pickup and its change, return, exchange: each asked once, or written down with the number the company gave | simulated, page built |
| Who goes for a return or an exchange is asked of the owner's rules before the company is, for the shared book and for OTO | built, tested |
| Storage billed for no parcel: not decided, not shared, over the parcels of the month, or over the goods by units and days; the shares add up to the bill | built, tested, setting and report drawn |
| What came back is looked at by a person; only sealed units go on sale again | built, page built |
| Each unit counted once, a second image of a shelf never added, an old count stops the sale by a rule | built, page built |
| The stock a warehouse sets, and the item of a channel's order, are read from the list of the account that supplies the product | built, tested |
| Cash of several parcels never exceeds what is left to pay (1,000, of which 300 is paid, gives 700 over two parcels) | built, tested, three decimals too |
| Statements from CSV or Excel, looked at first, counted once, taken back | built, page built; no real file of a company was seen |
| Delivered, taken, received and matched as four facts | built, tested |
| Report by company and account | built; PAGES drew its page |
| Aramex, Mylerz, Bosta and Flextock in the shared book of parcels: units, decision, clearance, cash, steps, statements | simulated; `direct_parcels` and `entrusted_parcels` keep only what the company itself needs |
| Cash collected later without goods is counted, and no later parcel asks for it again | built, tested |
| A parcel a person books from a file: asked for by the same rules, in one file only, waiting for its number | built, tested |

## Half done

- **Decided parcels of OTO.** The decision is kept and the booking asks it, but the parcel itself is made by a person at the page of OTO, which wants facts that no order holds. The companies on the shared book get their shipment by themselves. Where one needs a fact that nobody wrote down (which of its places our warehouse is, the SKU of a product, the place of an address), the parcel waits and says which.
- **A return given to another company** than the one that brought the parcel waits and says so. That company never heard of the parcel, and no connector here takes goods it did not bring.
- **Which batch to take first** is shown to who packs, where batches are written down. Nothing reserves a batch.
- **A closed road in the basket.** `ShippingEligibility` says it while border trade, coverage or the owner's rules are on. With all three off the basket lets the order through, and it is held before booking.

## Next

1. Calls to real companies: they wait for an account and an approval. None was made.

## Switches

All are off. They stand on the Places page of an account (`carrier_desks`): `makes_parcels`, `asks_steps`, `takes_statements`. Switching `makes_parcels` off stops new parcels; those that went out are followed as before. Until the migrations of `2027_09_14` have run, none of the three is offered.

## For who builds a connector

- Put `'money_of_own_goods' => MoneyOfOwnGoods::class` in the entry of the company in `config/fulfillment.php`. Without it `ParcelsOfOwnGoods::isFor()` is false and no parcel of our own goods is made.
- Implement `TakesStepsOfAParcel` where the company documents pickups, returns or exchanges. Without it a person writes the step down with its number.
- A statement read by the connector goes through `StatementsOfACarrier::keep()`, and then waits to be looked at like a file.
- The goods of a parcel are `UnitsOfAnOrder::of($fulfillment)`; the booking reference is `CarrierParcel::$booking_reference` and never changes.

`units_of_own_goods => UnitsOfAnOrder::class` stands beside it: without that the parcels wait as soon as the owner's rules are on.

A company that has to know more of a parcel than the shared book does (a place in its words, a size, a price) names `facts_of_a_parcel`, a `KnowsMoreOfItsParcels`. It is asked outside of every lock, and once more when somebody decides again. `AramexPlanner` and `EntrustedPlanner` are the examples. What only that company asks of a person goes in `BoxOfAParcel::$wishes`.

A company that is worked with by hand gives each parcel to a person through `BookingsByHand::give()`. Nothing else may put a parcel in a file: that is where the rules, the clearance and the money are asked. A number that came without it is taken, and noted as booked.

An adapter that knows beforehand whether its company can be asked for a step, or that needs a reason of a list, implements `SaysWhatAStepNeeds`. `EntrustedAdapter` is the example.

No book of parcels is left beside the shared one and that of OTO, and `UnitsOfAnOrder` reads both. With two companies on one order, cash is collected by both only where `fulfillment.cod.allow_mixed` is on and both accounts are verified.

## For who decides and who draws

- `ShipmentsOfTheDecisions::makeFor(orderId)` makes what was decided and has no shipment yet; it answers what it made and what waits, with the reason. The order calls it from the queue and the sweep calls it again. While the owner's rules are off it reads and makes nothing.
- A parcel given to another company is made again only once the first shipment is cancelled. What a person cancelled is not made again by itself.
- Every booking goes through `ProviderOrderDispatcher`, or for a file a person takes, through `BookingsByHand`, which asks the same and calls `beforeBooking` and `noteBooked`. Its order of questions is: may this account do it and is its road open, are the goods cleared, what is the money, and last the owner's rules.
- `ReportByCompany::of(market, kind, from, until, provider, account)` gives the rows; it chooses and changes nothing.
- `StorageOfAnAccount::in(provider, account, month)` gives the storage of a month: what was billed, `ofParcels`, `ofGoods` by SKU, `daysCounted`, and `whyNotShared()`. The setting is `carrier_desks.storage_shared_by`; null is "not decided". `RowOfACompany::storageOfAnOrder()` stands beside `costOfAnOrder()` and is not in it. **No page shows `ofGoods` and the reason yet.**

## Decided here

1. A difference stays open until somebody writes what proves it. It is never closed by an amount.
2. Taking a statement back writes a zero in the same place of the cost ledger, so that taking it again counts it again.
3. The fees of the company's wallet win over those of a statement for the same parcel; the two are never added.
4. A fee inside a package, or paid through a platform, is shown and not booked.
5. Storage belongs to the month of the day the bill names. A company that bills January on the first of February is shared over February, since no file says which month is meant.
6. Every parcel the account took in the month bears the same part, cancelled ones none. Goods bear it by the units counted on the days they were counted (`carrier_stock_days`, from the first reading on); a day nobody counted is not made up. What goods bear is charged to no parcel.
7. Storage that the wallet and a statement both tell of in one month and currency is the wallet's, and is not added up.
8. A place without a rule works as it always did, and so does a shop without these tables.

## What is not there

- Fees of a statement that name no parcel are shown and not booked as a cost. Storage among them is shared out only in the report, and only where the owner chose how.
- What is not shared out is counted for an account, not for a market, in the report.
- Nothing is written to Odoo. `CarrierStatementChanged` tells that a statement counts or no longer does. Odoo's channels part can read the same file of a company: bring it to one of the two for the costs, not to both.
- An employee limited to some countries cannot open the new pages until the lines below are added. That is closed, not open.

## Lists kept by hand

Not edited. To add, with the reason:

- `docs/gcc/table-ownership.json`, scope `derived`: `carrier_parcels`, `carrier_parcel_units`, `carrier_parcel_steps`, `carrier_returned_units` by `provider_fulfillment_id -> provider_fulfillments.order_id -> orders`; `carrier_statements`, `carrier_transfer_parts`, `carrier_goods_clearances`, `carrier_stock_days` by the account (`provider`, `account_key`); `carrier_statement_lines` by `carrier_statement_id`; `stock_place_rules` by `inventory_location_id`.
- `GccMigrationsContractTest::NOT_EXPAND_ONLY`: `2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country.php`, the shape of `2027_02_22_100100`: two accounts of one country number their items from the same beginning, so the narrow keys would let one overwrite the other. The wide key is added before the narrow one is dropped, each step asks first, and the account defaults to 0, under which every row of older code still collides as it did.
- `PersonalColumns`: `carrier_parcel_steps.note`, `carrier_parcel_steps.reason`, `carrier_returned_units.note`, `carrier_parcels.reason` are words of an employee about goods; `carrier_parcels.address_seal` is a digest and no address; `carrier_statement_lines.identity` is the key of a line in a file.
- `tests/Fixtures/storefront-key-stored-readings.php`: `ReportByCompany.php`, `ordersOf`, 2 readings for the country an order was sold in; and its row among the readers. `ParcelsOfOwnGoods.php`, `refuseTheAccountOfAnotherShop`, 2 readings of the shop of an order, in place of `Direct/DirectParcels.php`.
- `StaffIntegrationRoutes`: every action of `CarrierStatementsController` by `carrier_desk`, like `CarrierMoneyController`. `ParcelStepsController` by the order of the fulfillment in `{id}`, like `ProviderFulfillmentController`. `CarrierStockPlacesController`: `clear` and `withdraw` by `carrier_desk`. `WhereGoodsStandController` stays `unavailable`, for a shelf serves several countries.
