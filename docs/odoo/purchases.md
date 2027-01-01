# Purchases, supplier bills and goods a supplier sends straight to the customer

Part PURCHASES of [PROGRAM.md](PROGRAM.md). In the shop: `app/Services/DirectSupply`. To and from Odoo: `app/Services/Odoo/Purchases`. Pages: `/admin/odoo/purchases`. Tables: `database/migrations/2027_07_05_100000_create_goods_sent_by_the_supplier.php`. Tests: `tests/Feature/DirectSupply`, `tests/Feature/Odoo/Purchases`.

## Where it stands

Every switch is off in every shop. Not switched on in production.

| | |
|---|---|
| stood before | suppliers, purchase orders into our own stock, invoices and the cost ledger, cost layers, providers that ship for a supplier |
| built, passed on the simulator | where the goods of a line come from; agreements; one request for each supplier; what was sent, delivered and returned; bills, credit notes and their division; claims; the supplier's account; closed books; the margin of a line; the pages; requests, bills and shipments told to Odoo and read from it |
| built, passed on the simulator of 17.0, 18.0 and 19.0 | the tax of every line of a bill by the rules of the company; an order and a bill whose answers were lost stand there once |
| verified on a test Odoo 17.0, 18.0 and 19.0 | the order Odoo's own rule makes is tied, confirmed and billed without a second one or a unit on our shelf; the order the shop makes goes straight to the customer and can be taken back; a bill typed in there is found |
| not built | see *Not covered* |

**First step for whoever goes on:** a default supplier of a product. It needs `purchase_terms` of request #302; read it in `SourcesOfLines` as a suggestion a person confirms, never as an answer.

## How it goes

1. An **agreement** says whether the shop buys and sells or only mediates, from which day, for which company, country, channel and account, and who sends the request: the shop or Odoo. One person writes it, another approves it.
2. Each **line of a sale** is given its source. A line from a supplier never takes or makes a cost layer; one that had taken one gives it back.
3. **One request** is made for each supplier. Pressing twice, or two people at once, makes no second one.
4. The supplier's number, acceptance, shipment, tracking, delivery and return are kept. Our stock does not move.
5. The cost is *estimated, waiting for the supplier's bill*, or unknown when nobody said it. It is never nothing, and no bill is made up.
6. A **bill** comes by file, by paste, by hand or through `SupplierBills::receive()`. Its lines are divided over requests; the parts never exceed the line or the units asked for. Approval makes the cost actual.
7. Going to Odoo, the tax of every line of the bill is asked of [the tax rules](taxes.md), direction Purchase. With `decide` on, the answer is kept and nothing else changes. With `hold` on as well, the taxes of the rules go with the bill, and it waits while one line is not decided, not tied, or comes to another tax than the supplier charged. With both off, the one tax set for purchases is used, as before.
8. What is returned or called off after it was billed is a **claim** until the supplier's credit note comes.

## The figures the tests hold

- Sale 100, purchase 60, shipping 5, marketplace 10, creator 4: **21** left, one bill, each cost once, no unit in stock.
- One line from our shelf and two suppliers: only the first takes from our stock.
- A bill for many orders after the books were closed, then a return without a credit note: closed days unchanged, the claim apart, no refund made up.
- Mediation: no purchase and no bill, the commission is what is left.
- An answer of Odoo that was lost: the same document is found, or a person decides. Never a second one.
- Ten times the same; five processes at once on MariaDB; three decimals.

## Decisions, each of which can be taken back

1. Requests have tables of their own. `purchase_orders` stays for goods that come into our stock. Suppliers and invoices are the existing ones.
2. The agreement that says most answers. Two that say as much stop the line.
3. A customer's cancellation or return does not lower what the supplier is owed.
4. Closed days are not touched; a difference is written into open days.
5. The rate of the day of approval is kept with the part of the bill.
6. Owed, held by the supplier and claimed are three figures, never netted. A wallet top-up is no cost; its use is the payment.
7. Costs of a whole sale are divided over its lines by revenue; a supplier's parcel stays on its own lines.
8. While nobody decided whether the tax of a bill is a cost, the cost is not final and the bill does not go to Odoo.
9. Turned off after use, lines already given stay the supplier's, old pages can be read, nothing can be written.
10. Only CSV is read into lines. A spreadsheet of Excel keeps its figures as binary fractions; a PDF or a picture is kept beside the bill and its lines are typed.
11. The pages need the permission of the operational costs. An employee of one country is refused, for a bill covers several.
12. In Odoo a bill is a draft. Posting needs its own switch, an approval and the same amount there. An order that also serves another sale is neither confirmed nor cancelled from here. No method that sends a message is called.
13. The entry in the side menu is there while everything is off: it is where the switches are. It is the only difference.
14. The day of the tax of a bill is the date the supplier wrote on it, and its country that of the company that buys. `to` and the class of the goods are said only when every part of the line says the same; `from` is the country written in the form of the supplier. While it is missing, a line that is a fee waits, and so does any line a rule asks it for.
15. A credit note is taxed as the line it takes back was. One that takes back parts of several lines waits.
16. A tax that Odoo expects inside the price holds the bill: the price of a supplier is written without it.
17. A request goes to Odoo only once the sale and every one of its lines are tied there. Without the line, the order that Odoo's own rule made could not be found, and a second one would be asked for.

