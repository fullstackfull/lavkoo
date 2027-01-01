# OTO shipping

The connector `oto`: a shop hands a parcel to OTO, and OTO hands it to the delivery company chosen for it. Everything here runs on a **simulator**. Nobody in this work has an account at OTO, none was opened, and no claim below was seen at OTO itself: it was read in OTO's own documentation on the day written beside it.

## Where it stands

| Piece | State |
|---|---|
| Simulator (`tests/Support/Fulfillment/OtoSimulator.php`) | built |
| Accounts, tokens, switches, abilities, the client | built · passed on the simulator |
| Cities, coverage, prices, choosing, sending, cancelling, labels | built · passed on the simulator |
| Notifications, the sweep behind them, returns, replacements | built · passed on the simulator |
| The panel (`/admin/fulfillment-providers/oto`) | built · passed on the simulator |
| Two at once, on MariaDB | passed on the simulator |
| A link made in the centre of the places reaches the parcel, also through the directory | built · passed on the simulator |
| The customer's own choice of delivery, on the website and as an answer for the app | built · passed on the simulator · off |
| Delivery times | built as a wish · passed on the simulator · off |
| Places of a carrier | shown, and not chosen: OTO documents no field for it · off |
| The app's own screen for the choice | not built: the answer is there, the app belongs to another repository |
| Insurance, OTO brands, OTO FLEX | not built, see "What is not built" |
| OTO's trial world | not reached: waits for an account the owner opens |
| Any real shop | not switched on in production |

**Next:** a trial account, starting with a check of the account, the telephone format and one order that is looked at and cancelled.

**First step for whoever goes on:** `tests/Feature/Fulfillment/Oto/OtoTestCase.php` opens a shop with the simulator; `OtoClient::ask()` is the one door out.

## For "OTO stock and money"

- `OtoClient::ask(account:, operation:, with:)` returns an `OtoAnswer`. Its `kind` says what may be concluded: `done`, `refused`, `needs_plan`, `slow_down`, `not_sent`, `not_signed_in`, `unknown`. Only `unknown` leaves open whether OTO acted; look for it before asking again.
- A new operation is a case of `OtoOperation` (address, method, switch, plan) **and** a line in `ExternalOperations` that says whether it reads or writes. Without that line it counts as a write. Many of OTO's reads are POST.
- The switches `storage`, `stock_writing` and `collecting` stand and are off. `OtoOperation::CreditTransactions`, `ShipmentTransactions` and `CodTransactions` stand behind `collecting`.
- The simulator answers those three already. For endpoints of your own: `$oto->on('endpoint', fn (array &$account, array $body, string $below) => [...])`. `loseAnswerOf()` loses an answer after the work was done, `dropBefore()` before it arrived.
- An account is a row of `oto_accounts`; `provider_fulfillments.fulfillment_account_id` of an OTO parcel holds that id.

## Accounts

Several in one shop, in a table of their own, because `integration_settings` holds one row to a country. Each belongs for good to OTO's trial world or its real one. It can be bound to companies, markets, origins, brands, branches and services; the account with the closest bindings is used, and where two fit equally **none** is, since a parcel on another company's account is billed to that company. The refresh token, the access token and the two keys of the notifications are sealed in `credentials` and are in no page, log, address or array.

The access token lives an hour. One worker renews it under a lock and the others use what it brought.

Twelve switches, all off: reading, matching, pricing, ordering, booking, printing, tracking, cancelling, returning, storage, writing stock, collecting. A shut switch lets nothing out, not even the request for a token.

An ability reads `available` only after OTO answered it on that account. What the plan refuses (`OTO1150`) is asked once and not again until a person checks the account.

## What OTO's documentation says

Read on 2027-01-01 at `docs.tryoto.com` (the whole text, `llms-full.txt`) and `support.tryoto.com`.

