# Paying in the seven shops: how the work is divided and what all of it rests on

One engine for the seven shops, built here and carried to the other six by script. What differs from shop to shop is a setting in its panel and never code. Every new gateway, account, assignment and market is off until the owner opens it; what is on today stays on and works as it does today.

The agreement between the parts is `app/Services/Payments/Engine/Contracts`, `Engine/Data` and `app/Enums/Payments`. Only the part "Engine" changes them; the others ask, and go on with what does not wait.

## What stands already

`app/Services/Payments` holds one account for a country, gateway and environment (`GatewayAccountRegistry`, `GatewayAccountWriter`), its secrets, what its provider agreed to, the stamp of an account on a payment (`PaymentAccountBinding`), the register that settles a reference once (`GatewayConfirmations`), paying later (`Bnpl`), returns, follow-ups and checks of a statement. `Marketplace/PaymentRoutingService` hides and orders gateways. `Storefront/GatewayCurrencyPolicy`, `MethodsThisMarketCanCollectWith` and `EnsureGatewayTakesThisPayment` refuse what cannot be collected. All of it is extended and none is written a second time. Its tests keep passing unchanged.

## The rules every part keeps

1. **One choice.** `RoutesPayments::decide()` answers the preview, the website, the app, a pay link, paying again and the start of a payment. No screen makes a list of its own. An empty list means there is no way to pay; nothing replaces it with another list.
2. **The merchant's country is not the customer's market.** An account has an owner, a country, a region of the API and an environment. An *assignment* says which market, company, currency, channels, ways and amounts it serves, from when, with which priority. One account has many assignments; a market may have several accounts of one gateway. Nothing assigned means not offered: an empty list never means "everywhere".
3. **The seller is settled first.** Who sells and invoices comes from the order. A company may be named seller in more than one market by an approved, dated appointment. An account of another company collects only under a recorded mandate that the provider supports. Neither the invoice nor the tax country is changed to let a gateway through.
4. **Order of the choice**: what hides beats what prefers; then the most specific assignment (channel, then way, then a narrower amount), then the priority of the account, the smaller first. Two that come out alike are refused when they are saved, and an old pair of that kind is set aside, not settled by the first row of the table. One account is chosen before the list is cut down to gateways: a `keyBy` on the gateway comes after the choice.
5. **The client names a gateway and nothing more.** Amount, currency, market, company and account come from the server and are worked out again when the payment starts.
6. **An attempt is stored before the provider is called**, with its route frozen. It is read, settled, given back and matched through that route for good, after an account was changed, stopped or replaced. A cut answer is "unknown": it is looked for, never sent again, and never moved to another gateway.
7. **Only proof settles**: an authentic answer of the provider that agrees in account, reference, amount, currency and environment. A browser that came back proves nothing, and an authorisation is not a collection. Settled once, whatever arrives, how often and in what order. Two attempts that both took money are both recorded and shown as collected twice.
8. **A reference is unique where its provider says so.** Unique only inside a merchant: it is held under gateway, environment, the provider's own name of the merchant, and reference; never under a market or a row number here. Rows already held stay.
9. **Amounts** are decimal text and pass to a provider through `ExactAmount`, which refuses what the provider has no unit for. No float, no rounding, no conversion of a currency behind the customer.
10. **Settings are published in versions**: draft, difference, publish, history, back. A save on an older version is refused with what changed meanwhile. A change is in force at once in the web, the workers and the apps' answers, with no restart.
11. **No quiet way back.** Once a gateway of a market is governed by the new way, a missing assignment means it is not offered; the platform-wide keys never step in. Before that it runs as it always did. Each shop and gateway has a stop that ends new attempts and leaves the old ones being followed.
12. **Secrets**: encrypted, test apart from live, shown to nobody after they are stored, never in a log, a list, a version, an answer or an exception. No card data and no SMS code is received, stored or logged.
13. **Nothing is done at a provider by saving or testing**: no address registered, no payment, no change of an account. Ziina keeps one notification address for an account and a new one replaces it, so the panel shows the address to copy and never registers it by itself.
14. **Off means as today**, and a test holds it: no call, no row, no changed page or answer.
15. **Unknown is said**: a rate, a fee or a unit that is not known is shown as not known. A simulator is not the provider.

