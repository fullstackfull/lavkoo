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
| An answer a connector could not compare is on the list of payments to look at, with the connector's reason, and is asked about again until it is clear | `AttemptRegister`, `FollowsAttempts` |
| A person ends an attempt the gateway gave no clear answer to, so that the basket can be paid again | `Engine/Attempts/EndsAnAttempt` |
| What a cancelled order left open is ended at the provider, or said to be still open | `Engine/Attempts/EndsWhatACancelledOrderLeft`, `HearsThatAnOrderWasCancelled` |
| Goods kept for hours for a code that is paid later | `payment_account_ways.hold_hours`, `Engine/Attempts/KeepsTheGoodsForACode`, `UnitsHeldWhilePaying` |
| A stop for a gateway, in one market or all | `Engine/Routing/GatewayStops` |
| The settings in versions: draft, difference, publish, back, refusal of a stale save and of everything that would come out alike | `Engine/Settings/SettingsVersions`, `ChecksSettings` |
| Moving a gateway over in one shop and taking it back | `Engine/Move/MovesAGateway` |
| The same made-up orders asked of the old choice and of the new one | `Engine/Compare/ComparesTheChoices` |
| Giving money back out of what is left, waiting refunds counted | `Engine/Attempts/GivesMoneyBack` |
| The choice by settings that are not in force | `decideWith()` behind `TriesSettings` |
| Cash, the wallet, a transfer by hand and gateways on their old settings ordered, named and hidden by the same rows; without a row they stand as they did | `Engine/Routing/TheShopsOwnWays`, `OldWay::ways()` |
| A merchant account opened for one call, or not at all | `Engine/Accounts/AccountsOnRecord` behind `OpensAccounts` |
| An attempt found by its number or by the provider's | `FindsAttempts` |
| Refunds for the other parts | `GivesBack` |
| News of money that came or went back | tag a `HearsOfMoney` with `payments.hears_money` |
| Connectors | tag a `PaymentConnector` with `payments.connectors`; tag a list of descriptions (`DescribesGateways`) with `payments.gateways` |

Everything ships empty. Without a row in `payment_gateway_moves` and without a connector nothing is governed the new way, and no row is written.

## Contracts beside accounts

An account is one contract: who signed it, for which country, and what it allows. All of it stands in `payment_gateway_accounts`, and there is no second table of it.

| What | Where |
|---|---|
| Country of the contract, country of the merchant, reference, branch, from and until | `contract_country`, `merchant_country`, `contract_reference`, `branch_code`, `contract_starts_at`, `contract_ends_at` |
| Region at the provider, environment, company | `region`, `environment`, `legal_entity_id` |
| Currencies of payment with their limits and who confirmed them | `agreed_currencies`, as before |
| Shops, countries of the order, currencies shown, channels, domains, app ids, products, languages | `contract_terms`, read by `Data/ContractTerms` |
| Fees and the currency of settlement | the profile of the part Settlements |

An empty list says that the contract does not speak of it, and narrows nothing. An account without any of these is chosen exactly as before.

**Two contracts of one gateway in one shop** stand side by side when channel, currency, company, country of the order, dates, goods or amounts tell them apart. An assignment may narrow `order_countries`, `products`, `closed_categories` and `branch_code` further. Two that would take the same payment are refused when a version is published, and both set aside if it happens later because a date or a contract moved.

**What a provider can do in a country** is a `GatewayAbility` for each gateway, country and region: countries of the order, currencies with their limits, channels, products, protocol, source, day of proof. A connector ships its own (tag `payments.abilities`); a person writes the next version with `GatewayAbilities::write()`. A proof is written only with two people, `by` and `approvedBy`; taking back and announcing need one. `checked()` says what would be written and writes nothing, for a page that asks the second person later. No version is changed or deleted. Three things are kept apart: announced (no day of proof), proved, withdrawn. A region is a name the connector knows, never an address. A protocol the connector does not speak answers `connector_too_old`.

It is asked of a gateway that declares `provesItsCountries`, and of any contract that serves a shop outside its country. Such a contract needs all of it: the shop named in the contract, the company or an approved mandate, the currency, and the proved ability for that country.

**How every account stands**: `StandingOfAccounts::of($account)` answers one `AccountStanding` for each shop it is assigned to.

**Old accounts**: `CarriesOldAccountsOver::look()` says what would become of each and writes nothing. `carryOver($by)` gives an equal assignment to those that are plain, after the choice before and after was compared; the others keep the old way and say why. Nobody guesses the country of their contract.