| Claim | Where |
|---|---|
| Real address `api.tryoto.com`, trial address `staging-api.tryoto.com` | `docs.tryoto.com/api-reference/introduction/sandbox` |
| `refreshToken` answers an access token for 3600 seconds | `docs.tryoto.com/api-reference/authorization/refresh-token` |
| Which operation is in which plan; outside the plan the code is `OTO1150` | `docs.tryoto.com/plan-based-api-access` |
| A refusal is `success: false` with `otoErrorCode`, also under HTTP 200 | `docs.tryoto.com/api-reference/errors` |
| `createShipment` answers "request is received" and gives no number | `docs.tryoto.com/api-reference`, Create Shipment |
| `getCities` gives a name, a state and a country, and no id | `docs.tryoto.com/api-reference`, Get Cities |
| A shipment is cancelled only before it is picked up | `support.tryoto.com`, cancelling a shipment |
| Volume weight is length × width × height ÷ 5000, or 4000 by land and 6000 by air, and differs by carrier | `support.tryoto.com`, volumetric weight (changed there 1 October 2026) |
| No cash on delivery on international parcels; a proforma invoice is needed | `support.tryoto.com`, international shipping |
| Liquids that are badly packed, sprays, gels, oils, flammable goods and more may be refused, by carrier and destination | `support.tryoto.com/prohibited-and-restricted-items-what-you-cannot-ship-with-oto` (changed there 29 November 2026) |
| The notification key `authorizationKey` comes in the `Authorization` header | `support.tryoto.com/how-to-create-a-webhook` (changed there 12 October 2026) |
| The signature is Base64 of HMAC-SHA256 over `orderId:status:timestamp` | `docs.tryoto.com/api-reference`, webhooks |

**Unclear there, and treated as unproven:** the sample signature of `orderStatus` is longer than an HMAC-SHA256; `shipmentError` carries no `status` although the same signed text is given for it; the sample of `newOrders` carries no signature; no validity of a price is given.

**Not read:** priority rules and automation, the guide of statuses, the kinds of services, the list of covered countries, delivery estimation, updating a pick-up place.

## How a parcel goes out

1. `OtoParcels::plan()` gives a preview: units, weight, city in OTO's own words, cash, the offers with their cost and, for each carrier left out, why. Nothing is written at OTO.
2. `OtoParcels::make()` keeps the chosen offer, its price and its units. No unit of an order lies in two parcels.
3. The release of the standing engine sends it: `createOrder`, then `createShipment`; or, where the account says so, both in the one `createOrder`. A parcel remembers its way and never changes it.
4. An answer that was lost is looked for with `orderDetails` before anything is asked again. Not proved means `reconcile_pending`, and a person may say it was not made.
5. A price that went up between choosing and sending holds the parcel for a person. The customer is never charged for it.

An order paid by card, Tabby, Tamara or any later payment carries no cash. An order another courier, a supplier or a sales channel holds is refused, and so is a sale at the till.

## The panel

`/admin/fulfillment-providers/oto` opens from a card in the centre of carriers. What needs a hand comes first. An account has six tabs: connection, warehouses, carriers, cities, labels and returns, messages and errors. Opening a page asks OTO nothing. "OTO stock and money" adds its tabs to `OtoPanel::TABS` with a partial `_<tab>` beside the others.

A parcel is prepared from the order's page, only where an account is open and nobody else sends the order. The offers are shown before anything is made, and a price that rose since it was shown is shown again. Making a parcel sends nothing: it leaves when it is released on its own page, like every other shipment.

Keys are typed in fields named `secrets[...]`, which a refused form never keeps. Staff who are held to some countries do not open the settings of an account, since one account may serve several countries; they work on parcels of their own orders. Saving an account needs the second approval of a changed credential, and booking again or bringing goods back the one of a stock release.

A shipment that no carrier confirmed for three hours is listed for a person: the message that it was refused may never have come.

## Cities

`getCities` gives no id, so a place gets an identity of ours, made from OTO's words, and OTO is always answered in those words. Listed, delivered to and collected from are three columns. A city that leaves the list is marked and not deleted, and a list that was cut off marks nothing. `OtoPlaces` is tagged `geography.carriers` for "Matching". Coverage is asked only with the point of the address itself.

## Notifications

Address: `POST /api/fulfillment-webhooks/oto/{public key of the account}/{orderStatus|shipmentError|newOrders|walletTransaction}`.

Believed: the order number, the status and the time of `orderStatus` and `walletTransaction`, because the signature covers them. Everything else is asked of OTO. `shipmentError` is a reason to ask, and `newOrders` never makes a sale. A message more than 5 minutes ahead is refused; one older than 24 hours is a reason to ask and no more. Each is kept once. `fulfillment:poll` takes up what was not worked on.

