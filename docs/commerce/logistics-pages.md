# The pages of shipping: which company, which account, what it does and for whom

The part `claude/log-pages` of [logistics.md](logistics.md). It draws and guards; it decides nothing. Who may ship what for whom is answered by `app/Services/Fulfillment/Decision` of `claude/log-decision`, the report by company by `claude/log-running`. These pages ask no company anything by being opened or saved.

## What stood before and stays

| Page | Address | What changes |
|---|---|---|
| The centre of the carriers | `/admin/fulfillment-providers` | a line that leads to "who ships for whom"; every card stays |
| An account of M5AZN or Torod | `.../{provider}?account=` | nothing |
| OTO and its accounts | `.../oto`, `.../oto/{account}/{tab}` | nothing |
| The desk of places, goods, stock and money | `.../desk/{carrier}/...` | nothing |
| Places and their matching | `.../places` | nothing |
| Shipments and the log | `.../fulfillments`, `.../logs` | nothing |

## The new pages

All under `/admin/fulfillment-providers/who-ships`, in the area sheet `dispatch`.

| Page | Its one question |
|---|---|
| The companies | Which companies do I have, and which of their accounts has any work at all? New ones read "not assigned". |
| One account | What is this account, what was proved, and what is missing? |
| Its work | What may it do, and how far may each operation go by itself? |
| Its roads | Where may it ship: what the terms say, what was proved, what I chose, and cash at the door apart. |
| The rules | Who ships for whom, in which order, and since when? |
| One rule | The editor: several choices and exceptions, the summary in words before it is saved, the effect on a safe sample, the versions and the way back. |
| Try an order | Who would ship this, who would not, and why? No call outside. |
| Order from several places | Which warehouse sends in this market, and how is the one delivery price shared? |
| The report by company | What did each company cost, deliver, lose and still owe, within one market, period and service? |
| What it keeps (Bosta, Flextock) | What did the company tell us: places, matches, stock, and the visits of its courier? |
| Its files (Mylerz) | Which file goes out, which came back, and what would it do? |
| What it needs from us (Aramex, Mylerz) | What is still missing: a code of the contract, a place the parcels leave from, its hours? |
| Its courier (Aramex) | Which parcels wait, when does the courier come, and which price went up? |
| Its goods (a further account of M5AZN), and how they come into the shop | What does it supply, what was taken, and by which switches, price and checked map? |

From the page of an order, `who-ships/orders/{order}`: who ships each parcel, and the choice by hand for one of them.

## Who may do what

Keys of a role, each given by name and held by nobody until then. Opening the pages asks for the module `3rd_party_setup`, as today.

| Key | Allows |
|---|---|
| `logistics_accounts` | open and change an account, its roles, operations, roads and switches |
| `logistics_secrets` | see which keys are stored, masked, and write new ones |
| `logistics_policy_write` | write a rule or a version of one |
| `logistics_policy_approve` | put a version into force or go back to an older one |
| `logistics_book` | book, and choose by hand for one parcel |
| `logistics_cancel` | cancel a booking |
| `logistics_return` | ask for goods to come back |
| `logistics_cash` | settle the cash of a company |

What stood before keeps its own rule (`3rd_party_setup`) until the owner turns on "separate permissions for shipping"; the keys are then asked there as well. Every key is narrowed by the shop, the legal entity and the countries of the employee. Whoever wrote a version may be kept from approving it by the second approver that stands (`App\Services\Approvals`).

## What each reader sees

| Reader | Sees | Never |
|---|---|---|
| Owner and staff | the whole decision, by permission | a stored key in full |
| Seller | their own parcels, state, tracking, what holds them | what the platform pays, another seller's parcel, the name of a supplier's warehouse |
| Customer | services that can really be used, price, days, each parcel and its tracking | the company's account, the cost, the warehouse, a name the owner did not choose to show |
| An older app | the answer it knows, unchanged | |

## Order of work

1. This plan.
2. The keys of a role and their switch.
3. The companies and one account, over what stands.
4. Work, roads, rules, versions, "try an order", the choice by hand: over the contracts of DECISION.
5. The seller's and the customer's side, and the two apps where they use shipping.
6. The report, over RUNNING.
7. Pictures, and the guide for the owner, `logistics-guide-ar.md`.

## How far

