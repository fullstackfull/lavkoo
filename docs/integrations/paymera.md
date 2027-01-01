# Paymera gateway

Code: `app/Http/Controllers/Payment_Methods/PaymeraController.php`. Routes: `paymera.pay` and `paymera.callback` in `routes/web/routes.php`.
Tests: `tests/Feature/Payment/PaymeraCallbackTest.php`, `tests/Feature/Payment/PaymeraTakesOnlyTheCurrencyOfItsTerminalTest.php` and `tests/Feature/Payments/TheCheckoutChoosesTheCurrencyThePaymeraTerminalTakesTest.php`.

## Configuration

| Setting | Where | Notes |
|---|---|---|
| `PAYMERA_SECRET_KEY` | Environment (`config('services.paymera.secret_key')`) | Value of the `X-Secret-Key` header sent to Paymera, with the token as a bearer. Set it where Paymera gave the shop one. Never commit it. |
| Terminal ID, username and token | Admin payment settings (`addon_settings`, key `paymera`) | A terminal opened with a username and no header secret is asked with both (HTTP Basic). |
| The currency this terminal takes | The same screen, `terminal_currency` | Optional: `SYP` or `USD`. Paymera is told a figure and no currency, so the shop cannot see which one a terminal takes; the operator records it here. When recorded, it is the only currency the platform offers Paymera for: a shop that prices in several currencies stores the payment in it, and a payment in the other one is refused before Paymera is asked. When not recorded, both are accepted. |
| Amounts sent to Paymera | The same screen, `whole_amounts_only` | Optional. Empty, an amount is sent rounded, as described under "amount rounding". With `1`, an amount with a fraction is not sent: a customer who pays for a basket on the website is led back to choose another way, and anybody else is told that the payment did not work. A payment sent before the setting was turned on is read at the figure it was sent with. |

A payment in a currency the platform does not offer Paymera for (`PaymentGatewayCatalog::declaresCurrency()`: SYP and USD) is refused before Paymera is asked, whatever is recorded.

There are two ways a terminal is asked: with the header secret and the token, or with the username and the token. When neither pair is complete, the gateway counts as not configured: no request goes to Paymera, the payment fails, and the line in the log names what is missing.

## Before deploying this change

1. Where Paymera gave the shop a header secret, an authorized person sets `PAYMERA_SECRET_KEY` on that environment, from the secret store. A terminal asked with its username needs nothing here.
2. Run `php artisan config:clear`, or `php artisan config:cache` where the server caches configuration.
3. Make one test payment on staging and check that the status request succeeds.

If step 1 is skipped where it applies, Paymera's status check cannot run. A customer who already paid at Paymera then ends the callback with an unpaid order.

## Secret rotation

The header value used before this change was committed to this repository, so it is in git history and must be treated as exposed. An authorized person rotates it with Paymera and sets the new value through `PAYMERA_SECRET_KEY`. Rotation is not part of this change, and this change does not use or change any production key.

## Logging

- The callback writes no request data, URL or payload to any file or log.
- A failed hook is written as `Paymera success hook failed`, when the success hook throws. Its context holds `payment_id`, the exception class, the file and the line. It holds no message and no payload.
- The debug files `storage/logs/paymera_callback_test.txt` and `storage/logs/paymera_hook_test.txt` were written by earlier code and may hold personal data from past callbacks. Deleting them is an operator action on each server, after a retention review. This change does not delete them.

## Callback trust model

The callback is unauthenticated, so the controller does not trust its contents. It asks Paymera for the status (`GET /api/get-payment-status/{paymeraPaymentId}`) and acts only on that answer:

| Status | Effect |
|---|---|
| `A` accepted | Settles the payment once, then runs the success hook. A payment whose currency this terminal does not take is left open, with a `gateway.outcome_not_known` line for the operator, because Paymera has the money and nobody can say in which currency. |
| `P` pending | No hook. The customer returns to the `fail` page. |
| `F`, `C` failed or cancelled | Runs the failure hook. |
| anything else | Runs no hook. |

## Verification and duplicate callbacks

- The callback never trusts its own body. It takes the Paymera payment id stored when the payment was created, asks Paymera for that payment's status, and acts only on that answer.
- A payment is settled by `SettlesAConfirmedPayment`, as every other gateway's is: once for a payment and once for one `rrn` of Paymera's. Where Paymera names no `rrn`, its own payment id stands for it. Only the request that settled the payment runs the success hook. A repeated callback finds the payment already paid, returns success, and neither asks Paymera nor runs the hook again. Test: `test_a_repeated_accepted_callback_runs_the_success_hook_once_and_asks_paymera_once`.
- A pending, rejected or network-failed status never marks a payment paid and never runs the success hook. Each has a test.

- Where the status response states an amount (`Data.amount`), it has to be the whole figure the payment was created with. Any other one leaves the payment open and is reported to whoever watches the platform. A payment in a currency the terminal does not take is not settled either. Test: `test_a_figure_paymera_states_has_to_be_the_one_it_was_asked_for`.

## What the callback cannot verify yet

- Whether Paymera states an amount at all. This repository documents the status response only as `ErrorCode`, `Data.status` and `Data.rrn`, and Paymera's own description of it could not be found, so a response without an amount is settled at the figure the payment was created with. A trial with Paymera shows which fields it returns; a currency or a terminal among them belongs in the comparison too.

## Open decision for the payments owner: amount rounding

- The create request sends `(int) round(payment_amount)`. A price of 12.75 goes out as 13. For a currency with three decimal places, part of the price is dropped. The current behaviour is pinned by `test_current_behaviour_the_create_request_sends_the_amount_rounded_to_a_whole_number`. It is not endorsed. Changing it changes what customers are charged, so the unit Paymera expects must be confirmed by the payments owner first.

## Known issue outside this change

`app/Http/Controllers/Payment/PaymeraController.php` is a duplicate with the same class name. It has `dd()` calls and the same header value written in source. PR #3 deletes it. Until that PR merges, the duplicate still carries the old value.
