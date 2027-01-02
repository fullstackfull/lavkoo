# The panel: the pages of the gateways

What stands in the code of this part, what is next, and where whoever goes on starts. The rules are in [PROGRAM.md](PROGRAM.md). The address is `admin/payments/gateways`, under "Settings, Payments".

The pages are behind the switch `payment_gateways_panel`, off in every shop. While it is off the address shows what the pages are for and the switch, to whoever holds "order and switch" where the tables of the engine are there; the older page of the payment methods stays as it was and stays when they are on.

## Where it stands

| Ability | State |
|---|---|
| The list: gateway, accounts, the place in every market, currencies, state, last check, last notification, oldest settlement that does not agree; search and four filters | built, tested on the engine |
| A page per gateway in up to nine sections; the form of an account is built from `GatewayDescription::fields` | built, tested on the engine |
| Draft per employee, difference, publish with the password asked again, versions, back to an older one | built, tested on the engine |
| Somebody else published meanwhile: told on every page, own changes brought over, what both changed is named and theirs stays | built, tested |
| The order of a market, dragged or numbered, for one channel or currency too, with the narrower rule that wins named | built, tested on the engine |
| Preview of paying; it calls no provider and starts nothing | built, tested on the engine |
| The last gateway of a market and channel goes only with a yes of its own | built, tested |
| A stop in one market, a stop of the account in all of them; both at once, with no waiting for a password | built, tested on the engine |
| Order and rules carried to another market after a look, without an account or a key | built, tested |
| Papers by which an account collects for another company: written by one, approved by another person, or by the same one where nobody else may | built, tested on the engine |
| A key only some regions of a provider have is asked for there alone; a market is given only the ways the account can open, and the page says why not | built, tested with an invented connector |
| Moving a gateway of one market to the new settings after the differences are shown, and back | built, tested on the engine |
| Eight permissions, asked again when saving and when publishing | built, tested |
| Payments a gateway gave no clear answer to, in the markets the employee works in; ended by hand with a reason, the password and a permission of its own, after the gateway was asked once more | built, tested on the engine |
| Numbers and requests customers hold and have not paid, on a tab of the same page. One the gateway cannot take back says that the customer may pay twice, and lets them pay another way after a reason, the password and a clear yes | built, tested on the engine |
| Hours the goods are kept for a payment code, on the line of each way that is paid later; kept when another thing of the line is changed. The preview says where a customer has to wait for a number to end | built, tested on the engine |
| Refunds a gateway cannot send, or never answered, in the markets the employee works in; closed by hand with what shows it, the password and the permission to give money back. One without an answer is asked about once more first | built, tested on the engine; no refund of an order calls `GivesMoneyBack::claim()` yet, so nothing reaches the list from there |
| A place in a gateway's page for the plans under the price | place built: `admin-views.payments.gateways.plans._way-to` is included once the part Plans brings it |
| Every change in the audit, with its market and without a key | built, tested |
| A contract in five steps, inside the accounts of a gateway: who and where, number and keys, what it allows, the test, how it stands in each shop | built, tested on the engine |
| The test of a contract with a product or an amount: connection, approval of the merchant and the basket are three answers; no provider is asked and nothing is paid | built, tested on the engine |
| States in plain words for each shop an account serves; one that does not work closes no other | built, tested on the engine |
| A proved country of a provider, with its source and day, written by one person and approved by another; closed at once by one. A region is chosen, a server address is never typed | built, tested on the engine |
| Countries of the order, plans and closed categories of one assignment | built, tested on the engine |
| Preview with a product, its quantity and a coupon, who collects, in which books, and a reason for each way left out | built, tested on the engine |
| Tabs of a gateway by the names of the Egyptian supplement: accounts, ways to pay, banks and instalment companies, order, settlements, test and log; the offers on the product page come with the part Plans | built, tested |
| An account no shop fits says so, and nothing is made | built, tested |
| A short guide in Arabic: [panel-guide-ar.md](panel-guide-ar.md) | written |
| The owner's reports in Arabic: [the whole of payments](report-ar.md), [Egypt](egypt-report-ar.md) | written |
| Banks, lending companies and plans inside a gateway, each with a line of its own: new payments, shown on the product and in the basket, refunds; limits and the number of the way at the provider | built, tested on the engine |
| Two orders in a market: where the customer finds a way, and which account carries it first. One company is there once with its accounts beneath it | built, tested on the engine |
| Ways and companies in the preview, each left out with its reason; in the difference, the versions and the audit | built, tested on the engine |
| Refusing to publish what the page of a provider would break | built by the engine and shown at the account; it holds for a gateway whose description names `pageOpens` |
| Connection check that says whether the provider was asked | passed on the simulator |
| Notification address with a copy button | built, tested; where no address answers, the page says so |
| Last notification, last trial payment, open attempts, oldest settlement | place built; shown as "not known", because no part tags a `TellsAboutAGateway` with `payments.panel.news` yet |
| Settlements of a gateway | each account leads to its page of the part Settlements once that part is switched on; until then the tab says so |
| Cash, bank transfer and wallet in the list and the order | built; the part Gateways describes them, and their own settings decide what a customer sees |
| Switch in a live shop | not switched on in production |