Frozen on the attempt: contract and merchant country, reference, branch, region, environment, country of the order, products, and the version of the ability.

## Ways, programmes and plans

Everything here ships empty. An account without a row in `payment_account_ways` opens its ways as its assignment says, as before, and carries no programme.

| What | Where |
|---|---|
| Which ways, programmes and plans an account carries in a shop: `pays`, `shows`, `refunds`, limits, `priority` (who carries it first), `integration` | `payment_account_ways`, named by its assignment, `kind`, `programme`, `plan` |
| Where the customer finds a way, whoever carries it | `payment_way_places`; an empty market is the rule for all |
| The list a checkout shows | `ListsWaysToPay::list($context)`; `listWith()` for a draft; `find($context, $name)` for what was chosen |
| The choice of one way | `RoutesPayments::decide($context->by(way: ...))`; it answers every account that carries it, for plans that differ |
| What was chosen | `FrozenRoute::$way`: `kind`, `programme`, `plan`, `integration`, written once |
| What the customer was shown | `Attempt::$shown`, the first one kept |
| Where a request to pay is sent | `Attempt::$paysFrom`, encrypted until the start and then forgotten |

**What a row does.** From the first row on, only what a row opens is open. An off of a way closes all its programmes, an off of a programme its plans. `pay_later` is opened by programme alone; `bank_instalments` may be opened as a whole, and one bank closed. A plan is open with its programme until a row closes it. Limits of the way, the programme and the plan all count.

**In the document.** `ways` and `places` stand beside `assignments` and `offers`, and go through draft, difference, publish and back with them. A document that lacks the two keys leaves them as they stand; an empty list takes them away. Going back to a version from before there were ways takes them away.

**One entry for one programme.** Gateways whose accounts are divided stand in the list as their ways. What several gateways carry stands once, with the account of the smallest `priority`; the others are `outranked`, with `way` on the exclusion. `hosted_page` stays one entry for each gateway. Show `RoutingOffer::name()` and send it back; the server finds the account again.

**What a client may name.** `additional_data['way']` with `kind`, `programme`, `plan`, and `additional_data['pays_from']` with `address`, `agreed`. Nothing else is read of them. A plan is handed out with `PlanMark::onto()` and comes back only for the same account, shop, way, amount and currency; the connector is given the provider's own number.

**Before a start.** A connector that implements `AsksAboutPlans` is asked whether the plan still stands. No ends the attempt; no answer sends nothing, and it may be tried again. Without the interface no plan is taken.

**From one way to another.** `StartsAPayment::begin()` reads what is open for the same thing at the provider. The same way asked again is answered with the address of the first, and nothing is saved. Another way, or a request on the phone instead of a picture, first ends what waits through `EndsWhatWaits::end()`. Where it was paid, `payment_is_still_decided` says so. Where something the customer can pay without coming back is not known to have ended, no second one is opened until its own end passes or a person ends it.

**The page.** A connector says with `pageOpens` which ways its page opens whatever it is asked. A version that uses the page and closes one of them is refused, unless the way has an `integration` of its own.

**The number of a way.** A connector whose accounts hold a number for each way implements `KnowsItsNumbers::ways()`. The engine fills the number in when the attempt is stored; the shop has to write none. Banks may stand behind one number, and the plan says which. Where the account has no number for the way any more, nothing starts.

**What an account cannot open.** `SaysWhatItCanOpen::whyNotOpen()` is asked before settings are published, with what the shop opens and what it closes by name. Each reason stands at the row of the way, or at the assignment where the account is not divided. So an assignment ticks only ways its account has; moving a gateway leaves the others out by itself.

**Links of a provider.** `MakesPaymentLinks::link()`, called with `AsksTheProvider::startAsALink($attemptId, $endsAt, $notifyAt)` in place of `start()`; `makesLinks($gateway)` says whether it can. It is sent once, lives no longer than what is paid for is held, and is in `Attempt::$shown`. `EndsWhatWaits` ends it like the rest. No door calls it yet.

**When the order is cancelled.** Its open payment is ended through `EndsWhatWaits::end()` after the answer to whoever cancelled has gone out, and nothing can stop the cancelling. Both the saved model and `OrderChangedStatus` are listened to; a writer that tells nobody is found by `payments:follow-up`. An end that failed or is not known leaves the attempt open with `raised` = `open_after_the_order_was_cancelled`, on the list of payments to look at, and it is tried again at every follow-up. Money only held that cannot be let go of is listed the same way. Nothing is given back by itself. A group of orders is let go of only when all its orders were cancelled. A payment of a cancelled order is not sent any more. What a lender promised and the order was sent on (`carried_out_at`) is left to the ledger that keeps the promise.