**For "OTO stock and money":** rows of `oto_notifications` with `kind = walletTransaction` and `outcome = for_the_money` are yours. The amount is not kept, because the signature does not cover it.

## Returns

`OtoReturns::ask()` brings some or all units of a delivered parcel back. It changes no stock, writes no credit note and gives no money back. A replacement is a new parcel that names the one it replaces and collects no cash.

## The customer's choice at the checkout

- It needs all of these, and where one is missing nothing is shown and the checkout is as it was: a live account that is on and sends, its switch "The customer chooses the carrier", a rule ranked by "The customer's choice", exactly one warehouse in use, the weight of every product, a city OTO knows, and a destination in the country of the warehouse.
- The payment page opens first and asks for the ways afterwards, so a slow or silent OTO holds nobody up. An order can always be placed.
- At most three ways are shown, out of the carriers the rule allows and after the limits on goods. What the carrier asks of the shop is not shown, neither on the page nor in the answer for the app.
- **The choice moves no money.** The customer pays the shop's own price of delivery, whichever way is taken.
- The choice stands beside the basket (`oto_checkout_choices`) and goes to the order in the transaction that writes the order. It is never a parcel: nothing is made or booked at OTO by choosing or by ordering.
- A parcel follows the choice. Where the service is not offered any more the system makes no parcel by itself; the page says so and a person chooses.
- App: `POST /api/v1/shipping-method/ways-of-delivery` with `address_id` (a POST, because the price a carrier named is kept) answers `{"parts": []}` wherever it is off; `POST /api/v1/shipping-method/choose-way-of-delivery` takes `cart_group_id`, `address_id`, `way_id` (0 leaves it to the shop) and `time`. No standing answer changed.

Read on 2027-01-01 in docs.tryoto.com:

- Available Time Slots (`api-reference/carrier-integrations/available-time-slots`): days and hours, with no word about the time zone. They are shown and sent as they came.
- Create Order takes `deliverySlotDate` ("preferred delivery date"), `deliverySlotFrom` and `deliverySlotTo`. So the time is a wish, and the page says so.
- Check DC Branch List (`api-reference/carrier-integrations/check-dc-branch-list`): names, addresses and hours of a carrier's places. Neither Create Order nor Create Shipment documents a field for the one a customer wants.

## What is not built

- **Insurance:** OTO's documentation names `insurancePolicy` only as something an answer may hold. No request that buys or asks for insurance was found, nor its price.
- **OTO brands:** the list of brands can be read (`getBrandList`). Sending under one needs brands that stand in a real account, and there is none to compare with.
- **OTO FLEX:** what it asks for and what it answers was not found in the documentation that was read, so nothing was built on a guess.

## Lines proposed for lists kept by hand

These guards are red until the owner of each list agrees. The lines are a proposal: none was put in, and none was tried.

`docs/gcc/table-ownership.json`, under `tables`:

```json
"oto_accounts": {"scope": "provider_account", "by": "its own id; `country` names the country it is the account of"},
"oto_account_bindings": {"scope": "derived", "by": "oto_account_id -> oto_accounts"},
"oto_places": {"scope": "provider_account", "by": "oto_account_id"},
"oto_pickup_places": {"scope": "provider_account", "by": "oto_account_id"},
"oto_parcels": {"scope": "derived", "by": "order_id -> orders"},
"oto_parcel_units": {"scope": "derived", "by": "order_id -> orders"},
"oto_checkout_choices": {"scope": "derived", "by": "order_id -> orders; before the order, cart_group_id -> carts"},
"oto_quotes": {"scope": "provider_account", "by": "oto_account_id"},
"oto_choice_rules": {"scope": "provider_account", "by": "oto_account_id"},
"oto_goods_kinds": {"scope": "global", "why": "what a category holds, such as perfume, is the same in every country"},
"oto_goods_limits": {"scope": "provider_account", "by": "oto_account_id"},
"oto_notifications": {"scope": "provider_account", "by": "oto_account_id"},
"oto_returns": {"scope": "derived", "by": "order_id -> orders"},
"oto_return_units": {"scope": "derived", "by": "oto_return_id -> oto_returns"}
```

