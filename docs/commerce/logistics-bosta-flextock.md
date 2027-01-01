# Bosta and Flextock

The connectors `bosta` and `flextock`, for Egypt. A shop hands a parcel to Bosta's courier, or an order to the warehouse of Bosta or of Flextock. Everything here ran on **simulators** written from the companies' own pages. Nobody in this work has an account at either, none was opened, and nothing was sent to them.

## Where it stands

| Piece | State |
|---|---|
| Simulators (`tests/Support/Fulfillment/BostaSimulator.php`, `FlextockSimulator.php`) | built |
| Accounts, modes and roads | on the book of accounts of "Decision"; no second list of accounts |
| Book, find what was lost, follow, cancel, label, courier's visit | built · passed on the simulators · shut |
| Return whole or in part, exchange like for like, collect cash still owed | built · passed on the simulators · shut |
| Places, products, stock | built · passed on the simulators · shut |
| Messages of Bosta, and asking where none comes | built · passed on the simulators · shut |
| Statements from a CSV or Excel file | the shared statements of every carrier (`StatementsOfACarrier`); open once the contract of the account proves it gives them |
| Two at once, on MariaDB 10.11 | passed on the simulators |
| The shared book of parcels: units, decision, clearance, cash, steps, visits | on it since `claude/log-running`; no second book is left |
| Prices, statements by interface, a test environment | not built: the companies do not document them |
| Bosta's purchase orders (goods on the way to its warehouse) | documented, not built |
| A page in the panel | not here: "Pages" builds it. Until then `php artisan fulfillment:company` |
| Any real shop or account | not reached |

**Next:** the answers of the two companies to "What is missing", then one account of each, checked and read only.

**First step for whoever goes on:** `tests/Feature/Fulfillment/Entrusted/EntrustedTestCase.php` opens a shop with both simulators and takes every step an owner would take.

## How it is put together

The shared part is called `Entrusted`, and `Providers/Direct` is another one: that of Aramex and Mylerz, which landed first under that name.

- `Providers/Entrusted` is what the two share; `Providers/Bosta` and `Providers/Flextock` hold what each company says: a client, a desk for each service, its places, its states, and `*Connector`, which tells "Decision" what is documented and what is missing.
- `EntrustedCompanies` is the one door to an account. One account may hold the keys of both Bosta services, and whoever asks names the service: `shipping` or `fulfilment`. Each has its address, key, road, modes and places.
- A parcel is a row of `provider_fulfillments` as always, and the standing dispatcher releases, retries and looks for it. Its goods, money and decision are in the shared book ([logistics-running.md](logistics-running.md)): `ParcelsOfOwnGoods::make()` makes it, and asks `EntrustedPlanner` whether the company takes it. What only the company asks (`place_identity`, `size_word`, `may_be_opened`, `courier_note`, `own_courier_code`, `own_waybill`) goes in `BoxOfAParcel::$wishes`.
- `entrusted_parcels` keeps the numbers and the place in the words of the company, `entrusted_parcel_units` its SKU for a line, and `entrusted_errands` its numbers and state of a way back. What was asked, and with which units, is the step of the shared book.
- Goods back, an exchange and cash later are asked through `StepsOfAParcel::ask()`. Bosta's warehouse wants one of its reasons. Cash asked for later is counted, so that no later parcel collects it again.
- A visit of Bosta's courier is asked for a place and a day by `BostaPickups`. Each of its parcels has a step for it. A parcel nobody came for goes into the visit of a later day.
- `php artisan fulfillment:company pickup-places <account>` keeps Bosta's places with the account. Once a person says on the Places page which warehouse one of them is, a decided parcel gets its shipment by itself.
- The operations are declared in the entries of `config/fulfillment.php`. They are refused while writing outward is off, and while the operation of the account is closed, before even signing in.

| Act | Operation of the account |
|---|---|
| A parcel with Bosta's courier; cash collected later | `book_parcel` |
| An order to a warehouse, of Bosta or Flextock | `order_preparing` |
| Return, exchange | `book_return`, `book_exchange` |
| The label of Bosta | `read_label` |
| The label of Flextock, which marks the order as printed there | `read_label` and `change_parcel` |
| Messages, following | `receive_events`, `track` |
| Products, stock, making a product, places | `read_catalogue`, `read_stock`, `write_goods`, `read_places` |

