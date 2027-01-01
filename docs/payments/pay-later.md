# Paying later: Tabby, Tamara, deema, Madfu and Taly

The part "Paying later" of [PROGRAM.md](PROGRAM.md). Everything ships off in every shop, and nothing was switched on in production. No account of any provider exists here: everything below passed on simulators (`tests/Support/Payments/Simulated*.php`) written from the providers' own pages, and nothing was verified on a provider's test account.

## What stands

| Ability | Where | How far |
|---|---|---|
| Tabby and Tamara governed by the engine, over the adapters that stood before | `app/Services/Payments/Bnpl/Connectors/{Tabby,Tamara}Connector.php` | built, passed on the simulator |
| A promise releases one order; capture, closing and giving back stay at the order | `Connectors/PromisesOfTheEngine.php` and the ledger `bnpl_payment_attempts`, which stood before | built, passed on the simulator |
| deema: start, question, notification, whole and partial refund | `Connectors/DeemaConnector.php` | built, passed on the simulator |
| Taly: start, signed notification, whole and partial refund, on a test account only | `Connectors/TalyConnector.php` | built, passed on the simulator; live stopped because its server is in no document |
| Madfu: start and question | `Connectors/MadfuConnector.php` | built, passed on the simulator; settling stopped because its answer names no amount |
| Where each provider works, with the page and the day | `Connectors/AbilitiesOfPayingLater.php`, tag `payments.abilities` | built |
| What may be shown under a price | `Bnpl/Plans`, tag `payments.plans` | built |
| The companies that lend in Egypt, at Paymob, FawryPay and Kashier | `Bnpl/Plans/ProgrammesOfEgypt.php`, asked through `ProgrammeRegister` | built, asked by no page yet |
| What may be said of one bank or one company under a price | `Bnpl/Plans/PlansOfAWay.php`, tag `payments.way_plans` | built, passed on the simulator, asked by no page yet |
| Cancelling a purchase nobody made, at deema, Madfu and Taly | `InstalmentConnector::end()` | built, passed on the simulator |
| The plan under a basket in the app and the payment of that basket have one account | `ThePriceAndThePaymentAgreeTest` | passed on the simulator for Saudi Arabia, the Emirates and Kuwait |

## How a contract is added

In the panel, without code: an account with its region and the country its merchant works in, an assignment (market, company, currency, channel, amounts), and the switch of the gateway in that market. Two contracts of one provider work side by side, and a company's contract serves another company's shop only with a mandate, a contract that names the shop, the currency and the proof.

A country that is not in the code is added as an ability with its source and its day. Without the day it is announced and opens nothing. With a protocol the connector does not speak it answers `connector_too_old`. A region is the short name of a server the connector knows (`sa`, `ae`): an address is refused.

## Four things that are kept apart

| What happened | Engine | Ledger of promises |
|---|---|---|
| The provider approved the purchase (Tabby, Tamara) | `AUTHORISED`, the order is released | authorised |
| The shop asked for the money, on delivery or shipping as it stood | `AUTHORISED` until all of it was taken | partly captured, captured |
| All of it was taken | `COLLECTED` | captured |
| The provider paid the shop's bank | the part Settlements | nothing |

What the customer still pays the provider is between those two and is written nowhere. deema, Taly and Madfu take the whole amount at once and have no row in the ledger of promises. At deema `authorized` is not money, and only `captured` settles.

Turning the gateway off in a market stops new payments; old ones are still read, taken and given back through the account they began with. `GCC_BNPL_MODE=off` is the older and wider switch for Tabby and Tamara: it also stops following, as it did before.

## What the providers say (read 2027-01-01)

| Provider | Countries proved | Servers | Page |
|---|---|---|---|
| Tabby | SA in SAR, AE in AED | `api.tabby.sa`, `api.tabby.ai`; a key of one is unknown to the other | docs.tabby.ai/api-reference/overview |
| Tamara | SA, AE, BH, KW, OM, each in its own money | one for tests and one for real payments | docs.tamara.co/reference/createcheckoutsession |
| deema | KW in KWD, three decimals | one for tests and one for real payments | docs.deema.me |
| Taly | KW in KWD, three decimals | tests only | docs.taly.io |
| Madfu | SA announced, not proved | tests and real payments, and others for its checkout | madfuapis.readme.io |

## The companies that lend in Egypt

