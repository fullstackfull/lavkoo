# Decision: accounts, roles, roads and who ships for whom

Branch `claude/log-decision`, off `claude/commerce-base`. Migrations dated 2027_09_10. What is here calls no company, opens nothing and changes nothing for a shop that has not written an account down: such a shop is known by its settings and its database is asked nothing.

## What the other parts build on

Everything is in `app/Services/Fulfillment/Decision`.

| What | Where |
|---|---|
| What a connector says of itself: branches, services, roles, operations and roads, each with its source and day, and what is missing | `Contracts/DescribesAConnector` → `Data/ConnectorDescription` |
| Prices kept here; what a company does not take | `Contracts/TellsPricesKeptHere`, `Contracts/RefusesAParcel`, both beside the first |
| Opening, changing, stopping and checking an account; its sealed keys; the public key of its messages | `Accounts/CarrierAccountBook::of('bosta')` |
| Giving a role, setting how far an operation goes, writing and choosing a road | `Accounts/WhatAnAccountMayDo` |
| Reading all that: `whyItCannotBook`, `whyNotInRole`, `modeOf`, `road` | `Accounts/StandingOfAccounts` → `StandingOfAnAccount` |
| Before a request leaves | `Accounts/OperationGate::mustBeOpen(account, operation, service, isApproved)` |
| Who ships a parcel | `Contracts/DecidesWhoShips::decide(ParcelAsked): WhoShips` |
| Reasons, with what can be repaired | `Data/Reason`, `text()` and `repair()` |

### An account

A row of `carrier_accounts`. Its numbers begin at 1 000 001, above every number of `integration_settings`, so the one number a shipment keeps means one account. A smaller number is an account that stood before; 0 is the account of a company for the whole platform while nobody set it up. `ProviderConnectionManager::forAccount(ProviderAccount::recorded(...))` opens either kind, and a country never picks a new one by itself.

`account_book` in `config/fulfillment.php` names the book where all accounts of a company are in it; `more_accounts` where one stood before (M5AZN).

The keys a person types are those of `secret_keys`. What the company issues for them is kept with `keepIssued`, and is thrown away when the keys change. The address follows from the branch and the environment; a trial account never has the live address.

### A road

Two countries, for one account and one service (`''` is the whole account), with three facts: `terms_say`, `is_proved`, `is_chosen`. Empty is "nobody said". All three and the days open it. Cash has its own three. A "no" for the whole account stands above any service. An old account where the owner chose nothing is read from `ProviderRouteSupport`; one the owner closed is never looked up there again.

### An operation

`closed`, `read_only`, `simulated`, `after_approval`, `by_itself`; without a row, closed. `dispatch_enabled`, `dry_run` and `auto_dispatch` of a new account follow from these, so the standing dispatcher reads them as it always did. `ProviderHttp` asks once more at the door for every new account: a request whose name is in no `DocumentedOperation::$calls`, or whose operation is closed, is not sent. The switches of the environment stand above.

`check_account` may be open while the account is still switched off, and is the only one.

### For who writes a connector

Change only the entry of your company in `config/fulfillment.php`: `connector` (a class), `adapter` when there is one, `secret_keys`, and `operations`, by which your calls are classed without touching `ExternalOperations`:

```php
'operations' => [
    'bosta_create_delivery' => ['write', ['POST']],
    'bosta_list_cities' => ['read', ['GET'], 'things'],   // 'things': nobody's name is in the answers
],
```

A name begins with the code of its company and an underscore; anything else is not read and counts as a write. Pass the number of the account to `ProviderHttp::send(accountId: ...)`.

### For tests

- `Tests\Support\Fulfillment\CarrierSimulator`: any company with an interface. `start(addresses, keyOf)`, `account`, `on`, `answerOnce`, `loseAnswerOf`, `dropBefore`, `callsTo`, `lastTo`. Two accounts never see each other.
- `Tests\Support\Fulfillment\SimulatedConnector::as('bosta', ...)`: a company that does what the test says.
- `Tests\Support\Fulfillment\OpensCarrierAccounts`: `carrierAccountTables()`, `carrierAccount()`, `opensRoad()`.

## Who ships for whom