## Questions for the owner

1. Is the tax of a supplier's bill a cost for each company? Until it is said, each bill waits for a person.
2. May a supplier's bill be posted in Odoo by the shop, or only drafted? It is drafted.
3. Who is liable for goods lost between supplier and customer, by contract? It is a claim a person opens.
4. For the accountant: is the date on a supplier's bill the day its tax counts, in every company? And what of a tax a supplier charges a company that is not registered? Until a rule says so, such a bill waits.

## Not covered

- One line of a sale divided between two sources: a line has one.
- A default supplier of a product (waits for #302).
- No supplier service here has a documented interface for its bills, so none is read by itself. `receive()` takes source `api`.
- Parcels accepted before the switch was turned on are not caught up with.
- The existing profit page leaves out the goods cost of a cancelled sale, also when the supplier is still owed. It was not changed.

## Lists kept by hand that wait for a line

The guards are red and were not touched. Lines of the engine are in [engine.md](engine.md).

- `docs/gcc/table-ownership.json`, `tables`: `supply_agreements`, `supplier_bills`, `supplier_money`, `direct_supply_closed_books`: `legal_entity` by `legal_entity_id`. `direct_orders`: `legal_entity` by `legal_entity_id`, and `storefront` by `storefront_country`. `supply_sources`, `direct_order_lines`, `direct_deliveries`, `direct_collections`, `supplier_claims`: `derived` from the request or the sale. `supplier_bill_shares`, `supplier_money_uses`: `derived` from the bill.
- `ACompanyIsWrittenFromItsCountryTest`, SOURCES: `DirectOrders` (`$whose['company']`, the company of the sale), `SupplyAgreements`, `SupplierBills`, `SupplierAccounts`, `ClosedBooks` (chosen by a person, or that of the corrected bill or the request), `ShopNews` (`$company`, of the row). READS_ONLY: the models `DirectOrder`, `SupplierBill`, `SupplierMoney`, `SupplyAgreement`, `DirectSupplyClosedBook`; `DirectBillPosting`, `WhoseSale`, `SupplierBillsToMatch`, `BillsInOdoo`, `WriteTheBillInOdoo`, `DirectSupplyRepository`, the three controllers and two requests of the pages.
- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest` and its fixture: `DirectOrders::make` 1, `::tell` 1, `SupplyAgreements` 1, `::draft` 2, `::answering` 1, `WhoseSale::of` 1, `AgreementRequest::rules` 1, `agreements.blade.php` 6, all taken for the shop.
- `StaffOrderInventory` and the document `StaffScopeDocTest` reads: `DirectOrderController`, `SaleController` (`GET admin/odoo/purchases/sales/{type}/{sale}`): an employee bound to a country is refused, for a bill covers several.
- `StaffProductInventory`: `SaleController`, for the same reason. `StaffGovernanceInventory`: `AgreementController`, which reads only the name of who wrote and who approved an agreement.
- `StaffScopeDocTest`, the document: "the rule of each of their 47 cost actions", with the routes of this part, each answering `unavailable`. `StaffSliceSixScreensTest`: 11 controllers of costs in place of 5, the six of this part added.
- `SaudiRouteSurfaceTest`, DECLARED_ADDITIONS: every `GET` and `POST` of `admin/odoo/purchases`, as `routes/admin/odoo/purchases.php` names them. Until a switch of this part was on, all but the switches lead back to the switches.
- `.github/workflows/ci.yml`: `tests/Feature/DirectSupply` in a real-engine group and in the strict-mode job. It passes there: 561 tests with the costs and the purchases on MariaDB 10.11 with `ONLY_FULL_GROUP_BY`.
- `PersonalColumns`: `supplier_claims.reason`, a code of ours. The notes of this part are emptied in a copy.

## Taken from Premier Dash (`96e71f59f49a82249df093f9176c9ff4bc8a3763`, read only)

| there | here | |
|---|---|---|
| `Intelligence/Economics/Landed.php` | `MarginOfLines.php` | adapted: an unknown part makes the whole unknown; exact decimals in place of floats |
| `Intelligence/Economics/Settlement.php` | `SupplierAccounts.php` | adapted: what is owed is counted from bills and uses; no default currency |
| `Sync/Mappers/PurchaseOrderMapper.php`, `PurchaseOrderLineMapper.php` | `RequestsInOdoo.php`, `PurchaseWrite.php` | replaced: only the fields that are needed, the unit of measure by release |
| `tests/Feature/Purchasing/PurchaseOrderTest.php` | `tests/Feature/Odoo/Purchases` | replaced: it tests copies read from Odoo, not writing |
