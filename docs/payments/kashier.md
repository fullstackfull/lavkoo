# Kashier and InstaPay

One connector, key `kashier`, one account for each contract, through the engine's own tables. It is opened by nobody: without an account, an assignment and an offer in the panel no shop shows it and no call is made.

Nothing here was tried at Kashier. Every test runs against `tests/Support/Payments/SimulatedKashier.php`, which follows the pages below and says itself what it made up.

## What was read

`https://developers.kashier.io`, all on 2027-01-01, with the file of its interface ("Kashier API v3") that its reference pages carry.

| Page | What was taken from it |
|---|---|
| `/docs/direct-api/hashing` | The hash of an order and its published example |
| `/docs/accept-payments/payment-sessions`, reference `createPaymentSession`, `getPaymentSession` | The page a card, a bank instalment or a lender is paid on |
| `/docs/accept-payments/instapay` | InstaPay: operations, fields, codes |
| `/docs/direct-api/wallet-payments` | Request to a mobile wallet |
| `/docs/direct-api/kiosk-payments` | Basata, Aman, and `cash`, which only records money taken by hand and is not used |
| `/docs/direct-api/installment-plans` | `installments.planId` and the lenders |
| `/docs/accept-payments/order-reconciliation`, reference `searchOrders` | What became of a payment |
| `/docs/accept-payments/refunds`, `/void`, reference `updateOrder` | Money given back |
| `/docs/webhooks`, `/docs/webhooks/payloads` | Signature of a notification and its published example |
| `/docs/accept-payments/apple-pay`, `/meeza`, `/payment-links`, `/docs/get-started/secret-keys`, `/testing` | The rest of the table below |

## An account

| Field | Needed | What it is |
|---|---|---|
| `merchant_id` | yes | MID, the same as the merchant of the account |
| `secret_key` | yes | Sent in `Authorization` as it is. Permissions: Payment sessions write, Transactions read and write |
| `payment_api_key` | yes | Makes the hash of an order, proves a notification |
| `instapay_validity` | for InstaPay | How long a collection lasts. The unit is not published, so the value is the contract's |
| `instapay_qr_at` | for a QR | The path in the answer where the QR stands. It is not published; without it no QR is asked for |
| `lender_names` | for a lender other than valU | `forsa=forsa, mogo=mogo`, as the contract names them for the page |

Test and live are two hosts with keys of their own. A key marked for the other one is refused before a call. The check lists the orders of a reference nobody has, which makes nothing: it proves the secret key, and the first payment proves the MID and the payment key.

## How it works

- **Our reference is the attempt**, and Kashier's order is looked for under it. The search finds parts of a reference, so the whole of it is compared here. Only an order that is `CAPTURED`, of this merchant, amount and currency, is money. That a QR, a request or a code was made is never money, nor is a browser that came back.
- **On the page** (`POST /v3/payment/sessions`): made for this payment, amount and time, and showing only what was chosen. The card and 3-D Secure are Kashier's; no card number, name, address or phone goes through here. A try that was declined does not end the page.
- **By the server** (`POST /v3/orders`): InstaPay, a request to a wallet, a Basata code. No tip and no fee is sent. No PIN and no code sent by SMS is asked for.
- **What is shown** (`ShownToPay`) is kept with the attempt as `shown_as`, `shown_text`, `shown_ends_at`, `shown_programme`, so the same QR or code is shown when a page is opened again.
- **From the QR to the request and back**: the earlier collection is ended first (`CANCEL`) and read again. While it is still open, nothing new is sent; if it was paid in the meantime, it settles and nothing new is sent. This covers Kashier after Kashier. An open QR followed by a payment at another gateway needs the engine.
- **The address of InstaPay** and the number of a wallet are read from `payer_information.pays_from` of the payment: `instapay_address` with `agreed_at`, `wallet_number`. They are not kept with the attempt. Without `agreed_at` no request is sent.
- **An answer that was lost** is asked for and nothing is sent again. A page whose address was lost reached nobody, so the customer may begin again at once; a request to a phone may have arrived, so it stays unknown until an order is found.
- **A notification** is believed only if its signature covers our reference, the transaction, state, amount and currency. Even then the order is read.
- **A refund** is sent once; Kashier publishes no key that makes a repeated one harmless. One whose answer was lost holds its money until a person looks at the dashboard of Kashier, because the number it would be asked for by was in that answer. A part is refused, and not turned into a whole refund, where no page says that this way gives back a part.

## The ways

«اختبار محلي»: tried here against the simulator. «يتطلب اعتماد التاجر»: built and held back until the contract answers. «غير مدعوم»: not sent at all. No row is «Sandbox فعلي»: there was no account to try.

