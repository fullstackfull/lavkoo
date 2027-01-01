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

## What waits for a document

- **Taly**: the address of its live server, and what it answers to a question about an order. Until then a live account does not pass its check, and a payment is settled by its signed notification alone.
- **Madfu**: the amount, the currency and our reference in its answer about an order, and a signature on its notifications. Until then "Paid" goes to a person, and refunds are made in Madfu's portal. Its calculator is about the fee of a refund, so no plan is drawn from it.
- **deema**: whether `refunded_amount` is of one refund or of all. It is not compared. No page names a request that captures.
- **Cancelling before payment** is documented by deema, Taly and Madfu. The engine has no door that asks for it, so it is not built.
- **Tabby's own widget** is shown only in SAR and AED, also where a country was added in the panel: no page says what it shows for another.

## Decisions

- The engine hears a promise as `AUTHORISED` however much was taken, and money of Tabby and Tamara goes back at the order, because a refund written in two ledgers would be counted twice.
- deema's signature comes in a header whose name the merchant chooses in its portal, so that name is a field of the account.
- A notification of Tabby, Tamara and deema is never believed about money: the payment is read again.
- Madfu's requests carry no currency, so its connector takes riyals only, whatever is written in the panel.
- Regions are written in small letters, because the register of abilities takes nothing else.

## Lines proposed for lists kept by hand

- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest`: `Bnpl/Connectors/PromiseConnector.php` COUNTRY, `Bnpl/Connectors/PromisesOfTheEngine.php` COUNTRY and STORED. They turn the market of a stored attempt into its country.
- `tests/Fixtures/storefront-key-stored-readings.php`: `TabbyProvider.php` `regionOf` 1 in place of `through` 1, and `PromisesOfTheEngine.php` `begin` 1. The reading moved into a method of its own.
- `SaudiLiteralsAllowListTest`: `TabbyRegion.php` SAR and the region, `TamaraCountry.php` SA and SAR, `AbilitiesOfPayingLater.php` SA, `MadfuConnector.php` SAR; `TabbyProvider.php` SA leaves the list. They are facts of a provider with their source, and choose nothing for a shop.
- `EveryGatewayIsDescribedByWhatItsCodeDoesTest::ISOLATED_BY_TESTS_OF_THEIR_OWN`: `['fatoorah']`. Tabby and Tamara are described by their connectors now, which the same test asks for, and their isolation is tested in `tests/Feature/Payments/Bnpl` and `tests/Feature/PaymentEngine/PayLater`.

## Next

The documents above, and a test account of each provider. **First step for whoever goes on:** `vendor/bin/phpunit tests/Feature/PaymentEngine/PayLater`.