## Tables, and how a second account fits beside the old key

`payment_gateway_accounts` stays the one table of accounts. Its key allows one account *in use* for a country, gateway and environment, and stays. An account of the new way is stored with `in_use` null and a column of its own that says it is governed by assignments; `isReplaced()` and every reader of the old way tell the two apart. Payments already stamped keep their account number.

New, all of the part "Engine" and dated 2027_08_01: `payment_account_assignments` (one row for one account, market, company and currency), `payment_seller_appointments`, `payment_collection_mandates`, `payment_gateway_offers` (on or off, names, order and default by market, currency and channel), `payment_settings_versions`, `payment_attempts`. `payment_routing_rules` is widened by currency and channel. Names may be corrected by the engine's owner in its first push and stay after it.

## The parts

| Part | Branch | Owns | Migrations dated |
|---|---|---|---|
| Engine | `claude/pay-engine` | the contracts; accounts, assignments, sellers, the choice, attempts, versions, the stop, moving over from the old settings with preview, twice and back; comparing the new choice with the old one | 2027_08_01 |
| Panel | `claude/pay-panel` | "Settings, Payments, Gateways": list, one page for a gateway, draft and difference, "preview of paying", history, copying between markets, permissions | 2027_08_02 |
| Gateways | `claude/pay-gateways` | every gateway that stood before: its account from the first call to the last, its description, the table shop × gateway × ability, the guard that fails when one can start outside the rules; instalments; notifications door for all connectors | 2027_08_03 |
| Ziina | `claude/pay-ziina` | the connector `ziina` and its simulator | 2027_08_04 |
| Markets | `claude/pay-markets` | drafts of Egypt and Syria in Lavkoo alone, what makes them ready, phones, addresses, opening and stopping | 2027_08_05 |
| Local gateways | `claude/pay-local-gateways` | Paymob in Egypt with one region for an attempt, Paymera and MTN Cash in Syria | 2027_08_06 |
| Settlements | `claude/pay-settlements` | tariffs, statements, transfers, held money, wallet, bank, the books and Odoo | 2027_08_07 |
| Doors | `claude/pay-doors` | the checkout of the website and all themes, the API, the customer's and the seller's app, changing market with a basket | 2027_08_08 |

Each part branches from `claude/payments-base`, has a provider in `app/Providers/Payments`, a route file in `routes/admin/payments`, tests in `tests/Feature/PaymentEngine/<Part>` and a page `docs/payments/<part>.md`. Connectors are tagged `payments.connectors`, descriptions `payments.gateways`. A change to a file of another part is asked for, not made. Until the engine is on `claude/payments-base` a part writes against the contracts with small fakes of its own.

Egypt, Syria, their companies, warehouses, prices and accounts never reach the other six shops: what belongs to them alone sits in files the carrying script leaves out, listed in `docs/payments/markets.md` and `docs/payments/local-gateways.md`.

## Where this meets the work with Odoo

`docs/odoo/PROGRAM.md` divides that work. The part "Channels" there owns statement files, settlements of marketplaces and carriers and the lines of the bank; "Documents" owns the entry of a customer's payment and refund in Odoo. The part "Settlements" here owns what is particular to a payment gateway: tariff, expected net, held money, a transfer that covers many payments. It gives its facts through `DeclaresFinancialEvents` and `GivesRowsToMatch` and writes to Odoo through nothing else. There is one import of statement files and one screen of the bank, not two.

## Words used for how far something is

`stood before` · `built` · `passed on the simulator` · `verified on the provider's test account` · `stopped because …` · `not switched on in production`.