| Way | Channel | Price before paying | Collect | Cancel | Whole refund | Part refund | Source, all 2027-01-01 | State |
|---|---|---|---|---|---|---|---|---|
| Visa, Mastercard | page | the order's amount | yes | no way published for a page; it ends by itself | yes | yes | payment-sessions, refunds | «اختبار محلي» |
| American Express | page | the same | as the account has it | the same | yes | yes | payment-sessions; no page promises it to every account | «يتطلب اعتماد التاجر» |
| Meeza, as a network of `card` | page | the same | yes | the same | yes | yes | meeza | «اختبار محلي» |
| Apple Pay | page | the same | yes; a page for it also takes cards, and the other way round | the same | yes | yes | apple-pay, payment-sessions | «اختبار محلي» |
| InstaPay, QR | server | the same | needs the field of the QR and the validity | `CANCEL`, body not published | yes | no page says so | instapay | «يتطلب اعتماد التاجر» |
| InstaPay, request | server | the same | needs the validity | the same | yes | no page says so | instapay | «يتطلب اعتماد التاجر» |
| Mobile wallets | request by the server with a number, else page | the same | yes | none published | yes, by the shared operation | no page says so | wallet-payments | «اختبار محلي» |
| Basata code | server | the same | yes | none published | yes, by the shared operation | no page says so | kiosk-payments | «اختبار محلي» |
| Bank instalments, by the bank's code | page | no: Kashier publishes no way to ask for plans, so the shop shows no figure | yes | as for a page | yes | no page says so | payment-sessions (`bank_installments[qnb]`) | «اختبار محلي» |
| Bank instalments, one plan (`installments.planId`) | would need the card number here | no | no | no | no | no | installment-plans | «غير مدعوم» |
| valU | page | no | yes | as for a page | yes, by the shared operation | no page says so | payment-sessions (`bnpl[valu]`) | «اختبار محلي» |
| Souhoola, Forsa, Contact, MOGO, TRU, Octo | page | no | after the contract gives the name for the page | as for a page | by the shared operation | no page says so | installment-plans names them, no page gives their name there | «يتطلب اعتماد التاجر» |
| Aman | page, if the contract gives its name | no | its own steps ask for a code sent by SMS, which the shop never handles | no | at Aman | no | kiosk-payments | «يتطلب اعتماد التاجر» |
| Erada | | | | | | | no official document was found | «غير مدعوم» |
| A link for one order, account, amount and time | page that lasts a day, for the channel `pay_link` | the order's amount | yes | as for a page | as the way it was paid by | the same | payment-sessions | «اختبار محلي» |
| `/v2/payment-link` | | | the address of the link is not in the published answer | `DELETE` is published | | | payment-links | «غير مدعوم» |
| Google Pay | | | | | | | apple-pay: not offered | «غير مدعوم» |
| `cash` | | | records money somebody took by hand and proves nothing | | | | kiosk-payments | «غير مدعوم» |

A plan or a lender the page cannot be held to is refused with a word (`not_sent_plan_cannot_be_held_on_the_page`, `not_sent_lender_name_is_not_known`) instead of being shown and hoped for.

## What the contract has to answer

1. The field of the QR, and whether it is text or a picture.
2. The unit of `validity`, its least and its greatest.
3. The body and the answer of `CANCEL` on a collection nobody paid, until when it works, and what `TRANSACTION_FORCE_CLOSURE` does.
4. Whether InstaPay takes an address for notifications with the request. It is not published, so none is sent and the one written in the dashboard has to be set.
5. Whether InstaPay, wallets, Basata, bank instalments and each lender give back a part.
6. The name of each lender and bank for the page, and whether their prices can be asked for.
7. Whether an order keeps `CAPTURED` after a part was given back. Its refund answer names `PARTIALLY_REFUNDED`; its list of order states does not.
8. Whether a page can be ended before its time.

## What the engine has to add

- The chosen way on the attempt. Until it is there, a payment through the engine is a card on the page; the tests put the way in through `KashierWithAChosenWay`.
- Ending what waits before a payment at any gateway begins. `KashierConnector::end()` is ready for it.

## Lines the shared lists need

Not written here, because these lists are shared. They were tried in a copy: with them the tests of `tests/Feature/PaymentEngine/Gateways` pass and nothing else turns red.

- `GatewayAccountSecrets::NAMES`: `'payment_api_key'`
- `GatewayAccountSecrets::DETAILS`: `'instapay_validity', 'instapay_qr_at', 'lender_names'`
- `PaymentGatewayCatalog::ONLY_THROUGH_THE_ENGINE`: `'kashier'`
- `GATEWAYS_PAYMENT_METHODS` in `app/Library/Constant.php`: `['key' => 'kashier', 'value' => 'Kashier']`

Until the first two are there, no account of Kashier is to be opened in the panel.
