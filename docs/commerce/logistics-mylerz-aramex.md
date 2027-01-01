# Mylerz and Aramex

Branch `claude/log-mylerz-aramex`, off `claude/commerce-base`. Migrations dated 2027_09_13. Two carriers of Egypt on accounts of the shop's own, with no platform between. **Neither is connected.** Nobody in this work has an account at either, none was opened and nothing was written to either company. No market, road or account is opened by this change.

## Where it stands

| Piece | Mylerz | Aramex |
|---|---|---|
| What the company says of itself, with source and day | built | built |
| Accounts, roles, operations, roads (the book of DECISION) | built · passed on the simulator | built · passed on the simulator |
| Client and simulator | not available: no public interface was found | built · passed on the simulator |
| Planning a parcel, units, cash | built · passed on the simulator | built · passed on the simulator |
| Booking once, looking for a lost answer | not available; a file for a person instead | built · passed on the simulator |
| Waybill paper | waits for a contract or an approval | built · passed on the simulator |
| Pickup, and calling the pickup off | waits for a contract or an approval | built · passed on the simulator |
| Following a parcel | from a file · passed on the simulator | asked of Aramex · passed on the simulator |
| Cities | waits for their list | built, as a list whose end is not proved · passed on the simulator |
| Prices, tax, charges, actual and volumetric weight | waits for a contract or an approval | built · passed on the simulator |
| Returns, also of a part | waits for a contract or an approval | built · passed on the simulator; the code of a return waits for the contract |
| Statement of collection | from a file in our columns · passed on the simulator | from a file in our columns · passed on the simulator |
| The company's trial system | not reached | not reached: its address is given by Aramex |
| Any real shop | not switched on in production | not switched on in production |

**Done:** everything above that says built.
**Next:** the answers of the two companies (below). The pages belong to "PAGES" and the rules of who ships to "DECISION"; neither calls these services yet, so they are reached by the release of a parcel, by the sweep and by tests.
**Half done:** nothing is left open in the code. In the checks of draft #385 these stay red until a person decides: the lines at the end of this page, and the class of the five new tables. `docs/gcc/FEATURE_CLASSES.md` has to hold a row for them on the base branch, older than their code, and none was there when the work began.
**First step for whoever goes on:** `tests/Support/Fulfillment/OpensDirectAccounts.php` opens an account the way the owner does; `AramexClient::ask()` is the one door to Aramex.

## What Aramex documents

The contracts Aramex publishes, read whole on 2027-01-01. They are open to anybody, name themselves `Service_1_0` and state neither a version number beyond that nor a date. Namespace `http://ws.aramex.net/ShippingAPI/v1/`, SOAP 1.1 over HTTPS, and the account's name, password and PIN in the body of every request.

Address: `https://ws.aramex.net/ShippingAPI.V2/{service}/Service_1_0.svc?singleWsdl`.

| Ability | Service and operation | Conditions | State |
|---|---|---|---|
| States and cities of a country | Location: `FetchStates`, `FetchCities` | cities come as bare names, without a number; nothing says the list is whole | passed on the simulator |
| Is an address served | Location: `IsAddressServiced` | asks for a `ServiceMode`, whose numbers are not listed | passed on the simulator; closed until the number is given |
| Price | RateCalculator: `CalculateRate` | amount, tax, five other amounts and named charges; **no validity** | passed on the simulator |
| A number before the shipment | Shipping: `ReserveShipmentNumberRange` | by entity and group of services | passed on the simulator |
| Shipment | Shipping: `CreateShipments` | `Number` may be given; groups and types of services, payment and units are words the contract does not list | passed on the simulator |
| Waybill paper | Shipping: `PrintLabel` | asks for a `ReportID`, which is not listed | passed on the simulator |
| Pickup | Shipping: `CreatePickup`, `CancelPickup`; Tracking: `TrackPickup` | names shipments that exist | passed on the simulator |
| Steps | Tracking: `TrackShipments` | the codes are not listed; the answer has `GrossWeight` and `ChargeableWeight` | passed on the simulator |
| Cancelling or changing a shipment | none | | not available |
| Finding a shipment by our own reference | none | | not available |
| Notices sent to us | none | | not available |
| Statement of cash collected | none | | not available |

**Not read:** `www.aramex.com`, its page for Egypt, the developer centre, the PDF of the shipping services and the page of the fulfilment app. The site refuses automated reading (403), and that was not got around. A person has to open them. Search engines show lines of the manual (groups `EXP` and `DOM`, types `OND`, `PDX`, `PPX`, payment `P`, a service `COD`); those lines are second-hand, so no code carries them and the account asks for each.