Feature switch `who_ships_status`, off. While it is off nobody is asked, nothing is kept and no page changes.

### For pages

| What | Where |
|---|---|
| The rules of now, one version, all versions | `OwnersRules::current()`, `version(number)`, `history()` |
| Save; go back to an older one (both make a new version) | `save(rules, basedOn, by, note)`, `goBack(to, basedOn, by)`. `NotAllowed` with reasons where somebody saved in between or a rule cannot be read |
| A rule in words | `RuleInWords::of(rule)` |
| Try an order, with no call outside | `DraftOfAnOrder::parcel(array)`, then `TryingTheRules::tryOrder(parcel, ?version)` |
| What a draft of rules would change | `TryingTheRules::effectOf(rules, ?samples)`; `isAnother()` marks what changes |
| The parcels of an order and who ships them | `KeptDecisions::ofOrder(orderId)`; `WhoShipsAnOrder::ask(orderId)` decides again what is not booked |
| Give one parcel by hand; leave it to the rules again | `WhoShipsAnOrder::choose(orderId, parcel, account, service, by, role)`, `leaveToTheRules(orderId, parcel)` |


### Returns and exchanges

Rules carry a job: `deliver`, `bring_back` or `exchange`. A rule for returns says nothing of deliveries. Where none speaks, goods go back with the account that brought them; where it may not take them, the return waits and says why. The sentence for the page: `RuleInWords::ofReturnsWithoutARule()`.

| What | Where |
|---|---|
| Who brings it back; kept once for each `reference` | `WhoBringsItBack::ask(shipment, job, reference, units, ?broughtByService, isByAPerson)` → `WayBack`, or null while the rules are off |
| Give one return by hand | `WhoBringsItBack::choose(shipment, job, reference, ManualChoice, units, ?why)`; `NotAllowed` with reasons. `leaveToTheRules(shipment, reference)` takes it back while nobody was asked |
| The company is about to be asked: nothing changes from here on | `WhoBringsItBack::noteAsked(way)`, in the transaction that writes the ask down |

`WayBack::mayBeAsked()` says whether to go on and `waitsFor` why not. `isByWhoBroughtIt` false means another company: it never heard of the parcel, so a step of the old parcel is not the way to ask it. Kept in `who_ships_returns`, apart from the parcels that go out, because every row among those becomes a shipment.

### Where the facts of a rule come from

`Decision/Parcels/FactsTheShopHolds` reads what other parts wrote down. What nobody wrote is "not known", never "none".

| Fact | Read from |
|---|---|
| Longest side | `packing_units` of the product that hold one piece; the sides of a carton are not those of a piece |
| Kind of goods | `oto_goods_kinds`, by category; not known while that list is empty |
| Area | the active `shipping_zones` the address lies in, by number |
| Influencer | the public profile whose link or coupon brought the order (`profile_order_credits`), or brings the basket; the last one where two share it |
| Group of customers | the keys of the customer segments (`SegmentResolver`) |
| Branch, speed, policy of delivery | recorded nowhere: `RuleFact::isRecorded()` is false, the page says `the_shop_does_not_record_this_yet`, and saving a rule with one is refused |

A company of the shared book of parcels is left out for goods that wait for a clearance (`TransportClearance`), so they are not promised first and held later. The order is asked when it is placed after its credit was written.

### The warehouse of a basket

Where several warehouses could send the same goods, `Decision/Warehouses/ChoiceOfAWarehouse` holds the owner's choice for each market: `of(market)`, `write(market, WarehouseChoice, order)`. A market nobody chose for stays "not decided", and the warehouse unknown.

| Choice | Takes | Takes none where |
|---|---|---|
| nearest | the shortest distance between the town of the warehouse and the smallest place of the address that has a point | a place is not known, or two are as near to the kilometre |
| holds all | the only one that holds all a seller's goods of that market in the basket | none does, or several do |
| in order | the first of the owner's list that holds enough | the list names none that does |

Only warehouses with all that is ordered of a product are asked. Why one was taken, or none, is `PlaceOfGoods::$why` (a `Reason`), on `ParcelOfGoods::$place` for a basket and in `goods.place.why` of a kept decision. An order keeps the warehouse it was given.

### Three prices, never one