| Piece | State |
|---|---|
| The plan; the keys of a role; the switch "separate permissions for shipping", and what each standing page asks for | built |
| The companies, one account, its work, its roads; the stop of new bookings; the read-only check; who changed what | built |
| The rules: draft, words before saving, effect on made-up parcels, versions, way back, on and off | built, over DECISION |
| Try an order; who ships each parcel of an order, and the choice by hand | built, over DECISION |
| The report by company | built, over RUNNING |
| The seller: a card on the order in the panel, `GET api/v3/seller/orders/{id}/parcels`, the seller app | built; the app waits in a draft request |
| The customer: the company's name on a parcel only where the rule shows it, on the website and in the app | built; the app waits in a draft request |
| The guide for the owner and pictures with made-up data | built: [logistics-guide-ar.md](logistics-guide-ar.md) |
| Bosta and Flextock: places, matches of goods, stock, the courier; each asked by a button of its own | built |
| Mylerz: the waiting parcels go out as a file nobody keeps; waybills and states are looked at, then taken | built |
| M5AZN: the goods of a further account, its import and its maps; `SuppliedProducts` and one part draw both kinds of account | built |
| A condition the shop does not record (`RuleFact::isRecorded()`) is shown, says so and cannot be picked; areas, groups of customers and kinds of goods are chosen from a list | built |
| A price of a company on the page of an account | not built: no part keeps one yet |
| Aramex and Mylerz: the places their parcels leave from with their hours, and the codes of Aramex's contract; the page of a parcel names the hours that are missing | built |
| Cash at the door has one answer (`VerifiedForCash`): for Aramex, Mylerz, Bosta, Flextock, the branches of M5AZN and OTO it is the role "cash at the door", proved and given; a proof taken back closes it. Torod and the first account of M5AZN keep `cod_verified`. OTO's page shows the answer and no longer ticks it. For OTO it decides only where several collect one order's cash, as its tick did | built |
| What a person tells Bosta or Flextock of a parcel before its booking: size, opening, a word for the courier, the shop's own courier and waybill. On the page of the parcel; on the page of its order where the company takes no parcel without it | built |
| A parcel booked in the company's own panel is followed here (`EntrustedParcels::follow`), and the code Flextock gave an order is kept once Flextock knows it (`learnCode`): the page «حُجز عندها» of an account of Bosta or Flextock | built |
| Aramex: its courier is asked for, looked for and called off; a price that went up waits there for a person | built |
| «جرّب طلباً» for a return or an exchange, with the company that delivered it | built, over DECISION |
| English and Arabic with long names, wide and phone: nothing is cut on the fifteen pages | looked at |
| Order from several places, for each market: which warehouse sends, and how one delivery price is shared among the parcels; the reason of the warehouse is read on the page of the order | built, over DECISION |
| Prices: the contract of an account, how a price is made in «جرّب طلباً», the three prices of each parcel of an order | built, over DECISION. Costs are read with `operational_costs` only, here and in the report |
| The return or exchange of one parcel given to a company by hand, with the reason, and left to the rules again: on the page of the delivered parcel. `StepsOfAParcel::chooseWhoGoes()` keeps it under the name by which the next ask looks, so the ask reads it before the rules; choosing asks no company. Another company than the one that brought it is arranged there, and its number is written here. Only for companies whose steps are asked from that page | built, over DECISION |
| Storage billed for no parcel: the choice is on the page of places (RUNNING); the page of an account shows this month and the last, and who bears it or why it stays one sum | built; an account that stood before has no such page, its storage is in the report |
| A trial against a real company | not run: it needs an account of the owner |

**First step for whoever goes on:** `app/Services/Fulfillment/Centre` for what the pages show, `app/Http/Controllers/Admin/Fulfillment/WhoShips` for what they take.

## Questions for the owner

- The page of a parcel shows what the carrier charged. For an account of a new company only who may read costs sees it. For Torod, the first account of M5AZN and OTO everybody who opens the page sees it, as before. Should the same right be asked there too?
- An OTO account that had *settlement verified* ticked is closed for cash shared between several collectors until its role "cash at the door" is proved and given. The old tick is kept in its settings and read by nothing. Is the contract at hand to prove it?

## The way back