**When a person ends it.** `EndsAnAttempt` also takes a code the customer still holds. The provider is asked to end it first. Where it did not, `the_gateway_did_not_end_this_payment_so_it_can_still_be_paid_there` is answered and the attempt stays open, until the person says so again with `knowingItIsOpen: true`.

**A number nobody can end.** A connector names such ways in `nobodyEnds` of its description; a `pay_code` of a connector without `EndsWhatWaits` counts as one by itself. `RoutingOffer::$staysOpen` then says so before the customer chooses: show `this_number_cannot_be_cancelled_so_you_cannot_pay_another_way_until_it_ends` beside the way. `WhatNobodyCanEnd::isHeld($attempt)` says it of an attempt, and the button of a person is `EndsAnAttempt::end()` with a reason and `knowingItIsOpen: true`. Both payments may then be paid: the later money is recorded and listed and writes no order.

**Goods kept for a code.** `hold_hours` on a row of `ways`, from 1 to 720, only for a way that may be paid later (`PaymentMethodKind::mayBePaidLater()`). Empty is as before: the minutes of the whole shop. The goods are kept longer in the moment the attempt is sent, so a connector that ends its code with `held_until` asks for the longer one by itself; a code that ends sooner shortens the hold to its own end. The units then belong to the attempt (`checkout_holds.attempt_id`), stay whatever else the shopper begins, and are let go of as soon as the payment ends or its order is written. A shop that holds nothing (0 minutes) holds nothing here either. Only the units of a basket are held this way: an order that stands has its units already.

**Giving back.** `givesBackWhole` and `givesNothingBack` in the description name ways or programmes. What cannot go back is written down with `GivesMoneyBack::claim()`: nothing is sent and nothing counts as given back. A person closes it with `settleClaim()` and a paper.

## Money put aside

Money that did not fit its payment (no currency or amount told, another amount, another number) waits in review. `DecidesMoneyPutAside` lets people end that:

- **It is the money of this payment**: one person writes the number, the amount, the currency and what shows it. Amount and currency must be those of the payment, the number one the provider named for it where it named any, and not that of another payment. When a second person agrees it settles as the provider's own word would, once. An order that was paid, cancelled or lost its goods in the meantime makes no second one: the money is recorded and listed.
- **It is not**: the attempt ends, the order can be paid again. News of money after that changes nothing, whatever it says, and is listed.
- If the reason it stands aside changes before the second person agrees, what was written no longer counts. Money of a trial is never confirmed.
- Nothing is sent back and no provider is asked. Each word stays in `payment_attempt_decisions` with who wrote it and who agreed.

`GatewayDescription::namesNoCurrency` marks a provider whose answers name none. `ContractTerms::silentCurrencies` is the choice of an account that its one currency is meant; it is kept with each attempt as it is written.

## What was measured

`tests/Feature/PaymentEngine/Engine/WhatIsOfferedAndInWhichOrderTest.php`, one old and one new gateway in one shop:

- A shop that divides no account is asked nothing more; one that does is asked once more for its ways, and a list of them once more for the places, however many there are.
- The choice asks the database 12 times once the settings are in the cache and 19 times when they are not. Forty accounts ask as often as one. It took about 8 ms on SQLite in memory with forty accounts; on a server it was not measured.
- No provider is called by it.

`TwoAtOnceTest` runs separate processes on MariaDB 10.11: one page opened four times, two payments of one order opened together, one payment heard of four times, two payments of one order paid at one moment, four refunds at once, three people who publish at once, two payments of one order that each would show a code. On SQLite it is skipped. MySQL 8 was not run here.

## Next

1. The screens, which are the part Panel, on the services below.
2. Every gateway that is to be governed on a controller of its own declares `SEVERAL_ACCOUNTS`, which is the part Gateways. Until then `MovesAGateway::plan()` refuses it with the reason.
3. The fees of two choices beside each other, once the part Settlements has profiles. The comparison shows eligibility, account, amount and order.

`PaymentGatewayCatalogTest` (40 pages, 16 gateways, the currencies of the Gulf), `NoTestReachesALiveProviderTest`, `SaudiLiteralsAllowListTest` and `TheIntegrationMapSeparatesThreeStatesTest` are red since Ziina and the local gateways were joined. Their lines name those gateways and belong to those parts.