| | Where it comes from | Where it is read |
|---|---|---|
| What the customer pays | The shop's ways of delivery, zones and route rates, as before. Nothing here changes it | `ParcelAsked::$customerPays`; for one of several parcels its share, see below |
| What the contract says | The contract of the company in the costs of the shop (`operational_cost_contracts`), or an offer a connector keeps (`TellsPricesKeptHere`), which goes first | `WhoMayCarry::lookUpPrice()` → `PriceLookedUp` (a price, or why there is none) |
| What was billed | The settled entries of the same ledger. An estimate does not count | `KeptPrices::ofOrder(orderId)` → `MoneyOfAParcel::$real` by currency |

One calculator works out both the estimate of a shipment and the price before a booking (`ServiceCostCalculator`). A contract now also says, each empty until written: `volume_divisor` (the greater of weight and size is charged), `weight_step_kg`, `money_step`, `tax_percent`, `delivery_days`. Remote areas are rules by town, additions, packing, cash and return are parts of a contract as they were. A contract for one account has the code `company.number` (`bosta.1003`) and goes before the one of the company.

- `KeptPrice`: amount without tax, tax beside it (null = the contract does not say), parts, rounding, charged grams, days, last day, version of the contract, and `preparing` where another company prepares the goods. Goods one company prepares and carries are priced once.
- A weight, size, town or figure that is missing leaves the whole price unknown, with the reason. Cheapest then leaves the parcel undecided.
- The size of a parcel is that of its pieces beside each other; a box is larger, and nobody measures it.
- With a `volume_divisor` the estimate of a shipment that is already booked reads "weight unknown": shipments do not carry sizes yet.
- `who_ships_prices` keeps customer's price and contract beside the decision until it is booked, then for good. Show it to staff who may see costs, never to a seller or a customer.

### One delivery price, several parcels

`DeliveryOfSeveralParcels::of(market)` and `write(market, DeliveryShare)`; labels `delivery_share_*`. It says which part belongs to which parcel and changes nothing the customer pays.

| Choice | Share of a parcel |
|---|---|
| not decided (as shipped) | not known (null) |
| by value | what its goods cost the customer |
| by weight | the grams of its pieces; one weight missing leaves all of them not known |
| by parcels | equal parts |
| on the first | all on the first parcel, nothing on the others |

The parts add up to the price in the coins of its currency (largest remainder). The way is kept with the decision (`goods.delivery_shared_by`), so a later choice never moves an older order; an order placed while nothing was chosen stays not known. A delivery the shop gave away for the size of an order counts as 0; one given away by a coupon still counts with its price, for the order writes that as a discount.

### How it is decided

1. Bans come first. A condition nobody can answer counts for a ban and not for a gift.
2. Of the rules that speak of a parcel the highest place wins. Within it the companies that may: account on, role given, road open, place covered, cash taken, documents there.
3. By place, or by price or speed only where the rule says so and every price is known in one currency. Equal ones are left undecided, with what can be repaired.
4. No rule speaks: a company that stood before goes on as before; a new one is given nothing.

### Where it is asked

| Moment | By |
|---|---|
| Before a payment, website and app | `ShippingEligibility::refusalBeforePayment` → `WhoShipsABasket::ask`. Refusal `shipping_nobody_may_carry_this_parcel`; nothing is charged |
| Ways of delivery in the basket | `WhoShipsABasket::mayOffer(account, groups, address, ?service)`. Every connector that shows a service asks it; OTO does |
| The order is placed | `WhoShipsAnOrder::askWhenPlaced`, in the transaction that writes the order |
| Before a booking | `WhoShipsAnOrder::beforeBooking`, in the transaction that claims it. Otherwise the shipment waits with `hold_who_ships` |

Cash at the door, coupon and influencer of a basket are read as its order will write them (`OrderManager::processOrderGenerateData`, `OrderCredit::wouldBeWrittenFor`), once for a basket and only where it is paid in cash or has a coupon.

Basket and order are split by one hand (`ParcelsOfGoods`): one parcel for each place. A place is a company's store or a warehouse; where several warehouses could send the goods, none is named, and the market of a product never stands for its country. The order keeps lines and place (`who_ships_decisions.goods`), so stock that moves later does not move a parcel. `booked_at` closes the row; it opens again only where the booking never came about or its cancelling is confirmed.