Everything is off until the owner turns it on. In this order: switch the rules off on their page (`who_ships_status`), stop new bookings on the account, switch "separate permissions for shipping" and "sellers see the parcels of their orders" off. Orders then go the way they went, and parcels that were booked stay with their company. Nothing has to be deleted. `2027_09_15_100000_keep_the_draft_of_who_ships_for_whom` goes back by itself and takes only the draft with it. `2027_09_15_100100_keep_why_a_return_was_given_by_hand` takes back only the written reasons; without it the choice of a return is not offered. The apps read the new answers only where they are there, so either side can go first or back alone.

## Lines proposed for the guards

These lists kept by hand stay red until whoever keeps them adds these lines. Other names the same tests give belong to the parts before this one.

`tests/Unit/Architecture/TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest.php`, in the list of the methods that ask the grant of an order, in its order of the alphabet (the market bound itself is driven in `SellerMarketRowBoundTest`):

```php
'OrderController::parcels',
```

`tests/Fixtures/feature-preservation/guards-added-since.php`, one entry:

```php
'App\Http\Middleware\EnsureLogisticsRight' => [
    'why' => 'Asks for the right a step of shipping needs once the shop has set the rights of shipping apart. It lets everything through until then, and a page that only shows always.',
    'on' => [
        'GET admin/fulfillment-providers',
        'GET admin/fulfillment-providers/fulfillments',
        'GET admin/fulfillment-providers/fulfillments/{id}',
        'GET admin/fulfillment-providers/logs',
        'GET admin/fulfillment-providers/m5azn/products',
        'GET admin/fulfillment-providers/torod-point/cities/internal-search',
        'GET admin/fulfillment-providers/torod-point/cities/search',
        'GET admin/fulfillment-providers/torod-point/matching',
        'GET admin/fulfillment-providers/torod-point/products/search',
        'GET admin/fulfillment-providers/{provider}',
        'GET admin/fulfillment-providers/{provider}/verification/{run}',
        'POST admin/fulfillment-providers/fulfillments/{id}/label',
        'POST admin/fulfillment-providers/fulfillments/{id}/{action}',
        'POST admin/fulfillment-providers/m5azn/products/import-all',
        'POST admin/fulfillment-providers/m5azn/products/{item}/import',
        'POST admin/fulfillment-providers/torod-point/cities/alias',
        'POST admin/fulfillment-providers/torod-point/cities/discover',
        'POST admin/fulfillment-providers/torod-point/cities/mappings/approve',
        'POST admin/fulfillment-providers/torod-point/cities/mappings/reject',
        'POST admin/fulfillment-providers/torod-point/cities/mappings/{mapping}/retire',
        'POST admin/fulfillment-providers/torod-point/invoice-round-trip',
        'POST admin/fulfillment-providers/torod-point/invoice-round-trip/withdraw',
        'POST admin/fulfillment-providers/torod-point/matching/approve',
        'POST admin/fulfillment-providers/torod-point/matching/push',
        'POST admin/fulfillment-providers/torod-point/matching/stock',
        'POST admin/fulfillment-providers/torod-point/matching/{mapping}/retire',
        'POST admin/fulfillment-providers/{provider}',
        'POST admin/fulfillment-providers/{provider}/field-map/{capability}',
        'POST admin/fulfillment-providers/{provider}/field-map/{capability}/sample',
        'POST admin/fulfillment-providers/{provider}/sync/{task}',
        'POST admin/fulfillment-providers/{provider}/test',
        'POST admin/fulfillment-providers/{provider}/verification',
        'POST admin/fulfillment-providers/{provider}/webhook-secret',
    ],
],
```

`tests/Support/StaffOrderInventory.php`:

```php
ParcelsOfAnOrderController::class => [
    'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
    'reason' => 'Who ships each parcel of ONE order: every action is `order.route:order` in StaffIntegrationRoutes, so it follows the country of the order.',
],
```

`tests/Support/StaffProductInventory.php`:

```php
TryAnOrderController::class => [
    'class' => self::SCOPED, 'slice' => 'slice 6',
    'reason' => 'A made-up parcel, over the rules of every market at once: `unavailable` in StaffIntegrationRoutes, so it is refused to anybody who is restricted.',
],
```

`tests/Support/StaffGovernanceInventory.php`, both read names only: `RulesController` the names of the roles a ban may let pass, `ParcelsOfAnOrderController` the role of whoever chooses by hand. The rules are refused to anybody who is restricted; the parcels follow their order.

`tests/Feature/StaffScope/EveryIntegrationSettingsRouteSaysWhoseItIsTest.php`, `NOBODYS_IN_PARTICULAR`:

