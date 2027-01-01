# Doors: how a customer and a seller see paying

What the website's payment page, the API and the two apps show of `ListsWaysToPay::list()`. The engine decides; the doors only show it, in its order, and ask it again at the start.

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
- **One payment, one page.** Opening it again shows the same number or code. It asks the server how it stands, and nobody writes a PIN, a code of a bank or a picture of a screen there. Another form of the same payment ends the first before it opens (`FormsOfAPayment`).
- **Nothing private.** No account, assignment, reason or settlement is in any answer.
- The config names `payment_options` only where the market is asked, so a new app on an old server stays with the lists of the config, and an installed app finds the same ways in both lists it reads.

## Ways, and what a connector gives the page

- A way is shown and sent back by the name of the list (`instapay`, `pay_later:valu`). `StartAtTheDoor` finds it among what is offered now, puts the gateway behind it into the request and keeps `way` with the payment. A client never names an account, and a `way` it sends itself is not read.
- `payment_plan` beside it is the plan as the list of plans gave it out. The engine reads its mark and asks the lender again before anything is sent; a plan that is gone or was for another sum starts nothing.
- The plans stand under their way on the payment page (`PlansToChoose`), asked by POST once the way is chosen: `checkout-payment/plans` for the website, `api/v1/payment-options/plans` for the app. An app asks only where a way says `has_plans`. None is chosen for the customer, and with plans in front of them they must choose one.
- Only a plan the engine would start with is shown: the lender numbered it, its connector is an `AsksAboutPlans`, and the shop left it on. Where there is none, or nobody answers within ten seconds, nothing is said and the lender's own page asks. A start without `payment_plan` is taken as before, so an installed app goes on working.
- The plan goes to the account that gave it out, also where another gateway carries the way first. One that no account knows is refused with `payment-plan-changed`, and nothing is written.
- The plan looked at under a price is marked by its `promise`. Where none asks the same money any more, the page says so.
- No provider gives numbered plans through `payments.way_plans` today: Paymob has a widget alone. So no shop shows the chooser until a source gives `ProviderPlan`s with a number.
- The page draws `Attempt::$shown`. The `text` of a QR is what the code says, or a picture: `data:image/png|jpeg|gif|webp`, or an https address whose path ends as a picture does. Any other address is drawn as a code. `endsAt` carries its offset and is shown in the time of the market.
- Beside a QR stand `code`, for whoever types it, and `links`, the apps that open the payment: `to` is the key of the words on the button, `url` an https address. The apps are shown on a phone alone, before the QR. Nothing of them is left once the payment is over.
- The names of the gateways of Iraq are `gateway_qi_card`, `gateway_zaincash`, `gateway_fastpay`, `gateway_fib`, `gateway_asiapay` and `pay_through_wayl`. A gateway without a picture stands by its name alone, on the website and in the app.
- In the app, a link from this page opens the app it belongs to; a phone without it reads the address in the same window. Back from there the app asks the server whether the money came, and stays on the page where it did not.
- A way whose number nobody can cancel (`RoutingOffer::$staysOpen`) says so in its sentence, before it is chosen, on the website and in `text` of the answer to the app.
- A request instead of a QR, and back, is a new attempt (`FormsOfAPayment`). It is offered for InstaPay and, towards a request only, for a wallet, and only where the connector is an `EndsWhatWaits`. Where the first cannot be ended it stands, and the page says so. The address is never stored here; the page shows it masked.

## What was measured

The payment page drawn by the theme in a whole shop, the middle of 15 loads on the machine of the tests: before 598 questions to the database and 516 ms; with everything off 601 and 497 ms (one question more since a connector is governed everywhere); with a gateway chosen the new way 623 and 518 ms. The times differ less than two runs of the same page do.

## Money back from the desk of the administration

Built; passed in tests with a provider that does not exist. `Payments/Doors/RefundsAtTheDesk` stands between the desk and the engine's `GivesMoneyBack`.

- **Where.** A refund request marked refunded as `digitally_paid`, and a cancelled order closed by `the_way_it_was_paid`, where the order's payment was collected by an attempt of the engine. Every other order, cash and the wallet go on as before.
- **How much.** What `RefundPayout` says this refund is of the payment, in the payment's currency. The engine refuses more than what is left.
- **Once.** The decision has one name (`refund-{request}-{n}`, `cancellation-{order}-{n}`), so two presses or two people make one refund. Only after a refusal is there a next number. The second person of `RefundApproval` is asked before anything is sent.
- **Written down after a yes only.** One that waits or that nobody knows is said on the page and asked about at the next press and by the engine's own follow-up. An answer that was lost, with no number to ask by, waits for a person in the refunds to finish by hand.
- **What a gateway cannot do** becomes a task in that list, and nothing is sent. Once the task is closed as paid, the same button writes the refund down.
- **One way at a time.** While it is on its way no other way can be chosen, the request cannot be refused and no other item can be sent in its place. A shop of a seller cannot mark it refunded: the platform holds the money.
- **Not yet.** The money an edited order gives back (`manually`) is still sent by a person.

## Guards that stay red until a person adds the line

- `tests/Feature/Storefront/StorefrontSalesRoutesTest.php`, `PAGES_THAT_STAY_OPEN`, 'a payment under way': `payment-waiting` — whoever paid sees how it ended, also while the shop is in maintenance.
- `tests/Feature/Storefront/ResolveStorefrontMiddlewareTest.php`, `test_the_alias_resolves_the_storefront_only_on_storefront_facing_routes`: `str_starts_with($uri, 'api/v1/payment-options')` — the ways to pay are those of the market being shopped in.
- `CiEveryTestDirectoryRunsOnARealEngineTest`, `CiStrictModeCoverageIsDeclaredTest` and `TheChunkedGateCoversEveryTestDirectoryTest`: `tests/Feature/PaymentEngine` in the paths of `.github/workflows/ci.yml` and in the chunk `payments-and-marketplace` of `scripts/ci/gate-chunks.txt`.

- `tests/Feature/PaymentEngine/Gateways/WhatIsShownIsWhatIsTakenTest.php`: `SHOW_EVERYTHING = []` — the wallet and the order pages ask the market now.

## Open

- The plans are chosen for a basket alone. What an edited order still owes is paid without them, and the lender's page asks.
- Where the lender withdraws a plan between the choice and the start, nothing is sent and the customer reads that the payment failed, without the reason: the page is of Engine.
- In the window of the app the page opens in the language the shop speaks by itself: the language is not kept with the payment.

- An attempt handed over to a gateway with a controller of its own, and given up by the customer, stays `WAITING` and is named on the payment page until the engine closes it: asked of Engine.
- The page a customer returns to (`payments.attempt.return`) draws `payment.myfatoorah-pending` for an undecided payment. `payment-waiting` says the same in the shop's own look and asks again by itself: proposed to Engine.

## Next

1. Cash and the wallet offered by `decide()`, once the engine can offer a way that has no connector.
2. The apps on a simulator and on a real phone. Only widget tests were run.

First step for whoever goes on: `ThePageTheStartAndTheWaitingAreOfOneEngineTest`, which goes the whole way with the real engine and a provider that does not exist.