Settings of an account: `cod_verified`, `stock_minutes` (30), `reads_files` (off; the places of Flextock), `volume_divisor` and `weight_step_kg` from the contract, `delivery_by` for Flextock: `company` or `shop`.

## Rules that hold

- **One parcel, one sender.** A unit that lies in an order to a warehouse, in another parcel here, in one of OTO or of a carrier reached directly (Aramex, Mylerz) is not given out again, and its cash is not asked for twice. Bosta's warehouse makes its own waybill; it is tied to the order and only followed.
- **Nothing is booked twice.** Our number goes with every booking: the parcel's reference and a mark of the account and shop, since two shops may count alike. After a lost answer the company is asked for that number. Found, it is tied; not found, a person says whether it may go again, and then it is looked for once more first.
- **A message is not believed.** Bosta signs nothing. The header it was given is compared, and then Bosta is asked. A number that is not ours is not stored. No late answer takes a parcel a step back, and the company's own word is kept beside ours.
- **Stock** is kept by kind: on hand, free, reserved, damaged, held, under inspection. A kind the company does not tell is empty and not zero. Old stock sends nothing. Making a product there counts no goods.
- **Places** are never guessed. The governorate of the address decides between two of one name; where that is not enough a person chooses.
- **Money.** The cash of an order is shared by its parcels to the last piastre. Nothing above what is owed is collected, and at Bosta no more than 30000 EGP for one delivery. A return or an exchange moves no cash at the door: refunds are the shop's own.
- **Weight by size** is counted only with the divisor and step of the contract. Without them it is unknown.

## What the companies document

Read on 2027-01-01. "Page unclear" means: built the careful way, and to be proved on an account first.

### Bosta, shipping

