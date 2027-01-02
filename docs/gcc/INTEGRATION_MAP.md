# The ten integrations, classified

**What this is.** One current map of every external integration this platform talks to, each with the five-way classification the plan asks
for and the three-way split between *code in this repository*, *legacy pull-request state* and *production*. It replaces the table in
Discovery report `06-git-lineage-legacy-prs.md` section 5 (2026-11-12), which predates the 86 drafts and names no row for Torod Point or
M5AZN (H2-18).

**Read it with the dates.** Every row was read again on **2026-12-23**, on the tree this file stands in. Nothing here is a reading of the live
server: the production column says UNKNOWN until an administrator reads the server and dates it
([SERVER_PREFLIGHT.md](./SERVER_PREFLIGHT.md)), which this repository cannot do for itself. Saying UNKNOWN is the point of the column.
`tests/Unit/Ci/TheIntegrationMapSeparatesThreeStatesTest.php` keeps the rest: every carrier, marketplace and gateway the code knows is named
here, no cell is empty, and every path exists.

## The five classifications

| Label | What it means here |
|---|---|
| **Implemented** | A client, an adapter or a connector exists in this repository, with tests, and nothing about it is declared unbuilt. |
| **Partially implemented** | Some of it exists and a named part does not. The part is named in the row, not left to the reader. |
| **Open PR** | The change is on an open pull request and not on `main`. |
| **Planned** | Named in the plan or the decisions, with no code. |
| **Unverified** | Code exists and nobody has seen it work against the real service from this platform. |

An integration can be Implemented *and* Unverified, and most of these are: `FULFILLMENT_INTEGRATIONS_ENABLED` and
`SALES_CHANNELS_ENABLED` both ship **off**, so none of this code has run against a real service on this platform. That is two different
facts and the table keeps them in two columns.

## The map

The old pull requests are those of `pharmacyksa98`, by the numbers [DECISIONS.md](./DECISIONS.md) records; what became of each is read from the git
history here, in
[the lineage report](./audits/2026-11-12-0115-discovery-01/06-git-lineage-legacy-prs.md). Whether one is still open over there is unknown: that
repository cannot be read from here.

| # | Integration | Kind | Classification | Code in this repository | Legacy PR | Production |
|---|---|---|---|---|---|---|
| 1 | **Torod Point** | Carrier / fulfilment | Implemented, Unverified | `app/Services/Fulfillment/Providers/TorodPoint` (adapter, payload builder, city resolver, webhooks), declared in `config/fulfillment.php` under `providers.torod_point`. Tests: `tests/Feature/Fulfillment` | Old #1 and #2 merged here as `ef843600` and `506429a8`, #4 (cities) as `0bcabe8c`, #7 and #8 (webhook, Lastmile) as `079822d3` and `a687ecbe` | UNKNOWN |
| 2 | **M5AZN** | Dropshipping supplier / fulfilment | Implemented, Unverified | `app/Services/Fulfillment/Providers/M5azn`, declared in `config/fulfillment.php` under `providers.m5azn`. Tests: `tests/Feature/Fulfillment` | Old #1 and #2 merged here as `ef843600` and `506429a8` | UNKNOWN |
| 3 | **MyFatoorah** | Payment gateway | Implemented, Unverified | `app/Services/MyFatoorah` (start, verification, settlement, refunds, webhook signature, reconciliation; one merchant account per company, off as shipped). In `PaymentGatewayCatalog` as `fatoorah`, with the older spelling `my_fatoorah` | Old #10 merged here as `8517d6ee` | UNKNOWN |
| 4 | **Paymob** | Payment gateway | Partially implemented, Unverified | `app/Http/Controllers/Payment_Methods/PaymobController.php` starts a payment and takes its return, `app/Services/Payments/PaymobTransactionInquiry.php` asks the provider what was taken. In the catalogue as `paymob_accept`. **Not built:** a refund sent to Paymob; it is made in its dashboard and recorded here | None: the controller stands in the first commit of this repository | UNKNOWN |
| 5 | **Tabby** | Buy-now-pay-later | Implemented, Unverified | `app/Services/Payments/Bnpl`: the half every provider shares (the offer, the amount range, the start, the conclusion, the reconciliation), off. The adapter that speaks to Tabby through the account of the company that sells is `app/Services/Payments/Bnpl/Providers/TabbyProvider.php`, written against what Tabby publishes; nothing was sent to it yet, which waits for a test account | None in this repository; state in the old repository UNKNOWN | UNKNOWN |
| 6 | **Tamara** | Buy-now-pay-later | Implemented, Unverified | `app/Services/Payments/Bnpl`, as for Tabby. The adapter is `app/Services/Payments/Bnpl/Providers/TamaraProvider.php`, and nothing was sent to Tamara yet either | None in this repository; state in the old repository UNKNOWN | UNKNOWN |
| 7 | **Amazon** | Marketplace (SP-API) | Implemented, Unverified | `app/Services/SalesChannels/Amazon` (sign-in, listings, feeds, reports, finances, orders, catalogue). Implements `ReadsListings`, `PublishesStockAndPrices`, `ConfirmsShipments`, `ReadsFinances`, `CreatesListings` | Old #5 merged here as `be43519e`. Old #12 (completion) brought in as `d9c76422`, on `main` with `cbf2cddb`; state in the old repository UNKNOWN | UNKNOWN |
| 8 | **Trendyol** | Marketplace | Implemented, Unverified | `app/Services/SalesChannels/Trendyol` (with its webhook manager and ingestor). Implements `ReadsListings`, `ReadsReturns`, `PublishesStockAndPrices`, `ConfirmsShipments`, `CreatesListings`, `ResolvesChannelBrands` | Old #5 merged here as `be43519e`. Old #13 brought in as `bc3742ea`, on `main` with `cbf2cddb`; state in the old repository UNKNOWN | UNKNOWN |
| 9 | **noon** | Marketplace | Partially implemented, Unverified | `app/Services/SalesChannels/Noon` (client, connector, orders, parent SKU, shipment check, product groups). An account is made in the panel (`app/Http/Controllers/Admin/SalesChannels/Support/AccountForm.php`). **Not built:** `NoonConnector` implements no `ReadsListings`, `ReadsReturns` or `ReadsFinances` | Old #14 brought in as `561e8585`, on `main` with `cbf2cddb`; state in the old repository UNKNOWN | UNKNOWN |
| 10 | **Odoo** | Accounting (XML-RPC) | Implemented, Unverified | `app/Services/Accounting/Odoo` (transport, preflight, drafts, posting run, undo links, reconciliation, one connection per company). `app/Console/ScheduleDefinition.php` runs `odoo:enqueue`, `odoo:drain` and `odoo:reconcile`, each behind switches of `config/odoo.php` that ship off | Old #15 brought in as `905571fa`, on `main` with `cbf2cddb`; state in the old repository UNKNOWN; posting was never run | UNKNOWN |