First step for whoever goes on: run `tests/Feature/PaymentEngine/Engine` on both databases, then read `Engine/Routing/PaymentRouter::decide()`.

## For the other parts

- **Tests**: `use Tests\Support\Payments\BuildsPaymentEngineWorld`. `aShopThatCollects()` gives one company, account and assignment that take money; `anAttempt()` begins a payment the way a door does; `$this->fake->provider` is the invented provider, where a test says what became of a payment. `connectors(...)` puts other connectors or descriptions in its place.
- **Panel**: a document has `accounts` (`account_id`, `is_on`), `assignments` and `offers`. An account it does not name stays as it is; what it says of one is put in force with it, so show the difference before publishing. `TriesSettings::decideWith($document, $context)` answers a draft and writes, locks and calls nothing. An offer row of a gateway on its old settings, of `cash_on_delivery`, `wallet` or `offline_payment` decides place, name and visibility, never an account or a mode. `SettingsVersions` is the only writer of assignments and offers. `draft()`, `save()` with the revision that was shown, `problems()`, `difference()`, `publish()`, `backTo()`. `StalePaymentSettingsException` says which version came in between, `PaymentSettingsRefusedException` carries the problems line by line. Publishing governs no gateway that ran before: that is `MovesAGateway::move()`, after `plan()` was shown, and `takeBack()` undoes it. `ComparesTheChoices::asIfMoved()` shows what a move would change and writes nothing. `GivesMoneyBack::left()`, `ask()`, and `byHand()` for a gateway that gives back on its own site only. `EndsAnAttempt::whyNot()` says whether the button may be shown, `end($attemptId, $because, $by, $knowingItIsOpen)` ends it; it needs a permission of its own, and who, when and why stand in `ended_by`, `ended_at` and `ended_because`. Ask the permission of the person in the controller, every time; the services do not know who is signed in.
- **Gateways**: register the door of notifications under the name `payments.notify` with the parameters `gateway` and `account` (`webhook_path_token`); `Engine/NotificationAddress` uses it as soon as it exists. Open the account with `OpensAccounts::ofNotificationToken()`, ask the connector `vouchesFor()` and `noticeOf()`, and hand the notice to `AsksTheProvider::hearANotice()`. Settle nothing yourself. Refunds are asked for, read and heard of through `GivesBack`; `hearRefund()` answers null for one nobody here asked for, and a person then looks at the provider. A gateway on a controller of its own is governed only if its description is `ADDON` and declares `START` and `SEVERAL_ACCOUNTS`, which says that its controller reads the account the payment is stamped with.
- **Connectors**: throw where there was no answer, and the engine writes "unknown". Answer `FAILED` from `find()` only where the provider says for certain that it has no such payment. `fixesTheAmount` and `tellsOurReference` in the description are promises, each with its official source.
- **Connectors, amounts**: `least` and `greatest` beside `places` and `step` in `currencies` are amounts as text, and leave the gateway out under or over them. Where the smallest coin depends on the account, implement `CountsAsItsAccount` beside `PaymentConnector`. An answer that says COLLECTED and names no amount or currency waits for a person, unless `fixesTheAmount` is promised.
- **Connectors, ways**: read `$attempt->route->way`; null is an attempt without one. Answer `shown` with what the customer pays with outside the shop, and `endsAt` with its offset. Implement `AsksAboutPlans` and `EndsWhatWaits` beside `PaymentConnector`. `$attempt->paysFrom` is there in `start()` alone: put it in no log, no `keep` and no `said`. `onlyCurrency` is for a provider that deals in one currency and never names it.
- **Panel, accounts**: show and check a field only where `CredentialField::isOf($region)` is true for the region of the account. `MerchantAccounts::missing()` does so already.
- **Panel, ways**: `SettingsDocument::WAY_KEY` and `PLACE_KEY` name a row. Problems may name `ways.N` and `places.N`. `ListsWaysToPay::listWith()` is the preview; every exclusion has a reason and, in a list, its `way`. Claims are `payment_attempt_refunds` in the state `claimed`.
- **Doors, ways**: after `generate_link()` go to the address it answers and look at no number of your own: it may be the one of a payment that waits already. Draw `Attempt::$shown`; `RoutingOffer::$isShown` is for the product and the basket alone.
- **Doors, contracts**: `PaymentContext` takes `goods` (product ids; an empty list for a wallet), `order`, `site` and `displayCurrency`. Name them by their names: what is not passed is unknown, and a contract that limits goods then leaves the gateway out. The start of a payment fills them itself.
- **Doors**: ask `GovernedMarkets::isAskedIn($market)` whether a market has anything to ask here. `governs()` is true for a connector that never ran another way in every market, also where nobody set anything, and is no answer to that. An old gateway a row hides is refused by `generate_link()`; an order paid in cash, from the wallet or by hand is not started there, so its door has to ask whether the way is offered. Show `RoutingDecision::$offers` in its order. `PaymentWayNotOfferedException` and `PaymentIsStillDecidedException` are `InvalidArgumentException`, so a door that caught a refusal before catches these.
- **Settlements**: bind `SettlementProfiles`; the number it answers is frozen on the attempt. `payment_account_assignments.account_id` is the account of an assignment. In `payment_attempts`: `id`, `payment_request_id`, `subject`, `order_id`, `order_group_id`, `state`, `provider_reference`, `gateway`, `account_id`, `assignment_id`, `settlement_profile_id`, `market`, `company_id`, `currency`, `amount` (text), `collected_at`, `raised`. A basket has no order yet when its money comes: `collected()` is told before the order is written, so follow `order_group_id` to `orders.order_group_id` later, or `order_id` where the order stood already. A listener that fails loses its own writing and not the money, and is logged as `payments.money_was_not_heard_of`.

