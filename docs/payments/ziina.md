# Ziina

One connector for the seven shops, key `ziina`, off in every one of them. **Nothing here was verified with Ziina itself**: no key of a real or a test account exists in this work. Everything below `passed on the simulator`, which is written from the documentation and is wrong wherever the documentation is.

## Where it stands

| Ability | State |
|---|---|
| The engine's own choice, accounts and attempts, from the page to the refund (the journeys below) | passed on the simulator, on SQLite and MariaDB |
| Money that disagrees is refused by the engine, with its reason, and listed for a person | passed on the simulator |
| Starting a payment, its page, three currencies on one account | passed on the simulator |
| Reading a payment; only `completed` that agrees in account, id, amount and currency is money | passed on the simulator |
| Lost answer: stays unknown, nothing is sent twice | passed on the simulator |
| Refund, whole and in part, with a state of its own | passed on the simulator |
| Notification: signature over the raw body, the account's own secret, Ziina's addresses | passed on the simulator |
| Name, currencies and start page in every list of gateways | built, tested |
| Notice with the address to copy, `admin-views.payments.ziina.partials._notification-address` | built, tested; the part Panel has to show it on the page of an account |
| Words in the seven folders of `resources/lang` | built, tested; nobody who speaks them has read them |
| Settlement | stopped because Ziina documents no statement and no call for one. What a payment's own answer says (`settled`, `fee_amount`) is kept with the attempt |
| Anything with an account of Ziina | not verified |
| Switch in a live shop | not switched on in production |

Next: the one line in the engine named first under "What the other parts have to do for it". Without it Ziina is offered only where a row of `payment_gateway_moves` hands it to the engine, as if it had once run another way.

**First step for whoever goes on:** run `tests/Feature/PaymentEngine/Ziina`, then do "With a key" below on a test account and correct `tests/Support/Payments/SimulatedZiina.php` wherever Ziina answers something else.

## The journeys

`WhereZiinaIsOfferedTest` and `AZiinaPaymentFromThePageToTheRefundTest`, through the real engine; only Ziina is simulated.

| Journey | Held by |
|---|---|
| Off: another gateway pays as before, and Ziina hears nothing | `test_a_shop_that_has_it_off_…` |
| On in one market, closed in every other | `test_it_is_offered_in_the_one_market_…` |
| One account, three markets and currencies, an order for each, one of them stopped | `test_one_account_collects_three_currencies_…` |
| A company without a mandate | `test_another_company_does_not_collect_…` |
| Two accounts for two currencies; two alike take nothing | `test_two_accounts_take_two_currencies_…` |
| Hiding before preferring; the start follows what was shown | `test_hiding_comes_before_preferring_…` |
| Another channel; an address that changes what is allowed | `test_it_is_refused_on_another_channel_…` |
| Three decimals | `test_dinars_are_taken_exactly_…` |
| Nothing offered; an old app that names it | `test_where_nothing_is_offered_…` |
| Paid, waiting, declined, called off, given back | `test_the_customer_is_told_…` |
| One payment for two orders | `test_one_payment_of_ziina_never_pays_for_two_orders` |
| Ten notifications, new keys, a late return, two partial refunds | `test_ten_notifications_…` |
| Forged or foreign notification; the registered address untouched | `test_a_notification_that_is_forged_…` |
| Notification before the customer; the page closed and opened again | `test_the_notification_may_come_before_…` |
| Tables made again; Ziina closed while a payment is open | `test_the_tables_made_again_…` |
| Order, payment, settlement and refund kept apart | `test_the_figures_of_the_order_…` |

Not run: Odoo and the split of a settlement, which are not built on the base; two requests at the same instant. Two doors are played by the tests because nobody has built them yet: the one that receives notifications, and the one that gives money back.

## What the owner has to do

1. Have a **business account** that Ziina has approved. Ask Ziina in writing whether the company, its goods and each country it sells to are accepted: its terms leave that to Ziina.
2. Open <https://ziina.com/business/connect>, choose "Other builder or custom", confirm by phone and email, and copy the **access token**. It is shown once and it opens the whole account, transfers included. It is typed into the panel and nowhere else.
3. Think of a **notification secret**: a long random text.
4. Type both into the account's page in the panel, in the environment "test" first. The **account number** may stay empty.
5. **Notification address.** The panel shows it to be copied. Ziina keeps *one* address for an account; registering a new one removes the old one, and the documentation gives no way to see which is registered. So before registering, ask who else uses this account (another website, a plugin, a shop of ours). Nothing in this program registers or deletes an address: not saving, not testing, not a command.
6. If the shop stands behind a proxy or a CDN, `TRUSTED_PROXIES` has to name it. Otherwise every notification seems to come from the proxy and is refused. Payments are still found by asking Ziina.

| Field | Needed | Secret | What it is |
|---|---|---|---|
| `access_token` | yes | yes | sent as `Authorization: Bearer` |
| `webhook_secret` | for notifications | yes | signs `X-Hmac-Signature`; while it is empty no notification is believed |
| `account_id` | no | no | when filled in, a payment of any other account is held for a person |

## With a key

Each of these is a question the documentation leaves open. Test payments only, with the cards of <https://docs.ziina.com/test-cards>.

