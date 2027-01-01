# AsiaPay and Wayl in Iraq

Two connectors, keys `asiapay` and `wayl`, one account for each contract, through the engine's own tables. They are there only in a shop whose `gateways.json` names them, and even there nobody sees them: without an account, an assignment and an offer in the panel no call is made.

**Built, and passed on the simulator. Nothing was tried at AsiaPay or at Wayl, on a test account or any other, and nothing is switched on in production.** Every test runs against `tests/Support/Payments/SimulatedAsiaPay.php` and `SimulatedWayl.php`, which follow the pages below and say themselves what they made up.

## What was read

All on 2027-01-01.

| Address | What was taken from it |
|---|---|
| `https://www.asiapay.iq/integration` | Token, preOrder, queryOrder, refund, the notification, the envelope and its signature |
| `https://www.asiapay.iq/en/asiapay-php-samplecode.zip`, `…/asiapay-java-samplecode.zip`, `…/asiapay-nodejs-samplecode.zip` | How `sign` is made, the paths, the amounts |
| `https://www.asiapay.iq/en/AsiaPay-Online-Merchant-Laravel.zip`, `…/AsiaPay-Online-Merchant-Plugin-WooCommerce (V4.0).zip` | Two decimals in a request, `redirect_url` as a plain address, the life of a token |
| `https://wayl.io/docs` | Checkout, states, the check of a webhook, refunds |
| `https://api.thewayl.com/openapi.v1.json` (v1.0.0) | Every field and limit of the links, the refunds and the check of a key |
| `https://wayl.io/products/checkout` | Which ways its page may show |

**Not read:** `AsiaPay-Online-Merchant-Java.zip` did not open as an archive. The Python, .NET, WordPress and Vue samples were not opened. `https://api.thewayl.com/reference` answers with an empty frame, so its file above was read in its place. No contract, dashboard or letter of either company was seen. The AsiaPay of `asiapay.com` in Hong Kong is another company and nothing was taken from it.

## Accounts

| Gateway | Field | Needed | What it is |
|---|---|---|---|
| AsiaPay | `merchant_code`, `app_id` | yes | Kept as details. `merchant_code` is the merchant of the account |
| | `app_key`, `app_secret`, `private_key` | yes | Secrets. The last one signs requests and checks notifications |
| | `base_url` | for a live account | The address AsiaPay gives with the contract: https, under `asiapay.iq`, not the host for trying. A test account always uses the published one |
| Wayl | `api_key` | yes | Sent as `X-WAYL-AUTHENTICATION` |
| | `webhook_secret` | yes | Chosen by the shop, 10 to 255 characters |

The check in the panel makes nothing. AsiaPay: a token is asked for, which proves the app key and its secret. Wayl: `verify-auth-key`, which proves the key and not whether it is for trying or for real money.

## How money is written

25,000 dinars are `25000.00` at AsiaPay and `25000` at Wayl. Nothing is multiplied. AsiaPay answers with three decimals (`25000.000`), and the two are compared as decimals. An amount finer than two decimals at AsiaPay, or with any fraction at Wayl, is refused before a call with the reason `amount_not_exact`; under 1,000 Wayl is not offered. Nothing is rounded.

## AsiaPay

- **Start**: a token, then `preOrder` with the attempt as `merch_order_id` (32 letters and figures). The customer is sent only to https at the very host and port the account is called at.
- **Settled** only by `queryOrder`: `PAY_SUCCESS`, our order, the amount, the currency. It is the one state that is documented. Every other word leaves the payment undecided and is written down. The page was read again on 2027-01-01 for a declined payment: it names no word for one, so a decline is not guessed.
- **A notification** is believed where `sign` is a JWT under the private key, its content names the same order, and nothing in the body contradicts it. Then the order is asked about. Nothing in it is money.
- **Undecided**: no call that closes a page is documented, so an open page holds every other gateway back for its half hour, and the customer is led back to the same page. An order whose answer was lost holds them back until it is known or a person decides.
- **A refund** names no amount, so the whole goes back or nothing. `refund_request_no` is the number of the refund itself. Only `REFUND_SUCCESS` is given back. No question about a refund is documented: one whose answer was lost is never sent again and waits for a person.