One row for a company at a gateway; the keys are those of [egypt.md](egypt.md). Nothing in it opens anything, and what is true at one gateway is not true at another. "Not said" is the silence of the papers, neither yes nor no. All are in Egyptian pounds. The table is written by the script from the code.

<!-- table: php scripts/payments/programme_table.php -->
| Programme | Gateway | Papers | Plans are seen | In its app package | Limits | Cancel | Whole refund | Part refund | Field of the account | Read |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| valu | paymob_accept | documented | when paying | yes | not said | not said | yes | yes | `integration_id_valu` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| souhoola | paymob_accept | documented | when paying | yes | not said | not said | yes | yes | `integration_id_souhoola` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| forsa | paymob_accept | documented | when paying | yes | not said | not said | yes | yes | `integration_id_forsa` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| aman | paymob_accept | documented | when paying | not said | not said | not said | yes | yes | `integration_id_aman` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| contact | paymob_accept | documented | when paying | not said | not said | not said | yes | yes | `integration_id_contact` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| mogo | paymob_accept | documented | when paying | not said | not said | not said | yes | yes | `integration_id_mogo` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| tru | paymob_accept | documented | when paying | not said | not said | not said | yes | yes | `integration_id_tru` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| sympl | paymob_accept | documented | when paying | not said | not said | not said | yes | yes | `integration_id_sympl` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| seven | paymob_accept | documented | when paying | not said | not said | not said | yes | no | `integration_id_seven` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| klivvr | paymob_accept | documented | when paying | not said | not said | not said | yes | yes | `integration_id_klivvr` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| halan | paymob_accept | documented | when paying | not said | not said | not said | yes | yes | `integration_id_halan` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| premium | paymob_accept | documented | when paying | yes | not said | not said | yes | no | `integration_id_premium` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| mylo | paymob_accept | documented | when paying | not said | not said | not said | yes | yes | `integration_id_mylo` | [2027-01-01](https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae) |
| valu | fawrypay | documented | when paying | not said | not said | not said | not said | not said |  | [2027-01-01](https://developers.fawrystaging.com/fawrypay/serverSideApis/valuHostedPayment) |
| souhoola | fawrypay | documented | when paying | not said | not said | not said | not said | not said |  | [2027-01-01](https://developers.fawrystaging.com/fawrypay/serverSideApis/souhoolaHostedPayment) |
| forsa | fawrypay | documented | when paying | not said | not said | not said | not said | not said |  | [2027-01-01](https://developers.fawrystaging.com/fawrypay/serverSideApis/forsaHostedPayment) |
| myfawry_taqseet | fawrypay | needs the contract | when paying | not said | not said | not said | not said | not said |  | [2027-01-01](https://developers.fawrystaging.com/fawrypay/serverSideApis/myFawryTaqseetPayment) |
| valu | kashier | documented | when paying | not said | not said | not said | not said | not said |  | [2027-01-01](https://developers.kashier.io/docs/direct-api/installment-plans) |
| souhoola | kashier | needs the contract | when paying | not said | not said | not said | not said | not said | `lender_names` | [2027-01-01](https://developers.kashier.io/docs/direct-api/installment-plans) |
| forsa | kashier | needs the contract | when paying | not said | not said | not said | not said | not said | `lender_names` | [2027-01-01](https://developers.kashier.io/docs/direct-api/installment-plans) |
| contact | kashier | needs the contract | when paying | not said | not said | not said | not said | not said | `lender_names` | [2027-01-01](https://developers.kashier.io/docs/direct-api/installment-plans) |
| mogo | kashier | needs the contract | when paying | not said | not said | not said | not said | not said | `lender_names` | [2027-01-01](https://developers.kashier.io/docs/direct-api/installment-plans) |
| tru | kashier | needs the contract | when paying | not said | not said | not said | not said | not said | `lender_names` | [2027-01-01](https://developers.kashier.io/docs/direct-api/installment-plans) |
| octo | kashier | needs the contract | when paying | not said | not said | not said | not said | not said | `lender_names` | [2027-01-01](https://developers.kashier.io/docs/direct-api/installment-plans) |
| aman | kashier | needs the contract | not said | not said | not said | not said | not said | not said | `lender_names` | [2027-01-01](https://developers.kashier.io/docs/direct-api/kiosk-payments) |
| erada | kashier | needs a document | not said | not said | not said | not said | not said | not said |  | [2027-01-01](https://www.kashier.io/ar/installments) |
<!-- end of the table -->

- **Names.** Paymob is told a number and no name. The server call and the page of Kashier use two lists of names, and only valU is written in both; for the others the contract gives the name for the page. A name of one place is never used in another.
- **Erada** is a picture among the partners of Kashier. No paper says how it is paid with.
- **Premium** is "Premium6" in Paymob's app package. No page says they are one.
- **Limits** are in none of the papers read. They come with the contract and are written in the panel.

**Plans.** A plan holds what is paid today, the later payments, how far apart they are, the last one if it differs, fees, total, currency, end, terms, when the lender decides, and the account and version of the rules that gave it out. The fees are in the total, so the difference to the price is counted once. None of the three gateways gives figures of a company that lends before paying, so there is its name and "see the plans when paying". For Aman and Erada at Kashier not even that is said, so nothing is shown.

**Banks are no lenders.** At Paymob the banks are drawn by Paymob's own widget, for reading only. Its figures are not taken out: it gives a monthly payment and two fees, and no page says whether the one holds the other. That widget writes "0% Interest Plans" by itself where it finds such plans; those are Paymob's words. At FawryPay and Kashier nothing is shown for banks: the one does not say how its rate counts, the other publishes no way to ask.

**One logo.** `PlansOfAWay::eachOnce()` puts accounts that carry the same company under one name. Plans that promise the same are shown once, from the account that comes first; plans that differ stay, each with its own account.

## What waits for a document

- **Taly**: the address of its live server, and what it answers to a question about an order. Until then a live account does not pass its check, and a payment is settled by its signed notification alone.
- **Madfu**: the amount, the currency and our reference in its answer about an order, and a signature on its notifications. Until then "Paid" goes to a person, and refunds are made in Madfu's portal. Its calculator is about the fee of a refund, so no plan is drawn from it.
- **deema**: whether `refunded_amount` is of one refund or of all. It is not compared. No page names a request that captures.
- **How an order stands at Taly** is in no document. Where Taly does not confirm that it cancelled a purchase, the payment waits for its signed notification.
- **Tabby's own widget** is shown only in SAR and AED, also where a country was added in the panel: no page says what it shows for another.

- **Egypt**: at Fawry and Kashier, whether a loan can be given back, whole or in part; at Kashier the names for its page; at all three the limits, and written leave to show a company's logo before paying.

## Decisions

- The engine hears a promise as `AUTHORISED` however much was taken, and money of Tabby and Tamara goes back at the order, because a refund written in two ledgers would be counted twice.
- deema's signature comes in a header whose name the merchant chooses in its portal, so that name is a field of the account.
- A notification of Tabby, Tamara and deema is never believed about money: the payment is read again.
- Madfu's requests carry no currency, so its connector takes riyals only, whatever is written in the panel.
- Regions are written in small letters, because the register of abilities takes nothing else.
- Tabby's checklist for going live asks for its line on every product and in the cart, for every amount. So its widget is declared as demanded. Tamara asks for a "clear indication" and recommends its widget; that is not declared as a demand.
- The switch that shows a company under a price is the owner's leave to show it. Papers that say where plans are seen are not a leave to advertise.

## Lines proposed for lists kept by hand

- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest`: `Bnpl/Connectors/PromiseConnector.php` COUNTRY, `Bnpl/Connectors/PromisesOfTheEngine.php` COUNTRY and STORED. They turn the market of a stored attempt into its country.
- `tests/Fixtures/storefront-key-stored-readings.php`: `TabbyProvider.php` `regionOf` 1 in place of `through` 1, and `PromisesOfTheEngine.php` `begin` 1. The reading moved into a method of its own.
- `SaudiLiteralsAllowListTest`: `TabbyRegion.php` SAR and the region, `TamaraCountry.php` SA and SAR, `AbilitiesOfPayingLater.php` SA, `MadfuConnector.php` SAR; `TabbyProvider.php` SA leaves the list. They are facts of a provider with their source, and choose nothing for a shop.

## Next

The documents above, and a test account of each provider. The page under a price ("Plans under the price") has to ask `PlansOfAWay`; the rows of FawryPay and Kashier have to be held against their connectors once those are on the base. **First step for whoever goes on:** `vendor/bin/phpunit tests/Feature/PaymentEngine/PayLater`.