**First step for whoever goes on:** run `tests/Feature/PaymentEngine/Panel`. Still open is a class that answers `TellsAboutAGateway`, tagged `payments.panel.news`. A refund goes through the engine from the refund request and the list of cancelled orders (docs/payments/doors.md), and the switch of refunds holds for what asks the engine.

## How it is put together

- `Panel/Contracts/PaymentSettings` and `MerchantAccounts` are what the pages ask; `Panel/Engine` answers them from the engine. Nothing else of the panel knows a table of the engine.
- `Panel/Data/SettingsContent` is the document of the pages: accounts, assignments, offers, ways and places, each row under a key that says what it is about. `Panel/Engine/DocumentOfTheEngine` translates it.
- `Panel/SettingsDesk` holds the draft, compares, brings over and publishes. `Panel/SettingsGuard` decides what of a difference an employee may publish.

## Decisions

1. What a row says for every market is written out for each market the engine asks, and taken in again when read, so a later change for every market reaches each of them.
2. A version says which accounts it switched on. Of the version in force the accounts themselves are asked, because one may have been stopped since without a new version; so an older draft never switches a stopped account on again.
3. A tie names the company that sells in the market. Where the account belongs to another company, a paper is needed, and the page of the markets asks for it.
4. New keys take no payment until a check passed or a person confirmed them.
5. A stop is not kept back by a row that was wrong before. If the settings in force are refused by the engine for another reason, a stop of an account in every market still goes through; a stop in one market is refused with the row named.
6. Hiding beats every preference; among the others the narrower rule wins: market, then channel, then currency.
7. Names, limits and order of a gateway that still runs on its old settings in a market are kept and do not count yet. The preview, the order and the difference say so and lead to the move.
8. A question what a draft would do is answered by the engine from the document alone; nothing is written for it. Looking at a move makes it, compares and undoes it in one transaction; nothing of it stays.
9. A contract is written by whoever may change keys, with the password asked again. It holds no key; changing one stays in the accounts, with a second person.
10. The test asks as if the account were on, so that it can be tried before it is opened. Nothing is switched on by asking.
11. The preview takes the unit price of a product, not that of a size or a colour, and leaves delivery and tax out; the page says so.
12. Whoever wrote a country may not approve it. One that was written on a version since replaced is not approved and has to be written again.
13. The first line of an account writes one for every way it has open, because from then on the engine opens only what has a line. A new bank, company or plan begins switched off. The page says that taking every line away opens the chosen ways again.
14. A way goes with its assignment: an account that leaves a market takes its lines there with it.
15. Whoever holds "order and switch" may switch a line and change both orders. Adding or taking away a line, its limits and its number at the provider need "approve links".
16. The names offered while typing are those of [egypt.md](egypt.md), in `WordsOfPaying::PROGRAMMES`, until the part Paying later brings its register. Erada is not among them while it has no document. A bank is written by its provider's code and shown by it.
17. The owner, 1 January 2027: a stop asks for no password, and in a shop with one administrator that one approves their own papers. They still type their password, and the audit says `approved_alone`. As soon as anybody else who can sign in may approve in those markets, the second person is needed again.
18. A country of a provider still needs a second person in every shop; the owner was asked about papers only.
19. Iraq needs no page of its own. A gateway that is only its provider's page (Wayl) says that the provider chooses the ways inside it.
20. A payment the gateway itself did not end stays open at the first try; the page then says so beside the same button, and the second try ends it here. Changing the hours the goods are kept needs "approve links", as the limits of a line do.
21. Money put aside is decided by whoever may end payments in that market (`payments_end_attempts`): one writes, another approves with the password. Whoever is the only one approves their own word, and the audit says `approved_alone`.

