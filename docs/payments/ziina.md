# Ziina

One connector for the seven shops, key `ziina`, off in every one of them. **Nothing here was verified with Ziina itself**: no key of a real or a test account exists in this work. Everything below `passed on the simulator`, which is written from the documentation and is wrong wherever the documentation is.

## Where it stands

| Ability | State |
|---|---|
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

Next: the part Engine binds `PaymentAttempts` and `PaymentConnectors`; then the made-up accounts of `tests/Support/Payments/PaysWithZiina.php` give way to real rows.

**First step for whoever goes on:** run `tests/Feature/PaymentEngine/Ziina`, then do "With a key" below on a test account and correct `tests/Support/Payments/SimulatedZiina.php` wherever Ziina answers something else.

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

- **Engine** keeps everything `ProviderAnswer::$keep` names: `page` is where a customer is taken back to, `account_id` is compared with the next answer.
- **Engine** accepts "collected" after "failed": a customer may try another card on the same page (question 5 above).
- **Engine** writes `ziina` as the `payment_method` of the payment's row; the guard of `/payment` refuses the page otherwise.
- **Engine**, when a start got no answer: nothing can be looked for. A notification that names no known payment is matched by its `ourReference`, which has to be the id of an open attempt, and is then read from Ziina as that attempt.
- **Engine and the customer app**: the app ends a payment only on an address of the shop whose last part is `payment-success`, `payment-fail` or `payment-cancel`. The address given to `start` has to lead there after the server has asked Ziina, and the app has to be given `payment/ziina/pay` and not Ziina's own page, because it also counts the host it began on as the shop.
- **Panel** includes `admin-views.payments.ziina.partials._notification-address` with `address`, and then runs the design register again.
- **Carrying to the other six shops**: `config/ziina.php` is a new file and goes along.

## Decisions, each can be taken back

- **No logo**, only the name: the terms ask for written permission.
- `allow_tips` is always false; an answer with a tip in it is held for a person.
- The message at Ziina is the id of the attempt and nothing of the customer. With it a person can find a payment in Ziina's app whose answer was lost.
- `operation_id` is kept and never sent: the documentation gives it in the answer only, so it does not make sending twice safe.
- **The environment** is the one the attempt was started in. Ziina's answer does not say "test", so this cannot be compared with anything of theirs.
- The older page of gateways knows `ziina` and refuses to save it, and a row under that name is never offered (`PaymentGatewayCatalog::ONLY_THROUGH_THE_ENGINE`). It takes money through an account of a company or not at all.
- `payment/ziina/pay` starts nothing. It takes a customer back to the page an open attempt already has, and answers 404 for everything else.
- The currencies stand once, in `PaymentGatewayTrait`; the connector reads them there. How Ziina counts them is in `config/ziina.php`.
- Neither app was changed: both name a gateway they have no word for by its key, which reads "Ziina", and hold no list of gateways.
