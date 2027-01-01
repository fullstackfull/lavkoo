# The engine: accounts, the choice, attempts

What stands in the code of this part, what is next, and where whoever goes on starts. The rules are in [PROGRAM.md](PROGRAM.md).

## What stands

| Ability | Where |
|---|---|
| One account for many markets, companies and currencies, beside the account of one country | `payment_gateway_accounts.governed_by_assignments`, `payment_account_assignments`, `Engine/Accounts/MerchantAccounts` |
| Who sells in a market, and who may collect for another company, each on a paper a second person approves | `Engine/Sellers` |
| The one choice, with the reason of everything that is not offered | `Engine/Routing/PaymentRouter` behind `RoutesPayments` |
| An attempt stored before the provider is called, settled by proof and once | `Engine/Attempts/AttemptRegister` behind `PaymentAttempts` |
| Every call to a provider about an attempt | `Engine/Attempts/AsksTheProvider` |
| What starts a payment | `App\Traits\Payment::generate_link()` asks `Engine/StartsAPayment`; the checkout, the wallet, the due of an order, pay links and paying again all go through it |
| The page that sends the customer on and the one they come back to | `payments.attempt.start`, `payments.attempt.return` |
| Attempts nobody came back from | `Engine/Attempts/FollowsAttempts`, run by `payments:follow-up`, which the clock runs already |
| A stop for a gateway, in one market or all | `Engine/Routing/GatewayStops` |
| Connectors | tag a `PaymentConnector` with `payments.connectors`; tag a list of descriptions (`DescribesGateways`) with `payments.gateways` |

Everything ships empty. Without a row in `payment_gateway_moves` and without a connector nothing is governed the new way, and no row is written.

## Next

1. Versions of the settings: draft, difference, publish, back, refusal of a stale save, refusal of two assignments that come out alike, refusal of a shared account whose payments cannot be told apart.
2. Moving over from the old settings, and back.
3. Giving money back against an attempt.
4. The comparison of the new choice with the old one, and the measurement of the choice.

First step for whoever goes on: `Engine/Settings`, beside `SettingsInForce`.

## For the other parts

- **Tests**: `use Tests\Support\Payments\BuildsPaymentEngineWorld`. `aShopThatCollects()` gives one company, account and assignment that take money; `anAttempt()` begins a payment the way a door does; `$this->fake->provider` is the invented provider, where a test says what became of a payment. `connectors(...)` puts other connectors or descriptions in its place.
- **Gateways**: register the door of notifications under the name `payments.notify` with the parameters `gateway` and `account` (`webhook_path_token`); `Engine/NotificationAddress` uses it as soon as it exists. Find the account with `GatewayAccountRegistry::byWebhookToken()`, ask the connector `vouchesFor()` and `noticeOf()`, and hand the notice to `AsksTheProvider::hearANotice()`. Settle nothing yourself. A gateway on a controller of its own is governed only if its description is `ADDON` and declares `START` and `SEVERAL_ACCOUNTS`, which says that its controller reads the account the payment is stamped with.
- **Connectors**: throw where there was no answer, and the engine writes "unknown". Answer `FAILED` from `find()` only where the provider says for certain that it has no such payment. `fixesTheAmount` and `tellsOurReference` in the description are promises, each with its official source.
- **Doors**: show `RoutingDecision::$offers` in its order. `PaymentWayNotOfferedException` and `PaymentIsStillDecidedException` are `InvalidArgumentException`, so a door that caught a refusal before catches these.
- **Settlements**: bind `SettlementProfiles`; the number it answers is frozen on the attempt.

## Decisions

- **Company 0 is the shop itself**, in a shop that registers no companies. An unknown company is something else, and then nothing is collected the new way.
- **An account is one merchant for good.** New keys count its version up; another merchant is another account. New keys wait for a check before new payments use them.
- **A reference that names no merchant holds its number for all of them**, whichever of the two came first, so a payment settled before the move cannot be settled a second time after it.
- **Same second, same thing**: a second payment for an order counts as a new due only if the first was carried out before it began. In one and the same second a person looks.
- **A second payment for the same basket or order is refused** while the first is sent and unanswered, unknown, authorised or taken. One that only waits for the customer on the provider's page does not hold them back; if both are paid, both are recorded and shown.
- **Money after a cancelled order or an ended hold** is recorded as taken, put on the list of payments to look at, and carries out nothing.
- **A basket whose order could not be written** stays raised and goes on holding back a second payment for it until the order is there.

## Lines the guards kept by hand need

These guards stay red until a person adds the line; none was edited here.

`docs/gcc/table-ownership.json`, under `tables`:

| Table | `scope` | `by` | `why` |
|---|---|---|---|
| `payment_account_assignments` | storefront | `market` | Which account collects in a shop, for which company and currency |
| `payment_seller_appointments` | storefront | `market` | Who was named the seller of a shop |
| `payment_collection_mandates` | storefront | `market` | Who may collect for whom in a shop |
| `payment_gateway_offers` | storefront | `market` | How a gateway is offered in a shop; an empty market is the rule for all of them |
| `payment_gateway_moves` | storefront | `market` | Since when the new way governs a gateway in a shop |
| `payment_gateway_stops` | storefront | `market` | A stop of a gateway in a shop; an empty market stops it in all of them |
| `payment_settings_versions` | shared | | One document for all shops, published as one |
| `payment_attempts` | storefront | `market` | The shop the payment was started in, frozen with its route |
| `payment_attempt_events` | derived | `attempt_id -> payment_attempts.market` | What was heard of one attempt |
| `payment_attempt_refunds` | derived | `attempt_id -> payment_attempts.market` | What was given back of one attempt |

Others:

- `tests/Unit/Architecture/ACompanyIsWrittenFromItsCountryTest.php`, `SOURCES`: `app/Services/Payments/Engine/Accounts/MerchantAccounts.php`, `$companyId ?: null` — the owner of a merchant account is said by a person, and is not the company of a country: one account serves several. `READS_ONLY`: `Engine/Sellers/WhoSells.php`, `Engine/Routing/FitsAnAccount.php`.
- `app/Services/Security/AddressesThatWriteOnAGet`: `pay/attempt/{attempt}` — the customer is sent there by their browser; it marks the attempt as sent once, and a second visit sends nothing.
- `PersonalColumns`, "the number of another row, a flag, a date or a kind": `payment_attempts.credentials_version`, `payment_gateway_accounts.credentials_version` — a count, and no key.
- `tests/Unit/Ci/GccMigrationsContractTest.php`, `NOT_EXPAND_ONLY`: `2027_08_01_100500_hold_a_reference_within_its_merchant.php` — rule 8 of PROGRAM.md; the wide key is laid before the narrow one goes, and code from before writes two empty columns, for which the wide key is exactly as narrow as the old one.
- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest` and `tests/Fixtures/storefront-key-stored-readings.php`: `MerchantAccounts` STORED, `add` 1, taken for the country of the merchant; `OldWay` STOREFRONT; `PaymentRouter` COUNTRY, where nobody knows yet where the parcel goes; `WhoSells` STOREFRONT and STORED, `marketOf` 1, taken for the shop.

`EveryServiceClassIsReachedBySomethingTest` and two lines of `ACompanyIsWrittenFromItsCountryTest` name files of `app/Services/Odoo` and were red before this part.
