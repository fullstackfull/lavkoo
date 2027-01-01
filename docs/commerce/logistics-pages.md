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
| The report by company | What did each company cost, deliver, lose and still owe, within one market, period and service? |

On the page of an order: the choice by hand for one parcel.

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
| The plan | built |
| The keys of a role, the switch "separate permissions for shipping", and what each standing page asks for | built |
| A seller reads the parcels of their own goods: a card on the order in the panel, `GET api/v3/seller/orders/{id}/parcels` for the app, the switch "sellers see the parcels of their orders" | built |
| Everything else | not built |

**First step for whoever goes on:** read the table above, then `app/Services/Fulfillment/Decision` as it stands on the base.

## Lines proposed for the guards

Two lists kept by hand stay red until whoever keeps them adds these.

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