```php
'ReportController@show' => 'one market at a time, and it asks itself whether the market is one of the employee\'s (PageOfTheReport)',
```

`docs/` of the staff scope: the three routes `who-ships/orders/{order}` (look, choose, ask again) under the orders, and `who-ships/try` under the products. `StaffSliceSixScreensTest` counts the controllers of the slice: nine of `WhoShips` and the parts before raise it to 38.

`docs/gcc/table-ownership.json`: `who_ships_drafts` → Fulfillment.

`ACompanyIsWrittenFromItsCountryTest`, `READS_ONLY`: `app/Http/Controllers/Admin/Fulfillment/WhoShips/AccountController.php` and `app/Services/Fulfillment/Centre/HistoryOfAnAccount.php`. Which company of ours signed the contract is typed from the contract; no document is issued from it.

`tests/Fixtures/storefront-key-stored-readings.php`, which shop an account serves: see the names and counts the test prints for `WhoShips/AccountController`, `WhoShips/CompaniesController`, `Centre/MarketOfAnAccount`, `Centre/HistoryOfAnAccount` and the pages `who-ships/account` and `who-ships/index`.

The register of words one side bounds alone: `app/Services/Fulfillment/Centre/OrderToTry.php choice` and `brought_by`. Each is an account and a service of a made-up parcel, read and never kept.

`EveryCredentialWriteOfThePanelAsksAgainTest`, `OF_THE_PLATFORM`: the three writes of a company's account, which ask for the password and a second person already: `POST admin/fulfillment-providers/who-ships`, `POST admin/fulfillment-providers/who-ships/{carrier}/{account}` and `POST admin/fulfillment-providers/who-ships/{carrier}/{account}/keys`.

`TheRedesignLosesNoFunctionTest`: the routes that stood under `/admin/fulfillment-providers` have one middleware more, `EnsureLogisticsRight`. It asks nothing until "separate permissions for shipping" is switched on. No route is gone.

`TheIntegrationMap`, `EveryPageIsInTheDesignRegisterTest` (`places/file.blade.php` waits) and the lists of hosts belong to the parts before.

For the pages of Bosta and Flextock, Mylerz and the further accounts of M5AZN:

- `StaffProductInventory`: `KeptByTheCompanyController` and `SuppliedGoodsController`, `SCOPED`, slice 6: every action is `shipping_account` in StaffIntegrationRoutes, the market of the account; a product is found by its code or out of the account's own list.
- `StaffOrderInventory`: `FilesByHandController` and `CourierController`, `SCOPED`, slice 6: the same rule; each reads the parcels of that account only.
- The document of the staff scopes lists `who-ships/{carrier}/{account}/kept`, `/kept/goods`, `/kept/goods/pair`, `/kept/goods/make`, `/goods` and `/goods/take/{item}` under the products.
- `StaffSliceSixScreensTest` counts six controllers of `WhoShips` more, `NeedsController` the last; `WarehousesController` reads names of warehouses only and is `unavailable` to anybody who is restricted.
- `StaffOrderInventory`: `WishesOfAParcelController`, `SCOPED`, slice 6: one parcel by its order. The document of the staff scopes lists `fulfillments/{id}/wishes` and `who-ships/orders/{order}/make` under the orders, and `StaffSliceSixScreensTest` counts one controller more.
- `StaffOrderInventory`: `WhoBringsItBackController` and `BookedThereController`, `SCOPED`, slice 6: one parcel by its order, and an order of the shop the account serves. The document of the staff scopes lists `fulfillments/{id}/back-with`, `who-ships/{carrier}/{account}/booked` and `/booked/{fulfillment}/code` under the orders, and `StaffSliceSixScreensTest` counts both.
- `storefront-key-stored-readings.php`: `fulfillment-show.blade.php`, the market of the order, to ask who may read its costs; one reading more in `PageOfAnAccount` and in `_own-parcel.blade.php`.
- `EveryColumnAddedToOurOwnTablesRollsBackTest`, `REACHES_OUR_OWN_TABLES`: `'2027_09_15_100100_keep_why_a_return_was_given_by_hand.php',` (its way back is driven in `APersonNamesWhoBringsGoodsBackTest`).
- `storefront-key-stored-readings.php`: `PageOfWhatWasBookedThere.php`, the order of the shop an account serves; two readings more in `_own-parcel.blade.php`.
