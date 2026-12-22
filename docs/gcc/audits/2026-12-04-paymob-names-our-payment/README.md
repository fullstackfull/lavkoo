# The Paymob return that did not have to name our payment — found by reading, closed the same day

**Where it came from.** Not from a failing test. `d:629` of the acceptance tracker carries, in the card the previous
round wrote, this sentence about its own work:

> **RESIDUAL NAMED, too real to leave unsaid:** the code does not yet check that the gateway's answer names OUR
> payment, which this round's own change made possible.

Reading all 134 CODED cards on 2026-12-04 ([the clause extract](../2026-12-04-coded-triage/README.md)) turned that
sentence up as the one residual in the whole set that was neither waiting on an owner, nor on another repository,
nor on a moment that had passed. So it was measured.

## What was wrong

Three facts, each true of `main` before this change:

1. **The signature belongs to the account, not to the payment.** `PaymobController::callback()` verifies the return's
   HMAC with the secret of the company account the payment was taken through — one secret for every payment of that
   account.
2. **Which payment is being settled comes from the session.** `$paymentId = (string) session('payment_id')`.
3. **Paymob's own confirmation was never asked whose order it paid.** `PaymobTransactionInquiry::read()` took
   `success`, `pending`, `amount_cents` and `currency` out of the answer and nothing else. The browser return cannot
   supply it either: the `order` it carries is PAYMOB's order id, never the `special_reference` we gave the intention.

Put together: a signed Paymob return for transaction T, presented in another payment's session, was confirmed for
that other payment whenever the amount and the currency happened to match. `GatewayConfirmations` then held T
against the payment it settled, so the customer whose money it actually was could no longer settle theirs — the
money moved to whichever session reached the callback first. Two customers topping up the same figure in the same
market is ordinary rather than contrived, which is what makes this a defect and not a curiosity.

## Measured, before and after

Both before-figures were taken by removing the new check and running the same new tests, so they are the behaviour
of the code as it stood and not a prediction.

| Path | The new case | Before | After |
|---|---|---|---|
| Browser return (`/payment/paymob/callback`) | `GatewayReturnIsConfirmedWithTheGatewayTest::test_a_confirmation_that_names_another_payment_of_ours_settles_nothing` | `payment-success`, the other payment settled, the wallet credited | `payment-fail`, nothing settled, no money moved |
| Browser return, the inquiry endpoint's shape | `…::test_a_confirmation_naming_another_payment_beside_the_order_rather_than_inside_it_settles_nothing` | `payment-success` | `payment-fail` |
| Recovery sweep (`payments:sweep-unsettled`) | `APaidPaymentNobodyReturnedFromIsSettledTest::test_an_answer_about_another_reference_of_ours_settles_nothing` | `settled` = 1 | `settled` = 0, `unknown` = 1 |

The return test went from 14 cases to 17 and the sweep test from 16 to 18, and the file-level runs moved from two
failures and one failure to green. The whole of `tests/Feature/Payments` and `tests/Unit/Payments` is **490 tests /
2,344 assertions green on all three engines** — SQLite, MariaDB 10.11.14, and MariaDB 10.11.14 under
`DB_STRICT_TESTS=1` — against 485 before these five cases.

## What was changed, and what deliberately was not

- `GatewayTransactionState` carries `merchantReference`: what the gateway says OUR reference for the transaction
  was. It is reported, not judged — the state object has no payment to judge it against.
- `PaymobTransactionInquiry::ourReferenceIn()` reads it from `order.merchant_order_id` and, for the inquiry
  endpoint's shape, from `merchant_order_id` beside the order. `transactionOfOurReference()` additionally refuses an
  answer about a reference it did not ask about, which closes the sweep path at the same place.
- `GatewayReturnVerification::namesThisPayment()` is where the decision lives, because that class holds the payment.
  A mismatch is **UNKNOWN, not refused**: another payment's refusal says nothing about this one, and the rule this
  codebase already keeps is that telling a paying customer their payment failed is the worse of the two mistakes.

**Superseded on 2026-12-22 (DECISIONS.md, `d:637`):** such an answer is no longer a match. Paymob is asked once more by our own reference, and the payment stays open unless the same transaction comes back. As it was decided on this day: **an answer that names no reference of ours is read exactly as it was before.** Treating absent as "another
payment's" would refuse every payment on an endpoint that does not send the field, which is how a security check
becomes an outage. That is the one deliberate hole in the check, and it is the gateway's to close by sending the
field — which Paymob does send on both endpoints this code asks.

**Nothing about the switch changed.** `GCC_PAYMENT_CONFIRM_RETURNS` still ships OFF, so on today's platform this
code path is dormant and Saudi behaviour is untouched: with the switch off `confirm()` answers `unknown` before any
of this is reached. The check therefore hardens the confirmation path for the day the owner turns it on, and changes
no payment taken today.

## What this does NOT settle

`d:629` is not raised here. Its remaining stated reason — "a draft on main, dormant by default" — is the previous
round's, and the new evidence is a local run plus whatever comprehensive CI reads next; the row moves when a run on
a published head has read `tests/Feature/Payments` on a real engine, and not before. Merging any of this into `main`
stays forbidden without the owner's approval, as does switching the gate on.