**Not a proof:** a page about an app for stores does not say that Aramex stores or packs for us. Those roles wait for a contract of their own.

## What Mylerz documents

Read on 2027-01-01: `mylerz.com`, `/products/delivery`, `/products/supply-chain`, `/products/business`, `/contact`. None states a version or a date.

| What is said | Where | How it is asked for |
|---|---|---|
| Delivery to the 27 governorates, pickup slots, new attempts | `/products/delivery` | not said |
| Returns, and an exchange in the same visit | `/products/delivery` | not said |
| Cash or card at the door, and a list of payouts that can be downloaded in Excel | `/products/delivery` | its columns are not shown |
| Storage, counting and packing | `/products/supply-chain` | not said |
| "Connect it, and send us your orders without retyping them.", beside the names Shopify, WooCommerce, Wuilt and "Your own system" | `/products/delivery` | no document, no address, no way to set it up |
| Mylerz Business | `/products/business` | "Coming soon" |
| International service | nowhere | |

No page for developers, no trial system and no list of documents was found there, and nothing of the kind is in this project. The sign-in of merchants was not opened, and neither the app of their couriers nor any document of another country was used.

So `MylerzAdapter` makes no call, whatever is opened: no operation can be set further than a rehearsal, and the rehearsal is a file for a person to enter at the company. Our own columns are used in it, since their template is not public.

## How a parcel goes out with Aramex

1. `ParcelsOfOwnGoods::look()`, the book every company shares, shows units, cash and, out of `AramexPlanner`, the weight, the city in Aramex's words and the price with its parts. Nothing is written.
2. `ParcelsOfOwnGoods::make()` takes the units with the decision, and writes what Aramex alone needs (place, size, codes, price, waybill, files) in `direct_parcels`. Clearance of goods, the kept address and the money are judged as for any company, before Aramex is asked.
3. The release of the standing engine reserves a number, keeps it, and makes the shipment under it.
4. A lost answer is looked for by that number: first among the steps, then by its label. Not proved means "waiting for the booking to be confirmed"; nothing is sent again and no other carrier is asked. Only a person may say that it was not made, and then it is looked for once more first.
5. A price older than `price_minutes` is asked anew before the shipment is made. A dearer one waits for a person.

An account may also take its number with the answer (`number_way`). Then a lost answer always waits for a person.

Printing again asks for the paper of the same number. Calling a pickup off leaves the shipments booked. A step older than the one kept changes nothing, and a code without a meaning in `status_map` is shown as it came and moves nothing.

International parcels need their own road, the role "Delivers to another country" and the value for customs, and carry no cash.

Where somebody else packs (`packed_by_another`), a waybill of ours is made only if that place accepts it, and then it alone.

## The settings of an account

Kept in the book of accounts (`CarrierAccountBook::of('aramex')`). Country of the account, trial or real, contract, roles, operations and roads are columns there. In `settings`, and never guessed:

`account_number`, `account_entity`, `test_address`, `product_group`, `product_type`, `return_product_type`, `payment_type`, `payment_options`, `cash_service_code`, `weight_unit`, `length_unit`, `volume_unit`, `volumetric_divisor`, `contact_type`, `label_report_id`, `label_report_type`, `pickup_package_type`, `service_mode`, `status_map`, `number_way`, `price_minutes`, `reference_prefix`, `pickup_places`, `cod_supported`. Whether its cash is verified is the proved role "cash at the door", and no setting.

Two shops on one account at Aramex each need their own `reference_prefix`.

An account with a `storefront_country` carries nothing of another shop.

Secrets of Aramex: `user_name`, `password`, `account_pin`. They travel in the body of the request, so the log keeps the body without them, and without names, telephones and addresses. Mylerz has none.

## Files

`DirectFileDesk` reads CSV and XLSX in our columns: waybill numbers, and steps. A file is looked at first and taken once; each row says new, repeated, unknown parcel, conflict or unreadable. A cell that looks like a formula is kept as text. A statement pays no order, and "delivered" is never read as money received. A statement of collection goes through `StatementsOfACarrier`, like that of any company.

`MylerzDesk::write()` gives each parcel to a person once: the rules of the shop, the clearance and the money are asked again, what may not go waits with its reason, and what is in the file waits for its number and goes into no second file. `write(isLost: true)` writes those in hand once more. "Was not booked" on the shipment (`ShipmentTracker::confirmNotCreated`) lets one go again.

## What has to be asked

