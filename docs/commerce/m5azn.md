# M5AZN: Saudi Arabia, the Emirates and Oman

M5AZN sends its own goods to the shop's customer. Each account is a seller's account at ONE of its branches. Everything here runs on a **simulator**: no account was called, no key was used, no order left. How the connection that stands works is in [docs/integrations/m5azn.md](../integrations/m5azn.md).

## Where it stands

| Piece | State |
|---|---|
| The Saudi account that stands | goes on as it did; its guard `ASaudiShipmentTravelsAsItDidTest` is green |
| The branches' differences in one place (`M5aznBranch`) | built · passed on the simulator |
| The keys of one branch's account refused at another branch's server | built · passed on the simulator |
| The wallet's balance and the tracking of an order, read only | built · wait for a real answer: neither response is documented |
| Several accounts in one branch, each with its own lists | next |
| One lasting number for each parcel | next |
| Roads, cash, Chinese supply | next |

**First step for whoever goes on:** `tests/Feature/Fulfillment/M5aznAccountsTestCase.php` opens accounts on the simulator; `M5aznClient` is the one door out.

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