Which account of a company holds a product is read from the product's match (`AccountThatSupplies`), for basket and order alike.

A company that carries the shop's goods names who tells the units of its parcels (`units_of_own_goods` in `config/fulfillment.php`, a `TellsTheUnitsOfAParcel`). Without it every parcel of that company waits while the rules are on; a test asks it of every company.

Making and splitting shipments is not done here. Goods whose parcel was given to another company than the one that made the shipment wait, and say so.

## Done

- Accounts, roles, roads, modes and contracts; rules with versions; trying; manual choice; basket, checkout, app, order and queue.
- Returns and exchanges; the facts of a rule from the shop's own data; the warehouse of a basket; the three prices; the delivery price of several parcels; the cash of a basket as its order asks for it.

## Next

- Returns: RUNNING asks `WhoBringsItBack` before it books one; the price of a return is not kept yet.
- RUNNING makes the shipments out of the kept decisions (`ShipmentsOfTheDecisions` on `claude/log-running`, not merged yet). Where a company moves to the shared book of parcels, its entry names `UnitsOfAnOrder` as `units_of_own_goods`. PAGES draws the pages.

**First step for whoever goes on:** `Decision/Parcels/WhoShipsAnOrder.php`.

## Lines proposed for lists kept by hand

Left red on purpose; whoever keeps the lists decides.

- `docs/gcc/table-ownership.json`: `carrier_accounts`, `carrier_account_roles`, `carrier_account_operations`, `carrier_account_roads`, `who_ships_versions`, `who_ships_decisions` → Fulfillment.
- `ACompanyIsWrittenFromItsCountryTest`, `READS_ONLY`: `app/Models/CarrierAccount.php` and `app/Services/Fulfillment/Decision/Data/SellerAsked.php`. The legal entity an account was signed by is typed by a person from the contract; no document is issued from it.
- `EveryPersonalColumnOfACopyIsAnsweredForTest`: `carrier_accounts.credentials` is emptied in a copy; `carrier_accounts.branch` is a branch of a company and nobody's.
- `tests/Fixtures/storefront-key-stored-readings.php`, under the shop: `app/Models/CarrierAccount.php` `-` 1; `CarrierAccountBook.php` `configOf` 2 and `write` 1. Which shop an account serves.
- `docs/gcc/INTEGRATION_MAP.md`: one row each for bosta, flextock, mylerz and aramex, written by who builds the connector.
- `ShippingRefusalTextTest::HOW_MANY_REASONS`: one more, `shipping_nobody_may_carry_this_parcel`; it reads in all seven languages. The number there was behind before this change.
- `ACompanyIsWrittenFromItsCountryTest`, where a company is written and `READS_ONLY`: `SamplesOfParcels.php`, `DraftOfAnOrder.php`, `ParcelsOfGoods.php`, `GoodsLine.php`, `ConditionsOfARule.php`. They read the company of a product, or make up a parcel to try, and write no row.
- `tests/Fixtures/storefront-key-stored-readings.php`, under the shop: `Parcels/GoodsLine.php` `market` 1. Readers of the country: `Parcels/ParcelsOfGoods.php`.
- `EveryPersonalColumnOfACopyIsAnsweredForTest`: `who_ships_versions.note` is what the owner says about a version and nobody's data.
- `EveryColumnAddedToOurOwnTablesRollsBackTest`: `2027_09_10_110000_keep_who_ships_for_whom.php` and `2027_09_10_120000_keep_the_decision_with_the_parcel.php`. Both go back by dropping the table they made.
- `docs/gcc/table-ownership.json`: `who_ships_returns` → Fulfillment. `EveryColumnAddedToOurOwnTablesRollsBackTest`: `2027_09_10_130000_keep_who_brings_goods_back.php`, which goes back by dropping its table.
- `docs/gcc/table-ownership.json`: `who_ships_prices` → Fulfillment. `EveryColumnAddedToOurOwnTablesRollsBackTest`: `2027_09_10_140000_keep_what_a_decided_parcel_costs.php`, which goes back by dropping its table.