## What else the platform talks to

Not among the ten the plan names, and on this page so that nobody reads ten as all. None had a legacy pull request, except where one is named.

| Integration | Kind | Classification | Code in this repository | Legacy PR | Production |
|---|---|---|---|---|---|
| **The other gateways with a controller here** | Payment gateway | Implemented, Unverified | `app/Http/Controllers/Payment_Methods`: `ssl_commerz`, `stripe`, `flutterwave`, `paytm`, `paypal`, `paytabs`, `liqpay`, `razor_pay`, `senang_pay`, `mercadopago`, `bkash`, `paystack`, `paymera`, `mtn_cash` | None | UNKNOWN |
| **The gateways of the paid add-on** | Payment gateway | Unverified | A start route only, in `app/Services/Payments/PaymentGatewayCatalog.php`: `xendit`, `amazon_pay`, `iyzi_pay`, `hyper_pay`, `foloosi`, `ccavenue`, `pvit`, `moncash`, `thawani`, `tap`, `viva_wallet`, `hubtel`, `maxicash`, `esewa`, `swish`, `momo`, `payfast`, `worldpay`, `sixcash`, `phonepe`, `cashfree`, `instamojo`, `mercadopago_pix`. The add-on itself is not in this repository | None | UNKNOWN |
| **Ziina** | Payment gateway | Implemented, Unverified | `app/Services/Payments/Ziina`, in `PaymentGatewayCatalog` as `ziina`, off as shipped. Built from its pages and run on a simulator only. Tests: `tests/Feature/PaymentEngine` | None | UNKNOWN |
| **Bosta** | Carrier / fulfilment (Egypt) | Implemented, Unverified | `app/Services/Fulfillment/Providers/Bosta` and what it shares with Flextock in `app/Services/Fulfillment/Providers/Entrusted`, declared in `config/fulfillment.php` under `providers.bosta`. Two services, shipping and fulfilment. Built from its pages and run on a simulator only. Tests: `tests/Feature/Fulfillment/Entrusted` | None | UNKNOWN |
| **Flextock** | Fulfilment centre (Egypt) | Implemented, Unverified | `app/Services/Fulfillment/Providers/Flextock` and `app/Services/Fulfillment/Providers/Entrusted`, declared in `config/fulfillment.php` under `providers.flextock`. Built from its pages and run on a simulator only. Tests: `tests/Feature/Fulfillment/Entrusted` | None | UNKNOWN |
| **Aramex** | Carrier | Implemented, Unverified | `app/Services/Fulfillment/Providers/Aramex`, declared in `config/fulfillment.php` under `providers.aramex`. Tests: `tests/Feature/Fulfillment/Aramex` | None | UNKNOWN |
| **Mylerz** | Carrier | Partially implemented, Unverified | `app/Services/Fulfillment/Providers/Mylerz`, by files and by hand only: no public interface was found. Tests: `tests/Feature/Fulfillment/Mylerz` | None | UNKNOWN |
| **OTO** | Carrier (many companies through one account) | Implemented, Unverified | `app/Services/Fulfillment/Providers/Oto`, declared in `config/fulfillment.php` under `providers.oto`. Built from its pages and run on a simulator only. Tests: `tests/Feature/Fulfillment/Oto` | None | UNKNOWN |
| **Delivery Syria** | Courier rates | Implemented, Unverified | `app/Services/DeliverySyria` | None | UNKNOWN |
| **SPL National Address** | Address lists | Implemented, Unverified | `app/Services/Address/SplLookupsClient.php`, run by an operator | Old #4 merged here as `0bcabe8c` | UNKNOWN |
| **Firebase** | Push messages, sign-in by phone | Implemented, Unverified | `app/Services/FirebaseService.php`, `app/Traits/PushNotificationTrait.php` | None | UNKNOWN |
| **Zender, Twilio, Nexmo, 2Factor** | WhatsApp and SMS | Implemented, Unverified | `app/Services/ZenderOtpService.php`, `app/Services/ManualWhatsAppMessageService.php`, `app/Utils/SMSModule.php` | None | UNKNOWN |
| **Chatwoot** | Customer support | Implemented, Unverified | `app/Services/ChatwootService.php` | None | UNKNOWN |
| **Google, Facebook and Apple** | Maps, sign-in, reCAPTCHA | Implemented, Unverified | `app/Http/Controllers/RestAPI/v1/MapApiController.php`, `app/Http/Controllers/RestAPI/v1/auth/SocialAuthController.php`, `app/Services/RecaptchaService.php` | None | UNKNOWN |

