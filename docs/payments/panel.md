# The panel: the pages of the gateways

What stands in the code of this part, what is next, and where whoever goes on starts. The rules are in [PROGRAM.md](PROGRAM.md). The address is `admin/payments/gateways`, under "Settings, Payments".

The pages are behind the switch `payment_gateways_panel`, off in every shop. While it is off the address shows what the pages are for and the switch, to whoever holds "order and switch" where the tables of the engine are there; the older page of the payment methods stays as it was and stays when they are on.

## Where it stands

| Ability | State |
|---|---|
| The list: gateway, accounts, the place in every market, currencies, state, last check, last notification, oldest settlement that does not agree; search and four filters | built, tested on the engine |
| A page per gateway in eight sections; the form of an account is built from `GatewayDescription::fields` | built, tested on the engine |
| Draft per employee, difference, publish with the password asked again, versions, back to an older one | built, tested on the engine |
| Somebody else published meanwhile: told on every page, own changes brought over, what both changed is named and theirs stays | built, tested |
| The order of a market, dragged or numbered, for one channel or currency too, with the narrower rule that wins named | built, tested on the engine |
| Preview of paying; it calls no provider and starts nothing | built, tested on the engine |
| The last gateway of a market and channel goes only with a yes of its own | built, tested |
| A stop in one market, a stop of the account in all of them; both at once, with no waiting for a password | built, tested on the engine |
| Order and rules carried to another market after a look, without an account or a key | built, tested |
| Papers by which an account collects for another company: written by one, approved by another person | built, tested on the engine |
| Moving a gateway of one market to the new settings after the differences are shown, and back | built, tested on the engine |
| Seven permissions, asked again when saving and when publishing | built, tested |
| Every change in the audit, with its market and without a key | built, tested |
| Connection check that says whether the provider was asked | passed on the simulator |
| Notification address with a copy button | built, tested; the address appears once the part Gateways registers the route `payments.notify`, and until then the page says there is none |
| Last notification, last trial payment, open attempts, oldest settlement | place built; shown as "not known" until a part tags a `TellsAboutAGateway` with `payments.panel.news` |
| Fields of accounting | place built: `admin-views.payments.settlements._gateway-accounting` is included once it exists, with `gateway`, `accounts`, `content`, `markets` |
| Cash, bank transfer and wallet in the list and the order | built; they appear once the part Gateways describes them |
| Switch in a live shop | not switched on in production |

**First step for whoever goes on:** run `tests/Feature/PaymentEngine/Panel`, then join `claude/pay-gateways` (its description of the older gateways and the route `payments.notify`) and look at the order page and the accounts page again.

## How it is put together

- `Panel/Contracts/PaymentSettings` and `MerchantAccounts` are what the pages ask; `Panel/Engine` answers them from the engine. Nothing else of the panel knows a table of the engine.
- `Panel/Data/SettingsContent` is the document of the pages: accounts, assignments, offers, each row under a key that says what it is about. `Panel/Engine/DocumentOfTheEngine` translates it.
- `Panel/SettingsDesk` holds the draft, compares, brings over and publishes. `Panel/SettingsGuard` decides what of a difference an employee may publish.

## Decisions

1. What a row says for every market is written out for each market the engine asks, and taken in again when read, so a later change for every market reaches each of them.
2. Whether an account is on is kept per version in `payment_account_switches`, so an older draft never switches a stopped account on again.
3. A tie names the company that sells in the market. Where the account belongs to another company, a paper is needed, and the page of the markets asks for it.
4. New keys take no payment until a check passed or a person confirmed them.
5. A stop is not kept back by a row that was wrong before. If the settings in force are refused by the engine for another reason, a stop of an account in every market still goes through; a stop in one market is refused with the row named.
6. Hiding beats every preference; among the others the narrower rule wins: market, then channel, then currency.
7. Names, limits and order of a gateway that still runs on its old settings in a market are kept and do not count yet. The preview, the order and the difference say so and lead to the move.
8. Looking at a move makes it, compares and undoes it in one transaction; nothing of it stays.

## Lines for lists that are kept by hand

Not made here; each guard is red until its line is added.

- `docs/gcc/table-ownership.json`, section `tables`:

| Table | Scope | By | Why |
|---|---|---|---|
| `payment_settings_drafts` | shared | | What one employee is writing; the document is about all shops, and what of it may be published is asked of the employee |
| `payment_account_checks` | derived | `account_id -> payment_gateway_accounts.storefront_country` | When an account was looked at and what came of it |
| `payment_account_switches` | shared | | Which accounts one version of the settings has switched on |

- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest`: `app/Services/Payments/Panel/MarketsOfTheShop.php` reads the STOREFRONT, the shops this installation offers and the currency of each; `app/Services/Payments/Panel/Engine/AccountsOfTheEngine.php` reads the STORED. `tests/Fixtures/storefront-key-stored-readings.php`: `AccountsOfTheEngine.php`, `card`: 1, the shop an account of one country belongs to.
- `ACompanyIsWrittenFromItsCountryTest`, `READS_ONLY`: `app/Services/Payments/Panel/Engine/AccountsOfTheEngine.php`.
- `EveryCredentialWriteOfThePanelAsksAgainTest`, `OF_THE_PLATFORM`: `POST admin/payments/gateways/accounts` and `POST admin/payments/gateways/accounts/{account}`; both ask for the password and a second person.
- `SaudiRouteSurfaceTest`, `DECLARED_ADDITIONS`: every address of `routes/admin/payments/panel.php`, none of which the shop of a customer serves.
- `AddressesThatWriteOnAGet::REFUSED_FROM_ANOTHER_SITE`: `admin/payments/gateways/{gateway}/move`; see decision 8.
- `EveryUnboundedWordIsAccountedForTest`, `ACCOUNTED_FOR`: `market` of `MoveRequest`, `PlacesRequest` and `PreviewRequest`, where the handler takes only a market the employee holds and answers 404 otherwise; `merchant` of `MoveRequest`, the number a provider gives a merchant.
- `NoWordIsAskedForInASpellingNoTranslatorWroteTest`, `CALLS_WHOSE_KEY_IS_BUILT_AT_RUNTIME`: 1387 to 1388. `WordsOfPaying::named()` asks for the word a gateway's own description brings, so that no list of gateways stands in the panel.
