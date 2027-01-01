# FastPay and FIB

Two connectors of the one engine, keys `fastpay` and `fib`, in the shops whose own file names them ([iraq.md](iraq.md)). Each is opened by nobody: without an account, an assignment and an offer in the panel no shop shows it and no call is made.

Where they stand: **simulated here only**. Nothing was tried at either provider, no account exists, and nobody at FastPay or at the bank has approved anything. The next two steps, a trial at the provider and the approval of the merchant, need the answers under [What the contract has to answer](#what-the-contract-has-to-answer).

## What was read, all on 2027-01-01

| Address | What was taken from it |
|---|---|
| `fast-pay.iq/integration`, `/integrate-web`, `/integrate-android` | That a notification address is set up and a payment is validated. The links in the first two lead nowhere |
| The collection of FastPay's requests at Postman (`19338260/2s9YkkeNKN`, published 2023-12-26) | Every request, field, answer and code used here |
| `pub.dev/packages/fastpay_merchant` 1.3.1 and its source | That the package for apps wants the store number and the store password inside the app |
| `fib.iq/integrations/web-payments`, English and Arabic; `fib.iq/fib-payment-gateway` | Token, create, status, notification, cancel, the trial address |
| The bank's own packages at GitHub: Laravel, PHP, Flutter, Python, WordPress | Refund, `expiresIn`, `refundableFor`, `redirectUri`, the other words of a status, two live addresses that do not agree |

Not read: `developer.fast-pay.iq` (empty without a browser), `fast-pay.iq/integrate-ios`, FastPay's package for React and its GitHub. Nothing was concluded from them.

## FastPay

| Field of the account | Needed | What it is |
|---|---|---|
| `store_id` | yes | The store, the same as the merchant of the account |
| `store_password` | yes | In the body of every request |
| `api_url` | yes | The address of the service. FastPay does not publish it, so the contract names it. Only https under `fast-pay.iq`; a host that begins with `staging-` is for trying, any other for real money |
| `refund_secret_key` | for refunds | Stands in Store Details in its panel. Without it nothing is given back from here |

- **Begun by the server, paid on its page**, in the browser and in the app alike. Its package for apps is not used: it needs the store password in the app.
- **Our order number** is the attempt without its lines, 32 letters and digits. `bill_amount` is a whole number of dinars: 25,000 is 25,000.
- **Money is what `payment/validate` says** of our order: `Success`, its transaction number, amount, currency and order. The engine compares them with what was frozen. Its notification carries no signature, so it is believed in nothing: it names an order, and FastPay is asked. Whoever posts a made-up one to the unguessable address of an account makes us ask once more and nothing else.
- **No notification, and "no transaction found", are no refusal.** The attempt waits. Only where the address of the page was lost with the answer, so that it reached nobody, is such an attempt over.
- **No way to end an open page** is published, so none is claimed. Whoever pays two open pages has paid twice: both are recorded and the second waits for a person.
- **Refund**: first `refund/validation`; then the payment is read for the wallet it came from, which is used and not kept; then one `refund`; then `refund/validation` again. FastPay says "already refunded" of an order as a whole, so a payment is given back once from here, whole or in part, and what is left after a part is given back in its panel and written down by hand.

## FIB

| Field of the account | Needed | What it is |
|---|---|---|
| `client_id`, `client_secret` | yes | The shop at the bank; a token is asked for before each call and never kept |
| `api_url` | for real money | The address of the service. For trying it is `fib.stage.fib.iq` and may stay empty. Only https under `fib.iq` or `fibpayment.com`; a host with `stage` or `dev` in it is for trying |
| `refundable_for` | for refunds | How long a payment may be given back, as the contract says: `P7D`, `PT48H`. The bank is told when the payment is made, so an earlier payment does not gain it later |

- **Shown** as [doors.md](doors.md) says: the bank's own picture of the QR, the code to type beside it, and its three apps on a phone. The page opened again shows the same one. An answer with nothing to show is cancelled at once. Links anywhere but under `first-iraqi-bank.co` and `fib.iq` are left out.
- **It ends with the hold of the goods** where there is one, and otherwise when the bank says.
- **Money is what the status says**: `PAID` with amount and currency. The notification is a hint, for it is not signed. The name and the IBAN of the payer come with the status and are not kept.

| The bank says | It is here |
|---|---|
| `UNPAID`, `PENDING` | waiting |
| `PAID` | collected, once amount and currency are the same |
| `DECLINED`: `PAYMENT_EXPIRATION`, `PAYMENT_CANCELLATION`, anything else | expired, cancelled, failed |
| `CANCELED` | cancelled |
| `REFUND_REQUESTED`, `REFUNDED` | stays collected; where we had not heard of the money, a person looks |
| any other word, another payment, no answer | not known, and nothing changes |

- **Another way** opens only after an unpaid one was cancelled and the status says so. What could not be cancelled, or was paid in that moment, stays the only one.
- **A start whose answer was lost** stays unknown: the bank has no way to look up a payment by our number. It holds back any other payment of the same order until a person ends it, half an hour later at the earliest. Without a token nothing was sent, and that has simply failed.
- **Refund** whole only, and only for a payment that was made with `refundable_for`. That the bank took the request is not that the money went back: `REFUNDED` is. Where the status goes on saying `PAID` the refund is unknown, counts as given, is never sent again, and a person who looked at the bank's panel closes it.

A payment of FIB on the page of Wayl is Wayl's. Nothing here looks at it.

## The same in both

Whole dinars. An amount with a fraction is refused before anything is asked and never rounded. Amounts are compared as numbers of dinars, so `25000`, `25000.0` and `"25000.00"` are one amount and `25000.50` is none. An account asks only for payments that were started through it, whatever the settings say since. No key, token, phone, name or IBAN is written into a log, an attempt, an event or a refund.

## What the simulators made up

`tests/Support/Payments/SimulatedFastPay.php`: the address of the service; that an order nobody paid yet answers 404 like one it never saw; that an order number is taken once; every status but `Success`.
`Declined` and `Expired` are read as refused and ended, whatever their capitals. FastPay publishes neither word, so this is our reading; any other word stays unknown, and a later `Success` still settles.
`tests/Support/Payments/SimulatedFib.php`: that the status tells of a refund; that a cancelled payment is `DECLINED` with `PAYMENT_CANCELLATION` at once; how it refuses.

## What the contract has to answer

FastPay:
1. The address of the service, for trying and for real money.
2. Whether `bill_amount` is whole dinars, and the least and the greatest amount.
3. What `payment/validate` says of an order that is unpaid, cancelled or refused, and every word of `status`.
4. How long a page can be paid, and whether it can be ended.
5. Whether a notification can be proved (signature, fixed addresses), whether `callback_url` or the address in the panel is used, and whether it is sent again.
6. Whether an order can be given back in several parts, and whether a repeated refund is harmless.
7. Whether `cart` is text, as its table says, or a list, as its example shows. Text is sent.

FIB:
1. The address for real money. Its packages name two.
2. Whether a fraction of a dinar exists, and the least and the greatest amount.
3. Whether `expiresIn`, `refundableFor` and `redirectUri` are taken; they stand in its packages and not in its guide.
4. Whether the contract includes refunds, within what time, and whether the status then says `REFUND_REQUESTED` and `REFUNDED`.
5. Whether a notification can be proved, which answer it expects and whether it is sent again.
6. How to find a payment whose answer was lost.
7. Under which names its app links stand for real money.

## Lines for lists that are kept by hand

Proposed and not written: `'fastpay'` and `'fib'` in `PaymentGatewayCatalog::ONLY_THROUGH_THE_ENGINE`, and in `GATEWAYS_PAYMENT_METHODS` of `app/Library/Constant.php` `['key' => 'fastpay', 'value' => 'FastPay']` and `['key' => 'fib', 'value' => 'First Iraqi Bank (FIB)']`.