## The pull requests of this repository that touched these integrations

Read from GitHub on 2026-12-23.

| Pull request | What it touches | State |
|---|---|---|
| [#72](https://github.com/fullstackfull/lavkoo/pull/72) `1c779d2` | `ChannelAccountCountry`: reads a Trendyol storefront and a noon country, narrows product matching to the account's country | Closed unmerged on 2026-11-24, its commits already on `main` through the integration branch |
| [#76](https://github.com/fullstackfull/lavkoo/pull/76) `0ad49d2` | Amazon Gulf marketplace ids (SA, AE) for product matching | Closed unmerged on 2026-11-24, the same way |
| [#83](https://github.com/fullstackfull/lavkoo/pull/83) `8ff3410` | CI evidence only; changes no integration | Merged on 2026-11-23 |
| [#234](https://github.com/fullstackfull/lavkoo/pull/234), [#235](https://github.com/fullstackfull/lavkoo/pull/235), [#236](https://github.com/fullstackfull/lavkoo/pull/236) | The payment gateways, their accounts per company, MyFatoorah, Odoo per company and the shared half of paying later | Open drafts, stacked; not on `main` |

## Documentation that was out of date

The map is only as good as the prose around it, and five lines in this repository said the opposite of what the code does. Corrected in the
same batch as this file:

| File | What it said | What is true |
|---|---|---|
| `docs/sales-channels/README.md:3` | Odoo is only an extension point; noon is not built at all | both have connectors and tests; noon's gaps are named in row 9 above |
| `docs/sales-channels/odoo-accounting.md:3` | 'not built' | 23 classes, four switches, a posting run and a reconciliation |
| `docs/sales-channels/api-reference.md:52` | claim approve/reject is not built | `ChannelReturnDecisions` builds it |
| `docs/sales-channels/account-handoff.md:5` | nothing is merged to main | the channels and Odoo are code on `main` |
| `DynamicFulfillmentRoutingEngine` docblock | managed dispatch 'not available in this version' | `DispatchGate` and `ChannelOrderMaterializer` exist, behind `SALES_CHANNELS_MANAGED_DISPATCH_ENABLED` (off) |

## How to keep it current

This file is a reading of a tree at a SHA, so it goes stale the way every such reading does. Re-read it when an integration is added, when a
connector gains or loses a contract, and before any release that claims an integration works. The cheap checks that produce most of the rows:

```bash
ls app/Services/Payments/Bnpl/Providers                     # rows 5 and 6: which pay-later providers have an adapter
grep -rn 'implements' app/Services/SalesChannels/*/*Connector.php   # which contracts each connector really has
php artisan route:list | grep sales-channels                # which screens exist
```
