# Doors: how a customer and a seller see paying

What the website's payment page, the API and the two apps show of `RoutesPayments::decide()`. The engine decides; the doors only show it, in its order, and ask it again at the start.

## Where things are

| What | Where |
| --- | --- |
| The context of a question: market, currency, sum, address, device | `app/Services/Payments/Doors/ContextOfADoor.php` |
| The answer as a page shows it | `WaysToPayHere`, `OfferedWays`, `WayToPay` in the same folder |
| The second question, at the start, and its refusals | `StartAtTheDoor` (`payment_way_not_offered`, `payment_is_still_decided` and `payment-changed`; a way of the shop's own keeps `payment-method`) |
| A payment that is still undecided | `OpenPayments`, `OpenPayment`, page `payment-waiting` |
| A payment made outside the shop: a QR, a number, a request, a link | `app/Services/Payments/Doors/Shown`, page `pay/attempt/{attempt}` drawn by `payment/shown.blade.php` |
| The e-mail address a market asks for | `EmailAtTheDoor`, `EmailAsked`, partial `_email-of-the-customer`; the rule and the check are of Markets |
| The app's question | `GET /api/v1/payment-options`, `GET /api/v1/payment-options/payment/{paymentId}` |
| Tests, with an engine, a country and a gateway that are made up | `tests/Feature/PaymentEngine/Doors` |

## Rules

- **Off is as before.** Where no gateway is governed in the market, the choice is not asked and every list, answer and refusal is the one of before. A connector alone changes nothing: a gateway that never ran any other way counts only where it was set up for the market.
- **Null is not empty.** `methods: null` says that the market is not asked and the lists of the config stand. `methods: []` says that there is no way to pay, and no other list fills it.
- **What was seen goes back.** `payment_seen` holds market, currency and sum. Another sum or market at the start is refused with the ways there are now. An installed app sends none and is not asked for it.
- **One market and one company.** The context takes both from the engine's `WhoSells`, as the start does, so the page and the start cannot differ.
- **Undecided is waiting.** The same basket or order is not paid a second time while the provider may have taken the money. Who only left the provider's page (`WAITING`) sees the payment named and may choose again; the engine asks about the first before a second starts. Another basket is never held up.
- **Cash, the wallet and paying by hand** keep the rules they had until their gateway is governed in the market.
- **Each way once.** Of one company one entry stands, two gateways that take nothing but the same cards are one, and from the second wallet on they stand under one name with their marks (`OfferedWays::eachOnce()`, `wallets()`; `kinds` and `text` in the answer to the app).
- **The e-mail address** is asked for where the market says so: `customer_email` in the answer to the app is null, or says for which ways it is needed and which address is on record. What is typed is sent as `customer_email` and never written into the account. An app that sends none reads the server's refusal.
- **One payment, one page.** Opening it again shows the same number or code. It asks the server how it stands, and nobody writes a PIN, a code of a bank or a picture of a screen there. Another form of the same payment ends the first before it opens (`giveInstead`).
- **Nothing private.** No account, assignment, reason or settlement is in any answer.
- The config names `payment_options` only where the market is asked, so a new app on an old server stays with the lists of the config, and an installed app finds the same ways in both lists it reads.

## What a connector gives the page

`ShowsWhatToPayWith` says what is shown for an attempt. As shipped it is `WhatTheAttemptKeeps`, which reads four keys from `kept`; a connector, or the engine for all of them, writes them with `->keeping(WhatTheAttemptKeeps::toKeep($answer->shown))`. The `text` of a QR is what the QR says and not a picture, `endsAt` carries its offset, and the end is shown in the time of the market. Offering a request beside a QR needs an implementation of its own for `otherFormsOf` and `giveInstead`; until it is bound no second form is offered.

## What was measured

The payment page drawn by the theme in a whole shop, the middle of 15 loads on the machine of the tests: before 598 questions to the database and 516 ms; with everything off 601 and 497 ms (one question more since a connector is governed everywhere); with a gateway chosen the new way 623 and 518 ms. The times differ less than two runs of the same page do.

## Guards that stay red until a person adds the line

- `tests/Feature/Storefront/StorefrontSalesRoutesTest.php`, `PAGES_THAT_STAY_OPEN`, 'a payment under way': `payment-waiting` — whoever paid sees how it ended, also while the shop is in maintenance.
- `tests/Feature/Storefront/ResolveStorefrontMiddlewareTest.php`, `test_the_alias_resolves_the_storefront_only_on_storefront_facing_routes`: `str_starts_with($uri, 'api/v1/payment-options')` — the ways to pay are those of the market being shopped in.
- `CiEveryTestDirectoryRunsOnARealEngineTest`, `CiStrictModeCoverageIsDeclaredTest` and `TheChunkedGateCoversEveryTestDirectoryTest`: `tests/Feature/PaymentEngine` in the paths of `.github/workflows/ci.yml` and in the chunk `payments-and-marketplace` of `scripts/ci/gate-chunks.txt`.

- `tests/Feature/PaymentEngine/Gateways/WhatIsShownIsWhatIsTakenTest.php`: `SHOW_EVERYTHING = []` — the wallet and the order pages ask the market now.

## Open

- An attempt that waits with an open number does not stop a second payment: whoever pays both has paid twice. The engine has to end the first at its provider before it opens the second, or count `WAITING` with a page among what nobody pays again.
- A plan chosen under a price reaches the payment page as a hint only ("you looked at this one"). Carrying the plan itself and asking for a new yes when it changed needs a plan in the context and in the offer of the engine.
- In the window of the app the page opens in the language the shop speaks by itself: the language is not kept with the payment.

- An attempt handed over to a gateway with a controller of its own, and given up by the customer, stays `WAITING` and is named on the payment page until the engine closes it: asked of Engine.
- The page a customer returns to (`payments.attempt.return`) draws `payment.myfatoorah-pending` for an undecided payment. `payment-waiting` says the same in the shop's own look and asks again by itself: proposed to Engine.

## Next

1. Cash and the wallet offered by `decide()`, once the engine can offer a way that has no connector.
2. The apps on a simulator and on a real phone. Only widget tests were run.

First step for whoever goes on: `ThePageTheStartAndTheWaitingAreOfOneEngineTest`, which goes the whole way with the real engine and a provider that does not exist.