`ExternalWriteGuardTest`, which today says that a read may only use GET: six writes (`oto_create_order`, `oto_create_shipment`, `oto_update_order`, `oto_cancel_order`, `oto_cancel_shipment`, `oto_create_return`), the sign-in `oto_refresh_token`, the reads of `oto_*` that OTO documents as POST, and the client scanned through `OtoOperation`.

`app/Services/Fulfillment/Readiness/Staging/PersonalColumns.php`, among the columns that stay as "the number of another row, a flag, a date or a kind": `'oto_parcels.destination_identity', 'oto_places.identity'`. Both name a city of OTO's list and no person.

`tests/Feature/StaffScope/StaffSliceSixScreensTest.php`, `test_the_two_registries_name_every_controller_of_the_slice`: 22 -> 24, for `OtoAccountController` and `OtoParcelController`. Both have a rule for every action.

`tests/Support/StaffJobInventory.php`: `WorkOnOtoNotification`, `NOT_STAFF_STARTED`, started by "the address OTO sends its messages to, and fulfillment:poll". Reason: one message of OTO about one parcel, carrying the storefront of that parcel's order.

`tests/Support/StaffOrderInventory.php`: `OtoParcelController`, `SCOPED`, `slice 6`, by "the integration screens". Reason: a parcel of OTO is a shipment of one order; preparing and making one is judged by the order in its path, every later step by the order the shipment is of.

`docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md`: a row for `Admin\Fulfillment\OtoParcelController` (8 admin routes, 6 that read or name an order) in the survey and one with its six routes in the list of slices 5 and 6; actions of the integration screens 116 -> 136; controllers of the order survey 55 -> 56, of them slice 6 5 -> 6; routes 165 -> 171, of them slice 6 15 -> 21. The six: `GET` and `POST oto/orders/{order}/parcel`, `POST .../parcel/preview`, `POST oto/parcels/{id}/offers`, `/book-again`, `/returns`.

`tests/Unit/Architecture/EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest.php`, among those that read the STOREFRONT: `'app/Services/Fulfillment/Providers/Oto/OtoCheckout.php' => 'a basket is sent on the account and by the rule of the shop it was filled in'`.

`tests/Unit/Storefront/NoSecondStockEngineTest.php`, among the named migrations: `2027_09_04_100100_create_the_parcels_of_oto.php`. Reason: it says how many units of an order's line lie in a parcel or come back, and counts no stock. This one was red since #346 and was not reported then.

`tests/Unit/Architecture/ACompanyIsWrittenFromItsCountryTest.php`, `READS_ONLY`: `app/Services/Fulfillment/Providers/Oto/OtoCheckout.php`. Reason: it reads the company of the products to choose the account of OTO, and writes none.

`app/Services/Geography/Matching/CarrierAccounts.php`, `outOfABook()`: `name: $account->string('name') ?: '#' . $account->accountId`, with the assertion on `'#' . $account->id` in `OtoIsReadAndAnsweredByAccountTest` changed to the name. The account now carries its name; the file belongs to "Matching".

## Decisions

- A city a person marked as not served is refused, and is not reached by its name either.
- A customer's choice changes no price. Whether a dearer way should cost the customer more is a question for the owner.
- A parcel that replaces another does not follow the customer's choice or hours; a person decides.
- OTO is asked about open parcels inside the standing `fulfillment:poll`, not by a command of its own.
- The telephone is sent with its country code. OTO's sample shows a national number and states no rule, so this is the first thing to look at on a trial account.
- A price is used for 30 minutes unless the account says otherwise, since OTO gives no validity.
- A carrier takes perfume, sprays, liquids or cosmetics only after somebody confirmed it for that carrier.
- OTO carries the shop's own goods and supplies none, so `supplies_goods` is off in its configuration and no product form, list or report offers it.
- Opening the first account writes the setting `oto_account_was_opened`. A shop without it is known by its settings, and the round that asks for statuses puts no question to its database about OTO.
- Its accounts have a book of their own (`KeepsItsOwnAccounts`); the other two carriers keep theirs where they were.
- An account never serves by default. An operation that names none gets one that is shut.
- Buying credit, withdrawing collected money, activating a contract and the short national address lookup are never called.
