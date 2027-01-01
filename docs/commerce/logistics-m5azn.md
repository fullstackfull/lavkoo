# M5AZN: Saudi Arabia, the Emirates and Oman

M5AZN sends its own goods to the shop's customer. Each account is a seller's account at ONE of its branches. Everything here runs on a **simulator**: no account was called, no key was used, no order left. How the connection that stands works is in [docs/integrations/m5azn.md](../integrations/m5azn.md).

## Where it stands

**Done** (built, passed on the simulator; nothing is open):

| Piece | Where |
|---|---|
| The Saudi account that stood before goes on as it did: same requests, no more questions to the database | `ASaudiShipmentTravelsAsItDidTest` |
| The branches' differences in one place; one branch's keys refused at another branch's server | `M5aznBranch`, `M5aznBranchesTest` |
| What M5AZN's documents say, for DECISION's pages: branches, services, roles, operations, 12 roads, what is missing | `M5aznConnector` |
| Several accounts in one branch, each with its own sign-in, token, goods, costs, stock, mappings and money; 7 shops x 3 branches | `M5aznAccountIsolationTest` |
| Roads and cash by DECISION's three facts, asked before a parcel leaves; cash in the account's own money and up to its limit | `M5aznParcelRules`, `M5aznRoadsAndParcelsTest` |
| Goods from abroad: no cash, and never in one parcel with the branch's own stock | `M5aznSupply` |
| One lasting number for each parcel of an account | `M5aznOrderNumbers` |
| The wallet and the tracking of an order, read only. They wait for a real answer: neither response is documented | `M5aznAdapter::walletBalance()`, `trackingOf()` |

**Half done:** a further account cannot send a real order through the whole engine on any road but `SA:SA`, because the dispatcher still asks the configuration first. See the lines below.

**Next:** take DECISION's rules when they are pushed; then the lines below, by the owners of those files. An order whose lines are of two accounts, or of two supplies, is held for a person until the order is split by account and supply.

**First step for whoever goes on:** `M5aznAccountsTestCase::openFurther()` opens an account on the simulator. Run one file with `APP_KEY` taken from `.env.example`.

## How a further account works

It is a row of `carrier_accounts`, opened with `CarrierAccountBook::of('m5azn')->open()` ([log-decision.md](log-decision.md)), numbered from 1000001 and found by that number alone. Its rows in the catalogue, the mappings and the sync states carry the number in `account_id` (0 is the account of the country, as today), under the list key `SA#1000001` (`RowsOfAnAccount`).

`storefront_country` names the one shop it sells in, so goods in Oman can be sold in another market. Without it nothing is imported. An import goes there unpublished. `AccountThatSupplies` says whose goods a product is, by the item it is matched to, and an order's line keeps that account.

**Numbers.** M5AZN has one numeric reference. The first parcel of an order is sent under the order's number; a later one under that number x 100 + 1, or the next that is free. A number is taken before the request leaves and never given again, so a second attempt and the search for a lost answer use it too. Where another installation shares the account, a person sets `order_number_offset`. Where none is free the parcel waits for a person. The Saudi account that stood before sends the order's number until `lasting_order_numbers` is switched on for it. How long a number M5AZN accepts is not documented.

**Supplies.** M5AZN has four lists: `local`, `global`, `ali_express`, `digital`. Only `local` is taken as the branch's own stock; the other three go without cash until the company says which come from China. A line whose list is not known goes without cash too.

There is **no M5AZN screen** for a further account yet: its catalogue and import pages ask for an account by its country, and belong to the Pages part.

## Operations of a further account

| Operation | Saudi Arabia | The Emirates | Oman |
|---|---|---|---|
| Sign in, catalogue, details, categories, changes of stock | tested on a simulator | the same | the same |
| Create an order | tested on a simulator | the same | the same |
| Order list and details, looking for a lost answer | tested on a simulator; waits for a verified map | the same | the same |
| Tracking, wallet | built; wait for a real answer | the same | the same |
| Roads | 6 candidates, closed | 6 candidates, closed | none; `OM:OM` waits for the company |
| Cash at the door | closed on each road | closed on each road | closed |
| Cancel, return, statement of cash, messages to us | not documented: a person | the same | the same |

## Lines for the owners of other files

- `ProviderOrderDispatcher::providerHold()`: ask `app(StandingOfAccounts::class)->ofConfig($config)->road($source, $destination)->isOpen` in place of `ProviderRouteSupport::serves(...)`. It answers the same for an account nobody wrote about. `ShippingEligibility` and `PaymentMethodsOnTheRoute` need the same question.
- `ProviderOrderDispatcher::dispatch()`: `ofAccount($account->country)` should be `ofAccount($account->listKey())`; until then a further account's last send is noted under its country.
- `ProviderStockOwnership::controlledVariantKeys()`: ask `AccountThatSupplies` and use `listKey()`; until then the product form does not see a further account's stock as the warehouse's.
- `SalesChannels/Dispatch/DispatchGate::carrierAccountOf()`: the same; until then an outside order for such goods waits for a person.
- `GccMigrationsContractTest::NOT_EXPAND_ONLY` is red until it names `2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country.php`: wide key added before the narrow one is dropped, each step asks `hasIndex()`, and the default 0 keeps older code's rows colliding as they did.
- `SaudiLiteralsAllowListTest` is red until it names `M5aznBranch.php`, `SA` 3 times: the list of the supplier's branches.
- `docs/gcc/table-ownership.json`: `m5azn_order_numbers` belongs to Fulfillment.
- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest` and `storefront-key-stored-readings.php` are red until they name `Support/ProviderConfig.php`: one constant and `shopItSellsIn()`, both the shop an account was opened for.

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