## Lines for lists that are kept by hand

Not made here; each guard is red until its line is added.

- `docs/gcc/table-ownership.json`, section `tables`:

| Table | Scope | By | Why |
|---|---|---|---|
| `payment_settings_drafts` | shared | | What one employee is writing; the document is about all shops, and what of it may be published is asked of the employee |
| `payment_attempt_decisions` | through its attempt | | What was written about money put aside, and who agreed |
| `payment_country_proposals` | shared | | A country of a provider that waits for a second person; a provider belongs to no shop |
| `payment_account_checks` | derived | `account_id -> payment_gateway_accounts.storefront_country` | When an account was looked at and what came of it |

- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest`: `app/Services/Payments/Panel/MarketsOfTheShop.php` reads the STOREFRONT, the shops this installation offers and the currency of each; `app/Services/Payments/Panel/Engine/AccountsOfTheEngine.php` reads the STORED; `app/Http/Controllers/Admin/Payments/ContractController.php` reads the COUNTRY, the one suggested for a contract. `tests/Fixtures/storefront-key-stored-readings.php`: `AccountsOfTheEngine.php`, `card`: 1, the shop an account of one country belongs to.
- `ACompanyIsWrittenFromItsCountryTest`, `READS_ONLY`: `app/Services/Payments/Panel/Engine/AccountsOfTheEngine.php`.
- `EveryCredentialWriteOfThePanelAsksAgainTest`, `OF_THE_PLATFORM`: `POST admin/payments/gateways/accounts` and `POST admin/payments/gateways/accounts/{account}`; both ask for the password and a second person.
- `AdminRouteTableTest`, `permissionsTheRoleFormDoesNotOffer()`: it knows two of the lists the form of a role offers. `EmployeeRoleModules::all()` is the whole form, and the eight permissions of paying are on it.
- `SaudiRouteSurfaceTest`, `DECLARED_ADDITIONS`: the 39 addresses below, all of the panel and behind its sign-in.
- `AddressesThatWriteOnAGet::REFUSED_FROM_ANOTHER_SITE`: `admin/payments/gateways/{gateway}/move`; see decision 8.
- `EveryUnboundedWordIsAccountedForTest`, `ACCOUNTED_FOR`: `market` of `MoveRequest`, `PlacesRequest` and `PreviewRequest`, where the handler takes only a market the employee holds and answers 404 otherwise; `merchant` of `MoveRequest`, the number a provider gives a merchant.
- `NoWordIsAskedForInASpellingNoTranslatorWroteTest`, `CALLS_WHOSE_KEY_IS_BUILT_AT_RUNTIME`: 7 more for the panel. Measured on 1 January 2027: a base without the seven stood at 1404 against 1387 and at 1411 with them; each round that is joined adds its own. They are the word a gateway's own description brings, so that no list of gateways stands in the panel, and the words of a state and of a refusal.
- `scripts/localization/words-without-a-text.json`, `in English`, `es`, `shared`: 92 to 111. Names of companies and ways of paying (Fawry, valU, Apple Pay) are written the same in Spanish as in English.
- `tests/Support/StaffOrderInventory.php` and the two tables of `docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md`: `Admin\Payments\RefundForAPersonController`, scoped, by `RefundsForAPerson`: it lists the refunds of the payments of the employee's markets and closes one only there; it shows the number of an order and reads no order.

The lines for `DECLARED_ADDITIONS`:

```php
'GET admin/payments/gateways | admin.payments.gateways.index',
'GET admin/payments/gateways/accounts/{account}/contract | admin.payments.gateways.accounts.contract',
'GET admin/payments/gateways/accounts/{account}/stop | admin.payments.gateways.accounts.stopping',
'GET admin/payments/gateways/copy | admin.payments.gateways.copying',
'GET admin/payments/gateways/draft | admin.payments.gateways.draft',
'GET admin/payments/gateways/history/{version?} | admin.payments.gateways.history',
'GET admin/payments/gateways/places | admin.payments.gateways.places',
'GET admin/payments/gateways/preview | admin.payments.gateways.preview',
'GET admin/payments/gateways/refunds | admin.payments.gateways.refunds',
'GET admin/payments/gateways/put-aside | admin.payments.gateways.put-aside',
'GET admin/payments/gateways/unanswered | admin.payments.gateways.unanswered',
'GET admin/payments/gateways/{gateway} | admin.payments.gateways.show',
'GET admin/payments/gateways/{gateway}/contract | admin.payments.gateways.contract.new',
'GET admin/payments/gateways/{gateway}/countries | admin.payments.gateways.countries',
'GET admin/payments/gateways/{gateway}/move | admin.payments.gateways.move',
'POST admin/payments/gateways/accounts | admin.payments.gateways.accounts.store',
'POST admin/payments/gateways/accounts/{account} | admin.payments.gateways.accounts.update',
'POST admin/payments/gateways/accounts/{account}/check | admin.payments.gateways.accounts.check',
'POST admin/payments/gateways/accounts/{account}/confirm | admin.payments.gateways.accounts.confirm',
'POST admin/payments/gateways/accounts/{account}/contract | admin.payments.gateways.accounts.contract.write',
'POST admin/payments/gateways/accounts/{account}/paper | admin.payments.gateways.accounts.paper',
'POST admin/payments/gateways/accounts/{account}/stop | admin.payments.gateways.accounts.stop',
'POST admin/payments/gateways/copy | admin.payments.gateways.copy',
'POST admin/payments/gateways/countries/{proposal}/approve | admin.payments.gateways.countries.approve',
'POST admin/payments/gateways/countries/{proposal}/drop | admin.payments.gateways.countries.drop',
'POST admin/payments/gateways/draft/bring-over | admin.payments.gateways.draft.bring-over',
'POST admin/payments/gateways/draft/discard | admin.payments.gateways.draft.discard',
'POST admin/payments/gateways/draft/publish | admin.payments.gateways.draft.publish',
'POST admin/payments/gateways/history/{version}/back | admin.payments.gateways.history.back',
'POST admin/payments/gateways/papers/{paper}/approve | admin.payments.gateways.papers.approve',
'POST admin/payments/gateways/papers/{paper}/revoke | admin.payments.gateways.papers.revoke',
'POST admin/payments/gateways/places | admin.payments.gateways.places.save',
'POST admin/payments/gateways/refunds/{refund}/close | admin.payments.gateways.refunds.close',
'POST admin/payments/gateways/switch | admin.payments.gateways.switch',
'POST admin/payments/gateways/put-aside/decisions/{decision}/agree | admin.payments.gateways.put-aside.agree',
'POST admin/payments/gateways/put-aside/decisions/{decision}/drop | admin.payments.gateways.put-aside.drop',
'POST admin/payments/gateways/put-aside/{attempt} | admin.payments.gateways.put-aside.write',
'POST admin/payments/gateways/unanswered/{attempt}/end | admin.payments.gateways.unanswered.end',
'POST admin/payments/gateways/{gateway}/countries | admin.payments.gateways.countries.propose',
'POST admin/payments/gateways/{gateway}/countries/close | admin.payments.gateways.countries.close',
'POST admin/payments/gateways/{gateway}/move | admin.payments.gateways.move.do',
'POST admin/payments/gateways/{gateway}/move/back | admin.payments.gateways.move.back',
'POST admin/payments/gateways/{gateway}/{section} | admin.payments.gateways.save',
```