## Decisions

- **Company 0 is the shop itself**, in a shop that registers no companies. An unknown company is something else, and then nothing is collected the new way.
- **An account is one merchant for good.** New keys count its version up; another merchant is another account. New keys wait for a check before new payments use them.
- **A reference that names no merchant holds its number for all of them**, whichever of the two came first, so a payment settled before the move cannot be settled a second time after it.
- **Same second, same thing**: a second payment for an order counts as a new due only if the first was carried out before it began. In one and the same second a person looks.
- **A second payment for the same basket or order is refused** while the first is sent and unanswered, unknown, authorised or taken. One that only waits for the customer on the provider's page does not hold them back; if both are paid, both are recorded and shown.
- **Money after a cancelled order or an ended hold** is recorded as taken, put on the list of payments to look at, and carries out nothing.
- **A basket whose order could not be written** stays raised and goes on holding back a second payment for it until the order is there.

- **Two pages opened for one order** wait for each other when the customer is sent on. The second is not sent while the first may take the money, and shows what became of the first. A page that was open when its gateway was stopped, or when its goods were let go of, sends nobody on.
- **A refused due of an order is named** (`payment_way_not_offered`, `payment_is_still_decided`), so the app is answered 403. An answer without a name is 401, and signs the customer out.
- **What a draft removes is switched off and never deleted**, so an attempt always finds the assignment it was started by.
- **A gateway is moved shop by shop**, keeps the account of its country with its number, and is taken back to exactly what was there. Where it is not clear whose the merchant account is, it stays on the old way until a person says so.
- **A refund that was sent and not answered counts as given back** until the provider says otherwise.

- **Contracts that stood are not widened**: `decideWith()`, finding, opening and giving back have contracts of their own, so a part's own fake of `RoutesPayments` or `PaymentAttempts` goes on working.
- **Cash and the wallet stand before the gateways, a transfer by hand after them**, until the owner gives one a place. A routing rule says nothing of them, as it never did.
- **A person ends only what has no clear answer**, half an hour after it was sent, and the gateway is asked once more first where it can be. Money that comes for it later is recorded and listed and writes no order, because the customer may have paid another way since. An attempt whose money did not fit (another amount, another currency) is not ended this way: money was taken.
- **A case closed while nobody knew of money is opened again** when money is named.
- **An account that cannot be opened sends nothing.** The attempt stays as it was written and is logged; no other account is tried.