**Mylerz**
1. A merchant contract for Egypt, and which services are in it
2. Whether merchants in Egypt get an interface at all, its document and version
3. The address and the account for trials, and whether a trial books nothing
4. How one signs in, how long it lasts, how often one may ask
5. The fields of a parcel, their limits, and which are required
6. Whether our own reference can be looked up, and whether a repeat of it is refused
7. The list of errors
8. The list of steps, their meaning, and which are final
9. How notices come, how they are proved, and whether they are repeated
10. Governorates, cities and areas with their numbers, and which are served
11. Waybill paper: format, size, printing again
12. Pickup: days, hours, calling off
13. Cancelling: until which step
14. Return, exchange, part delivery
15. Prices, tax, fee on cash, weight by size
16. The statement of collection: columns, days, fees, how a correction is shown
17. Their template for uploading parcels

**Aramex (Egypt)**
1. A contract for Egypt: number, entity, and which services are on the account
2. The address and the account for trials
3. The codes of services at home and abroad, of payment, of cash and of a return
4. The list of tracking codes, and which are final
5. The number of our waybill paper and the kinds it can be given in
6. The numbers of `ServiceMode`, the kinds of packages and the units
7. By what size is divided to get the weight
8. How long a price stands
9. How a shipment is cancelled, until when, and what it costs
10. Whether numbers may be reserved on our account, and for how long they hold
11. Whether they send notices, and how those are proved
12. The statement of cash: columns, days, fees
13. Which countries the account ships to, and what customs needs
14. If goods are to lie with them: a separate contract with its own document

## For the other parts

- **DECISION:** `AramexConnector` and `MylerzConnector` describe the two. Neither tells a kept price or refuses a parcel by weight, since neither company's limits are documented.
- **PAGES:** parcels, steps and statements are on the pages every company shares. Of this part's own: `AramexBooking::acceptPrice()`, `AramexPickups::ask()` for one visit for many parcels, `MylerzDesk::write()`, `inHand()`, `look()`, `take()`. What a company has to give is in `ConnectorDescription::$missing`. A place needs `ready_from`, `collected_until` and `closes_at` (HH:MM) before a pickup can be asked from the page of a parcel. A file for review holds customers' addresses: delete it after it is given.
- **RUNNING:** done. Units, decision, cash, steps and statements of both companies are in the shared book. A return is a step "bring back"; its waybill is the key of the step, so its fee counts for the parcel it came out of.
- **The shared engine:** `provider_fulfillments` lets one reference of a carrier stand once for a company **and a country**. Two accounts of one company in Egypt are both given numbers from the beginning, so a second parcel would be held as a repeat. Here the reference is ours and the waybill is the number of tracking. Other companies with several accounts in one country meet the same.

## Lines proposed for lists kept by hand

Left red on purpose; whoever keeps the list decides.

`docs/gcc/table-ownership.json`, under `tables`:

```json
"direct_parcels": {"scope": "derived", "by": "order_id -> orders"},
"direct_pickups": {"scope": "provider_account", "by": "provider and account_id"},
"direct_files": {"scope": "provider_account", "by": "provider and account_id"},
"direct_file_rows": {"scope": "derived", "by": "direct_file_id -> direct_files"}
```

`docs/gcc/INTEGRATION_MAP.md`, under "What else the platform talks to" (and `'aramex' => 'Aramex', 'mylerz' => 'Mylerz',` in `NAMED_ON_THE_MAP` of `tests/Unit/Ci/TheIntegrationMapSeparatesThreeStatesTest.php`):

| Integration | Kind | Classification | Code in this repository | Legacy PR | Production |
|---|---|---|---|---|---|
| **Aramex** | Carrier | Implemented, Unverified | `app/Services/Fulfillment/Providers/Aramex`, declared in `config/fulfillment.php` under `providers.aramex`. Tests: `tests/Feature/Fulfillment/Aramex` | None | UNKNOWN |
| **Mylerz** | Carrier | Partially implemented, Unverified | `app/Services/Fulfillment/Providers/Mylerz`, by files and by hand only: no public interface was found. Tests: `tests/Feature/Fulfillment/Mylerz` | None | UNKNOWN |

For the shop an account serves (`ParcelsOfOwnGoods::refuseTheAccountOfAnotherShop`), which compares the shop of the account with the shop of the order and no country:

- `tests/Fixtures/storefront-key-stored-readings.php`: `'app/Services/Fulfillment/OwnGoods/ParcelsOfOwnGoods.php' => ['STOREFRONT' => ['refuseTheAccountOfAnotherShop' => 2]],`
- `tests/Unit/Architecture/EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest.php`, among the readers of the STOREFRONT: `'app/Services/Fulfillment/OwnGoods/ParcelsOfOwnGoods.php' => 'an account that serves one shop carries nothing of another',`