1. The host of `redirect_url`. The connector sends a customer only to `https` on `ziina.com` or below it (`config/ziina.php`, `page_domain`).
2. The least amount in each currency other than the dirham.
3. Whether the same refund `id` sent again is refused or answered with the refund that stands.
4. The status codes of a refusal. 400, 401, 403, 404 and 422 are read as "not taken"; everything else as "not known".
5. Whether a payment can change from `failed` to `completed` when the customer tries another card on the same page.
6. Whether `GET /account` answers this token. The documentation says it "works only with OAuth 2.0 flow".
7. The currency of `fee_amount`.
8. That a notification carries `success_url`. Without it an attempt whose answer was lost cannot be matched to its notification.

## What the documentation says

Read on 2026-12-31.

| Page | Taken from it |
|---|---|
| docs.ziina.com/getting-started, /developers/custom-integration | host, token, order of the calls |
| docs.ziina.com/supported-currencies | AED BHD EUR GBP INR KWD OMR QAR SAR USD; dinars and Omani rials in thousandths, whole tens of them |
| docs.ziina.com/api-reference/payment-intent, /create, /get, and payment-service-openapi.json | fields, statuses, `settled`, the least of 2 dirhams |
| docs.ziina.com/api-reference/refund/create, /get | the id is a UUID of ours; `pending`, `completed`, `failed` |
| docs.ziina.com/api-reference/webhook, /create, /delete | one address, signature, four addresses they come from, three tries again |
| docs.ziina.com/api-reference/account/get, account-manager-openapi.json | the account and its state |
| docs.ziina.com/test-cards, /developers/embedded-checkout, /business/other-platforms, /code-companion | test cards, the origin `pay.ziina.com`, where the token is made |
| ziina.com/terms | refunds within 60 days and not above the payment, its fee is not returned; the logo may not be used without written permission |

Not read: `ziina.com/brand` answered 404. Anything inside a signed-in account of Ziina was not seen. Not documented at all: a list or search of payments, reading the registered address, a statement of settlements, an id of a notification, whether a payment was a test.

## What the other parts have to do for it

- **Engine, first of all**: `GovernedMarkets::thatNeverRanAnyOtherWay()` takes every gateway with a page in `PaymentGatewayCatalog::startRoutes()` for an older one. Ziina has such a page, so it is offered nowhere until somebody moves it. The line has to ask `ONLY_THROUGH_THE_ENGINE` too: `in_array($gateway, PaymentGatewayCatalog::ONLY_THROUGH_THE_ENGINE, true) || !isset(PaymentGatewayCatalog::startRoutes()[$gateway])`. Tried in a copy: every test of the engine passes. Until then the tests write a row in `payment_gateway_moves` (`isHandedToTheEngine()` in `PaysWithZiinaThroughTheEngine`), which goes when the line is there.
- **Engine** lists for a person a payment whose connector answers "in review". Today it is kept and nobody is told: that is a payment of another account where the account has no number of its own yet.
- **Engine** gives a person a way to end an attempt whose start got no answer. Ziina cannot be searched, so it stays unknown, and the same basket cannot be paid again until a notification names it.
- **Engine** has the service that gives money back against an attempt, and **Gateways** the door that receives notifications.
- **Engine** keeps everything `ProviderAnswer::$keep` names: `page` is where a customer is taken back to, `account_id` is compared with the next answer.
- **Engine** accepts "collected" after "failed": a customer may try another card on the same page (question 5 above).
- **Engine**, when a start got no answer: nothing can be looked for. A notification that names no known payment is matched by its `ourReference`, which has to be the id of an open attempt, and is then read from Ziina as that attempt.
- **The customer app** is given `pay/attempt/{id}` by the engine and ends on an address of the shop whose last part is `payment-success`, `payment-fail` or `payment-cancel`; the tests hold both.
- **Panel** includes `admin-views.payments.ziina.partials._notification-address` with `address`, and then runs the design register again.
- **Carrying to the other six shops**: `config/ziina.php` is a new file and goes along.

## Decisions, each can be taken back

- **No logo**, only the name: the terms ask for written permission.
- `allow_tips` is always false; an answer with a tip in it is held for a person.
- Money that disagrees is handed to the engine as money, in Ziina's own figures, because the engine refuses it, names the reason and lists it. Called "in review" by the connector it was seen by nobody. Only what the engine cannot compare is still "in review".
- The least of 2 dirhams is asked when the payment starts, not when it is offered: a market that sells for less gets a least amount on its assignment.
- The message at Ziina is the id of the attempt and nothing of the customer. With it a person can find a payment in Ziina's app whose answer was lost.
- `operation_id` is kept and never sent: the documentation gives it in the answer only, so it does not make sending twice safe.
- **The environment** is the one the attempt was started in. Ziina's answer does not say "test", so this cannot be compared with anything of theirs.
- The older page of gateways knows `ziina` and refuses to save it, and a row under that name is never offered (`PaymentGatewayCatalog::ONLY_THROUGH_THE_ENGINE`). It takes money through an account of a company or not at all.
- `payment/ziina/pay` starts nothing. It takes a customer back to the page an open attempt already has, and answers 404 for everything else.
- The currencies stand once, in `PaymentGatewayTrait`; the connector reads them there. How Ziina counts them is in `config/ziina.php`.
- Neither app was changed: both name a gateway they have no word for by its key, which reads "Ziina", and hold no list of gateways.