## Wayl

- **Start**: `POST /api/v1/links` with `env` said outright, the attempt as `referenceId`, and one line whose amount is the total. The engine gives the final amount of the order, so discounts, delivery and tax are in it once. No product, stock, name, phone or address is sent. The page is opened only at `https://checkout.thewayl.com`.
- **States**, read from `GET /api/v1/links/{referenceId}`. Wayl lists them and explains none:

| Wayl | Here |
|---|---|
| Created, Pending | Waiting |
| Processing | Not paid, and every other payment of the order is held back |
| Complete | Collected, once |
| Delivered | The same collection where `completedAt` is set, else a person looks |
| Returned | A person looks. After a collection it changes nothing |
| Cancelled, Rejected | Ended. With `completedAt` set a person looks |
| Any other word, 404, no answer | Not known |

- **Two fields**: the gateway is `wayl`. What the customer really used is kept as `wayl_paid_with`, empty until Wayl says it. For the three names Wayl spells in its interface (QiCard, FIB, ZainCash) `paid_way` and `paid_programme` are kept beside it, which the settlements read (#368). FIB, FastPay or Qi inside Wayl stay Wayl's in payment, settlement and refund.
- **Going over to another gateway**: the link is ended first (`invalidate`) and read again. Where it was paid in the meantime it settles; where it could not be ended nothing else opens.
- **A notification** is believed by `x-wayl-signature-256` over the raw body, and then the link is read.
- **A refund**: what Wayl already has for the payment is listed first. Our number stands in the reason, so one that arrived is found and not asked for twice; one made on Wayl's own site counts against what is left. `Requested` waits, `Refunded` is given back. `refundMethod` and `accountNumber` are never sent: the money goes back the way Wayl took it.
- **Ways that cannot be hidden**: nothing that limits the page was found, and none was made up. The customer sees one choice, «الدفع عبر ويل», without the marks of the ways inside. The panel tells the manager. A payment that asks for a card or one wallet alone through Wayl is refused (`method`), and a placing that names such a way cannot be published. The engine cannot know that a shop forbids a way it never placed: there the manager leaves Wayl off, as the panel says.

## Decisions, all reversible

1. An open AsiaPay page holds other gateways back. Kashier's does not. The price is that a customer whose payment failed there waits up to half an hour to choose another way; the gain is that one order is not paid twice. To change it: drop `shown` in `AsiaPayConnector::opened()`, or shorten `page_minutes` in `config/asiapay.php`.
2. Wayl's `Processing` counts as `AUTHORISED`, which settles nothing and holds everything else back.
3. A reason a person writes for a refund is not sent to either company: it may name the customer.
4. A 404 of Wayl is "not known" and not "never made", because its meaning is not documented.
5. The token of AsiaPay is asked for each time and kept nowhere.

## What the contracts must answer

**AsiaPay** (its contacts stand on the page for integration)
1. The address for real payments.
2. Every word of `order_status`, `trade_status` and `refund_status`, and the error codes.
3. How a notification is signed and with which key, what it is answered with, and how often it is repeated. What "integration credentials" are beside the private key.
4. Whether an order can be closed, a part refunded, and a refund asked about.
5. The signs and length of `merch_order_id` and `refund_request_no`, and whether the same one is taken twice.
6. Whether a fraction of a dinar is taken, and the least and greatest amount.
7. `redirect_url`: a plain address, or `callbackUrl=` before it as one sample has it.

**Wayl**
1. Whether an account can be limited to some ways, by whom, and how it is proved.
2. What each state means, above all Processing, Delivered and Returned, and what an expired link says.
3. Whether a key belongs to one environment, and how a link tells which one it is in.
4. What 404 and the other refusals look like, how often a webhook is repeated, and what its `id` is.
5. Whether several parts of one payment can be refunded, and how long `Requested` lasts.
6. The names that stand in `paymentMethod`.

## Next, and the first step

Ask both companies the questions above and for a test account. Then, for whoever goes on: open a **test** account in the panel, press the check, pay one order of 25,000 and compare the first notification of AsiaPay with `AsiaPaySignature::holds()`, which is the part that rests on the least. Only after that is either one "verified on the provider's test account".
