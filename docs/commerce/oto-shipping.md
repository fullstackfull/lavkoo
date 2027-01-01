# OTO shipping

The connector `oto`: a shop hands a parcel to OTO, and OTO hands it to the delivery company chosen for it. Everything here runs on a **simulator**. Nobody in this work has an account at OTO, none was opened, and no claim below was seen at OTO itself: it was read in OTO's own documentation on the day written beside it.

## Where it stands

| Piece | State |
|---|---|
| Simulator (`tests/Support/Fulfillment/OtoSimulator.php`) | built |
| Accounts, tokens, switches, abilities, the client | built · passed on the simulator |
| Cities, coverage, prices, sending, returns, notifications, the panel | next |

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

## Decisions

- OTO carries the shop's own goods and supplies none, so `supplies_goods` is off in its configuration and no product form, list or report offers it.
- Its accounts have a book of their own (`KeepsItsOwnAccounts`); the other two carriers keep theirs where they were.
- An account never serves by default. An operation that names none gets one that is shut.
- Buying credit, withdrawing collected money, activating a contract and the short national address lookup are never called.