- **A contract's country is never guessed** from an address, a language or a currency. Where it is missing on a gateway that proves its countries, the account waits with a reason.
- **The country of an order without an address is the shop's.** An address whose country cannot be read is no country, and a contract that names countries then refuses.
- **Goods nobody named are refused** where an assignment closes categories. Money for a wallet has no goods and passes.
- **The domain is checked where the payment starts on the web.** An app id is checked only where the app says it, which none does yet.
- **An order let go of on a promise** (`AUTHORISED`, settled by the ledger that keeps the promise) is shown as paid, and `AttemptRegister::carriedOutOnAPromise()` stops it from holding back another payment. It stays a promise until its money is proved.
- **A way named nowhere is not open** once an account has a row. An account with several is not started before one is chosen.
- **Two accounts of one gateway** that are both divided meet only in a way both carry at the same `priority`.
- **An open page of a provider is ended too** where the connector can, but one that could not be ended holds nothing back, as before: only a code, a picture or a request does.
- **One that turns out to be paid while the next is begun** refuses the next, also where its order was written at once.
- **What a customer holds without an end** holds the next one back until the provider says it ended or a person ends the attempt.
- **The hold of stock is made longer for a code only where a shop says so**, in hours, on the way. A connector asks for an end no later than `held_until`. The number is the owner's to choose: whatever it is, nobody else can buy the goods meanwhile.
- **The hours stand with the account's way in the shop** and not in a table of their own: they are published, compared and taken back with the settings. Two accounts that carry one way each have theirs.
- **Only a cancelled order ends its payment.** A failed or returned one does not: a failed order may be paid again.
- **What cannot be ended is not hidden.** The attempt of a cancelled order stays open and listed until the provider says it ended, and money that comes is recorded and carries out nothing.
- **A second person is asked for a proof and for nothing else.** Taking a country back closes, so one person is enough.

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
| `payment_gateway_abilities` | shared | | What a provider can do in a country, the same for every shop |
| `payment_account_ways` | storefront | `market` | Which ways and programmes an account carries in a shop |
| `payment_way_places` | storefront | `market` | Where a way stands in a shop; an empty market is the rule for all of them |
| `payment_attempts` | storefront | `market` | The shop the payment was started in, frozen with its route |
| `payment_attempt_events` | derived | `attempt_id -> payment_attempts.market` | What was heard of one attempt |
| `payment_attempt_refunds` | derived | `attempt_id -> payment_attempts.market` | What was given back of one attempt |

Others:

- `tests/Unit/Architecture/ACompanyIsWrittenFromItsCountryTest.php`, `SOURCES`: `app/Services/Payments/Engine/Accounts/MerchantAccounts.php`, `$companyId ?: null` — the owner of a merchant account is said by a person, and is not the company of a country: one account serves several. `app/Services/Payments/Engine/Move/MovesAGateway.php`, `$plan->owner ?: null` — the company that owns the merchant account, or the one a person named in the move. `COPIED_WITH_THE_COUNTRY`: `MovesAGateway.php`, which keeps what the account held before the move, to put it back. `READS_ONLY`: `Engine/Sellers/WhoSells.php`, `Engine/Routing/FitsAnAccount.php`.
- `app/Services/Security/AddressesThatWriteOnAGet`: `pay/attempt/{attempt}` — the customer is sent there by their browser; it marks the attempt as sent once, and a second visit sends nothing.
- `PersonalColumns`, "the number of another row, a flag, a date or a kind": `payment_attempts.credentials_version`, `payment_gateway_accounts.credentials_version` — a count, and no key.
- `tests/Unit/Ci/GccMigrationsContractTest.php`, `NOT_EXPAND_ONLY`: `2027_08_01_100500_hold_a_reference_within_its_merchant.php` — rule 8 of PROGRAM.md; the wide key is laid before the narrow one goes, and code from before writes two empty columns, for which the wide key is exactly as narrow as the old one.
- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest` and `tests/Fixtures/storefront-key-stored-readings.php`: `MerchantAccounts` STORED, `add` 1, taken for the country of the merchant; `CarriesOldAccountsOver` STORED, `lookAt` 2, taken for the country of the merchant; `PaymentContext` and `FitsAContract` COUNTRY, the shop where no address says where the parcel goes; `MovesAGateway` STORED, `giveItsCountryBack` 2, taken for the country of the merchant; `OldWay` STOREFRONT; `PaymentRouter` and `ComparesTheChoices` COUNTRY, where nobody knows yet where the parcel goes; `WhoSells` STOREFRONT and STORED, `marketOf` 1, taken for the shop.
- `tests/Unit/Ci/CiStrictModeSplitRunsEveryDirectoryTest.php`, `ADDED_SINCE_THE_SPLIT`: `'tests/Feature/PaymentEngine'` — the directory of all parts of this program.

`EveryServiceClassIsReachedBySomethingTest` and two lines of `ACompanyIsWrittenFromItsCountryTest` name files of `app/Services/Odoo` and were red before this part.
