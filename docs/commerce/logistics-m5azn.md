# M5AZN: Saudi Arabia, the Emirates and Oman

M5AZN sends its own goods to the shop's customer. Each account is a seller's account at ONE of its branches. Everything here runs on a **simulator**: no account was called, no key was used, no order left. How the connection that stands works is in [docs/integrations/m5azn.md](../integrations/m5azn.md).

## Where it stands

**Done** (built, passed on the simulator):

| Piece | Where |
|---|---|
| The Saudi account that stands goes on as it did: same requests, no more questions to the database | `ASaudiShipmentTravelsAsItDidTest` |
| The branches' differences in one place; one branch's keys refused at another branch's server | `M5aznBranch`, `M5aznBranchesTest` |
| The wallet and the tracking of an order, read only. They wait for a real answer, because neither response is documented | `M5aznAdapter::walletBalance()`, `trackingOf()` |
| Several accounts in one branch, each with its own sign-in, goods, costs, stock, mappings and money; 7 shops x 3 branches | `M5aznAccountIsolationTest`, migration `2027_09_11_100000` |

**Half done:** nothing is left half written.

**Next, in this order:**

1. Roads and cash. A class of its own (`M5aznRoads`), three facts to a road and to its cash: what the terms say (`M5aznBranch::candidateDestinations()`), what was proved on the account (reference and day), what the owner chose. Open only when proved and chosen; a further account without a row has none; the account that stands asks `ProviderRouteSupport` where it has no row. Checked in `M5aznAdapter::preflight()`. If `claude/log-decision` has been pushed, use its contracts instead.
2. Chinese supply: staging has to keep the `product_type` an item was listed under; no cash on it, and parcels of its own.
3. One lasting number for each parcel (`M5aznPayloadBuilder` sends the order's number, so a second parcel of one order sends the same `id`): a table unique on (account, number), the order's number for the first parcel, a derived one after it, kept for a retry and for `reconcileSubmission()`; old orders are still found by the order's number. Behind a switch for the account that stands.
4. The tests of the roads, OMR in three decimals at the door, and a warehouse in Oman selling elsewhere.

**First step for whoever goes on:** `M5aznAccountsTestCase::openFurther()` opens an account on the simulator. Run one file with `APP_KEY` taken from `.env.example`.

## How a further account works

`ProviderConnectionManager::openFurther()` makes it: shut, in dry run, selling in no shop, and only with its currencies named. It is a row of `integration_settings` with an `account_key`, and it is found by its **id** alone; asking by country always gives the account that country has always had. Its rows in the catalogue, the mappings and the sync states carry its id in `account_id` (0 is the account of the country, as today), under the list key `SA#17` (`RowsOfAnAccount`).

`sells_in` names the shops it may sell in, so goods in Oman can be sold in another market. An import goes, unpublished, into that one shop; an account with several shops waits for a person. `AccountThatSupplies` says whose goods a product is, by the item it is matched to, and an order's line keeps that account.

There is **no screen** for a further account yet: the centre's pages belong to the Pages part and ask for an account by its country.

## Lines for the owners of other files

- `ProviderOrderDispatcher::dispatch()`: `ofAccount($account->country)` should be `ofAccount($account->listKey())`; until then a further account's last send is noted under its country.
- `ProviderStockOwnership::controlledVariantKeys()`: should ask `AccountThatSupplies` and use `listKey()`; until then a further account's stock is not seen as the warehouse's in the product form.
- `ProviderOrderDispatcher::providerHold()` asks `ProviderRouteSupport`, which knows `SA:SA` only: no other road opens before it asks the account.
- `SalesChannels/Dispatch/DispatchGate::carrierAccountOf()`: the same; until then an outside order for a further account's goods waits for a person.
- `GccMigrationsContractTest::NOT_EXPAND_ONLY` is red until it names `2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country.php`: wide key added before the narrow one is dropped, each step asks `hasIndex()`, and the defaults keep older code's rows colliding as they did.
- `SaudiLiteralsAllowListTest` is red until it names `M5aznBranch.php`, `SA` 3 times: the branch list of the supplier.

## What was read, and what was not (2027-01-01)

| Address | Read? |
|---|---|
| `m5azn-api.stoplight.io/docs/m5azn-api-documentation` | **read**: version 1.0.0, last changed 2026-11-17. The page is drawn by a script, so its public pages were opened in a browser; no operation was tried and the mock server was not used |
| `m5azn.com/ar/term-condition` (article 31), `/ar/cash-on-delivery`, `/ar`, `/en/` | **not read**: the site answers 403 to an automated reader, and it was not got around |
| `m5azn.ae/ar/agrement`, `/ar/cash-on-delivery`, `/ar` | **not read**: the name was not found from here |
| `m5azn.om/ar/agrement`, `/ar/cash-on-delivery`, `/ar/about`, `/ar/features`, `/ar` | **not read**: 522 twice |

So the roads, the cash and the Chinese supply below are known from the owner's order of 2027-01-01, which cites the two agreements. A person should open them and write the day beside each line.

## The interface is one, the servers are three

| Branch | Server | Roads the terms are said to offer |
|---|---|---|
| Saudi Arabia | `https://m5azn.com` | SA to SA, AE, KW, BH, QA, OM |
| The Emirates | `https://m5azn.ae` | AE to AE, SA, KW, BH, QA, OM |
| Oman | `https://m5azn.om` | none found; OM to OM stands apart as conditional |

No field, header or signature differs by branch in the documentation. Since the guide of 2026-11-05 was written, two operations were added: **order tracking** (`GET /api/v1/order/tracking/{order_id}`) and **the wallet** (`GET /api/services/wallet`), which makes eleven. Neither has a documented response, so each is read only through a field map a person has verified on a real answer. The wallet names no currency; ours is then shown as unknown and never assumed.

An account of a branch that was given no address uses its own branch's server. It used to fall back to the Saudi one, which would have shown an Emirati account's password to the Saudi server.

## What the company has to answer

For all three branches, because the documentation is silent:

1. The response of creating an order, of the order list, of tracking and of the wallet, with one example each.
2. What happens when the same `id` is sent twice, and which values of `id` are accepted (the schema says text, the sample shows a number) and how long it may be.
3. How an order is cancelled or returned, and who bears it.
4. The currency of the catalogue's cost, of `total`, of `cod_amount` and of the wallet, for each branch.
5. How and when the cash collected is paid over, and a statement to compare it with.
6. Limits on the number of requests, error codes, and whether messages about an order can be sent to us.
7. Which `product_type` is the Chinese supply (`ali_express` alone, or `global` too).

For one branch:

- **Saudi Arabia:** confirmation in writing of article 31's roads and of cash on each.
- **The Emirates:** the same for its own agreement; whether an Emirati account sees another catalogue than the Saudi one.
- **Oman:** whether it delivers inside Oman and from which warehouse, whether it takes cash, and any table of countries. None was found.