| What | State | Page | Conditions and what it leaves out |
|---|---|---|---|
| deliver | built | `docs.bosta.co/api/api.yaml` 2.0.0 | POST /deliveries, type 10. Cash up to 30000 EGP. Opening the parcel wants pictures whose form is not described, so it is refused here. |
| take back | built | `docs.bosta.co/api/api.yaml` 2.0.0 | POST /deliveries, type 25. Cash handed to the customer (a negative cod) is not used. |
| exchange | built | `docs.bosta.co/api/api.yaml` 2.0.0 | POST /deliveries, type 30. |
| collect cash | built | `docs.bosta.co/api/api.yaml` 2.0.0 | POST /deliveries, type 15. |
| find by our number | built, page unclear | `docs.bosta.co/api/api.yaml` 2.0.0 | POST /deliveries/search. The specification asks for a person's token and the guide to keys says a key may read; the answer for none and for many is not shown. |
| track | built | `docs.bosta.co/api/api.yaml` 2.0.0 | GET /deliveries/business/{trackingNumber}. |
| notices | built | `docs.bosta.co/docs/how-to/get-delivery-status-via-webhook` | Not signed; the header given with the delivery comes back. Whether a failed notice is sent again is not said, so states are also asked for. |
| cancel | built | `docs.bosta.co/api/api.yaml` 2.0.0 | DELETE /deliveries/business/{trackingNumber}/terminate. Needs a key with full access. |
| label | built | `docs.bosta.co/docs/how-to/print-awbs` | POST /deliveries/mass-awb. Up to 50 answered at once; none for returns, cash collections and finished deliveries. |
| pickup | built, page unclear | `docs.bosta.co/api/api.yaml` 2.0.0 | POST /pickups. The specification asks for a person's token, the guide to keys says a key may. No pickup on Fridays. |
| pickup places | built | `docs.bosta.co/api/api.yaml` 2.0.0 | GET /pickup-locations. They are made in Bosta's panel, not from here. |
| places | built | `docs.bosta.co/api/api.yaml` 2.0.0 | GET /cities/getAllDistricts. No pages and no total are described. |
| repeated number | missing | `docs.bosta.co/api/api.yaml` 2.0.0 | What is answered when uniqueBusinessReference was used before. |
| rates | missing | `docs.bosta.co/api/api.yaml` 2.0.0 | GET /pricing/* is named; its answer, currency, rounding and validity are not described. |
| volumetric weight | missing | `docs.bosta.co/api/api.yaml` 2.0.0 | No divisor and no step: they come from the contract. |
| statements | missing | `docs.bosta.co/api/api.yaml` 2.0.0 | GET /businesses/{id}/transactions shows one sum and no deliveries: lines are read in from a file. |
| test environment | missing | `docs.bosta.co/api/api.yaml` 2.0.0 | None is named. |
| limits | missing | `docs.bosta.co/api/api.yaml` 2.0.0 | No number of requests is named. |

### Bosta, fulfilment

| What | State | Page | Conditions and what it leaves out |
|---|---|---|---|
| order | built | `docs-fulfillment.bosta.co/api-reference/createorder/` | POST /orders. uniqueOrderReference makes a repeated request harmless. No currency is named. |
| find by our number | built, page unclear | `docs-fulfillment.bosta.co/api-reference/createorder/list-orders/` | GET /orders?orderNumber= takes "your internal order alias/number"; the shown answer does not say under which name it comes back. |
| track | built | `docs-fulfillment.bosta.co/api-reference/createorder/get-order-by-id/` | GET /orders/{id}, with the waybill of the parcel once it is made. |
| cancel | built | `docs-fulfillment.bosta.co/api-reference/createorder/cancel-order/` | PUT /orders/{id}/cancel, while it is being made, new, or waiting for an action. |
| take back | built, page unclear | `docs-fulfillment.bosta.co/api-reference/createorder/create-return-order/` | POST /orders/return. It takes no number of ours, so a lost answer is settled by a person. |
| exchange | built, page unclear | `docs-fulfillment.bosta.co/api-reference/createorder/create-exchange-order/` | POST /orders/exchange. It takes no number of ours, so a lost answer is settled by a person. |
| notices | built, page unclear | `docs-fulfillment.bosta.co/api-reference/createorder/` | Not signed, no header, no time; whether one is sent again is not said. |
| list goods | built | `docs-fulfillment.bosta.co/api-reference/products/list-products/` | GET /inventory/products, 100 on a page. |
| make goods | built | `docs-fulfillment.bosta.co/api-reference/products/create-product/` | POST /inventory/products. The cost must be above 0 and below the price. |
| stock | built | `docs-fulfillment.bosta.co/api-reference/products/get-product-by-sku/` | On hand, free and reserved. Damaged, held and under inspection are not told. |
| places | built | `docs-fulfillment.bosta.co/api-reference/get-zones/` | GET /zones, at most once a day. |
| send goods in | not built | `docs-fulfillment.bosta.co/api-reference/purchaseorders/create-purchase-order/` | Purchase orders, with a time at the warehouse. |
| label | missing | `docs-fulfillment.bosta.co/api-reference/Api/` | Bosta prints it in its own warehouse. |
| warehouses | missing | `docs-fulfillment.bosta.co/api-reference/Api/` | No list of its warehouses, only a code in a notice. |
| all states | missing | `docs-fulfillment.bosta.co/api-reference/Api/` | The names shown in the panel are listed; those the API answers are not listed whole. |
| rates | missing | `docs-fulfillment.bosta.co/api-reference/Api/` | Not described. |
| statements | missing | `docs-fulfillment.bosta.co/api-reference/Api/` | Not described: the shared statements read a file. |
| test environment | missing | `docs-fulfillment.bosta.co/api-reference/Api/` | None is named. |
| limits | missing | `docs-fulfillment.bosta.co/api-reference/Api/` | 429 is named without a number. |

### Flextock

Pages below `help.flextock.com/external-integration/`, without a version.

| What | State | Page | Conditions and what it leaves out |
|---|---|---|---|
| sign in | built, page unclear | `getting-started.md` | POST /base/auth/. How long a token lives and the shape of a renewed one are not said: it is used until refused. |
| list goods | built | `products.md` | POST list-products/, all at once. |
| make goods | built | `products.md` | POST create-products/. 200 whatever became of each product. A picture is required. |
| stock | built | `inventory.md` | POST inventory-levels/ by SKU, 10 in a minute. Free, reserved, and damaged by reason. |
| order | built | `orders.md` | POST create-order/. Its answer does not name Flextock's own code of the order, which a person copies from the portal. |
| find by our number | built | `orders.md` | POST order-status/, up to 100 numbers, 10 in a minute. |
| track | built | `orders.md` | POST order-status/. |
| cancel | built | `orders.md` | POST cancel-order/, by Flextock's code. |
| label | built | `orders.md` | POST order-awb/, by Flextock's code, 10 in a minute, for accounts of delivery or shipment alone. It marks the order as printed. |
| take back | built | `orders.md` | POST create-return-order/, by Flextock's code. Its answer names no number, so a return cannot be followed from here. |
| notices | missing | `orders.md` | None: states are asked for. |
| exchange | missing | `orders.md` | The word is named as a kind of order, and no way to make one. |
| change order | missing | `orders.md` | No way to change an order that is made. |
| pickup | missing | `orders.md` | Not described. |
| held stock | missing | `inventory.md` | Goods held back and goods under inspection are not told. |
| places | missing | `orders.md` | City and area in Flextock's spelling, whose list its account manager sends: it is read in from a file. |
| courier codes | missing | `orders.md` | The codes of couriers for an order the shop sends itself come from the account manager. |
| rates | missing | `getting-started.md` | Not described. |
| volumetric weight | missing | `getting-started.md` | Not described: from the contract. |
| statements | missing | `getting-started.md` | Not described: the shared statements read a file. |
| test environment | missing | `getting-started.md` | None is named. |

## What is missing from each company

**Bosta:** a test environment; prices with currency, rounding and validity; the divisor and step of weight by size; how statements are read by interface; the answer of a search for a number that is not there, and for a number used twice; whether a key may search and ask for a pickup; whether a message is sent again and how the fulfilment service proves its own; every state the fulfilment service answers; how many requests are allowed; damaged and held stock; a number of ours on a return to its warehouse.

**Flextock:** a test environment; its own code of an order in the answer that makes it; the list of cities and areas, and the codes of couriers; messages; an exchange; a pickup; goods on the way in; held stock and stock under inspection; prices; statements; how long a token lives; a number for a return, to follow it by.

## Decisions, each easy to change

1. Labels of Flextock count as a change, because its page says that the order is marked as printed.
2. Flextock's own code (`FTT…`) is typed by a person from its portal and believed only after Flextock shows the same goods under it. Cancelling, labels and returns wait for it.
3. Where the shop sends goods out of Flextock itself, its waybill is typed in. The same units cannot also be booked with Bosta from here, because one unit has one sender.
4. An exchange is like for like. Other goods have another price, and that is a sale.
5. Opening the parcel before paying is refused at Bosta: it wants pictures whose form is not described.
6. Of two parcels that wait for the same stock, the one made first goes first.
7. Flextock is asked for stock by SKU only: without SKUs its page marks what it told as read, for everybody.
8. No telephone rule for Egypt ships with this; `gcc.storefronts.phone.EG` belongs to whoever opens that market.

## Questions

1. May the same goods be prepared by Flextock and delivered by a Bosta account of ours, booked from here? It needs one parcel with two companies, which the book of parcels does not know.
2. Who delivers under the contract with Flextock, and who gives the cash collected at the door to the shop?
3. May a parcel be opened before paying?

## Files of others that were changed

`PersonalDataScrub` (the note to the courier is emptied in a copy), `ExternalOperations` (the word `document`), `ProviderHttp` (the content of a label is not logged), `SecretRedactor` (`access`, `refresh`), `ProviderConfig::seenWith`, `FulfillmentQueue`, `FulfillmentPollCommand`, `FulfillmentServiceProvider`, the routes of the messages.

## Lines proposed for lists kept by hand

Left red on purpose; whoever keeps the lists decides.

- `docs/gcc/table-ownership.json`: `entrusted_parcels`, `entrusted_parcel_units`, `entrusted_errands`, `entrusted_goods`, `entrusted_stock`, `entrusted_places`, `entrusted_notices` and `entrusted_pickups` → Fulfillment.
- `PersonalColumns`, the reasons of `EveryPersonalColumnOfACopyIsAnsweredForTest`: `entrusted_parcels.place_identity`, `entrusted_parcels.place_fields`, `entrusted_places.identity`, `entrusted_places.parent_identity` and `carrier_parcel_steps.reason` stay in a copy. They are the company's own numbers and names of a city or district, and its word for why goods come back; none holds a street, name or telephone. `entrusted_parcels.courier_note` is emptied in `PersonalDataScrub`.
- `NoTestReachesALiveProviderTest::PROVIDER_ENDPOINTS`: `app.bosta.co`, `api-fulfillment.bosta.co`, `api.flextock.com`. The application dials them, and the tests fake them.
