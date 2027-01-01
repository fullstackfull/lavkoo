# Doors: how a customer and a seller see paying

What the website's payment page, the API and the two apps show of `RoutesPayments::decide()`. The engine decides; the doors only show it, in its order, and ask it again at the start.

## Where things are

| What | Where |
| --- | --- |
| The context of a question: market, currency, sum, address, device | `app/Services/Payments/Doors/ContextOfADoor.php` |
| The answer as a page shows it | `WaysToPayHere`, `OfferedWays`, `WayToPay` in the same folder |
| The second question, at the start, and its refusals | `StartAtTheDoor` (`payment-method`, `payment-changed`, `payment-open`) |
| A payment that is still undecided | `OpenPayments`, `OpenPayment`, page `payment-waiting` |
| The app's question | `GET /api/v1/payment-options`, `GET /api/v1/payment-options/payment/{paymentId}` |
| Tests, with an engine, a country and a gateway that are made up | `tests/Feature/PaymentEngine/Doors` |

## Rules

- **Off is as before.** Where no described gateway is governed in the market, nothing is asked of the engine and every list, answer and refusal is the one of before. Without the engine bound it is the same.
- **Null is not empty.** `methods: null` says that the market is not asked and the lists of the config stand. `methods: []` says that there is no way to pay, and no other list fills it.
- **What was seen goes back.** `payment_seen` holds market, currency and sum. Another sum or market at the start is refused with the ways there are now. An installed app sends none and is not asked for it.
- **Undecided is waiting.** The same basket or order is not paid a second time while its payment is undecided. Another basket is not held up; the open payment is only named beside it.
- **Nothing private.** No account, assignment, reason or settlement is in any answer.
- The config names `payment_options` only where the market is asked, so a new app on an old server stays with the lists of the config, and an installed app finds the same ways in both lists it reads.

## Open

- The title of a gateway comes from its settings row, else from its description. A title for customers in `RoutingOffer` would be better: asked of Engine.
- A payment that was started and given up stays undecided until the engine asks the provider or lets it lapse; until then its basket waits. The engine has to close it: asked of Engine.

