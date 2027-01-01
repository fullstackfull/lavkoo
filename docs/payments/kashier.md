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
- **What is shown** (`ShownToPay`) is kept with the attempt by the engine, so the same QR or code is shown when a page is opened again, and whoever asks for the same way again is sent to the first.
- **From the QR to the request and back**, or to another gateway: the engine asks `KashierConnector::end()` before anything else opens. It sends `CANCEL` for InstaPay and reads the order again. While the collection is still open nothing new is begun; if it was paid in the meantime, it settles and nothing new is begun. A request to a wallet, a Basata code and a link have no published way to be ended, so they hold every other way back until their own end or a person ends them.
- **Told before it is chosen.** A Basata code is named in `nobodyEnds`, so the shop can say first that it stays open until its own end. The source is `/docs/direct-api/kiosk-payments`: it makes a code with an `expireAt` and publishes no operation that ends one. It does not say in words that none exists, so the contract is asked. A request to a wallet has no published way either, but is not named there: whether a wallet gets a request or the page is known only once the customer gives a number, and the page holds nobody.
- **Ending may be asked several times** for one payment. The order is read first, and `CANCEL` is sent only while it is open.
- **Goods kept for a payment.** A Basata code tells when it ends. An InstaPay collection does not: the unit of `validity` is not published, so the connector neither fits it to the time a shop keeps the goods nor tells when it ends. Whoever sets that time for InstaPay makes it no shorter than the validity of the contract; money that comes later goes to a person.
- **A page of Kashier** cannot be ended either, and the engine does not hold another way back for it, because it is paid only by whoever stands on it. It closes by itself after half an hour. Two payments of one order would be raised by the engine for a person.
- **Where a request is sent** comes from `Attempt::$paysFrom`, with the moment the customer agreed, and is forgotten after the start. Without it an InstaPay payment is a QR and a wallet is paid on the page. The phone for a Basata code is the one of whoever pays.
- **An answer that was lost** is asked for and nothing is sent again. A page whose address was lost reached nobody, so the customer may begin again at once; a request to a phone may have arrived, so it stays unknown until an order is found, and then counts as a request the customer holds.
- **A notification** is believed only if its signature covers our reference, the transaction, state, amount and currency. Even then the order is read.
- **A refund** is sent for cards, and for InstaPay as a whole, because only their pages say that they give back; the page on refunds names no way. Money of every other way is given back by hand and written down with its paper until the contract says more. A refund is sent once; Kashier publishes no key that makes a repeated one harmless. One whose answer was lost holds its money until a person looks at the dashboard of Kashier, because the number it would be asked for by was in that answer. A part is refused, and not turned into a whole refund, where no page says that this way gives back a part.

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
| Mobile wallets | request by the server with a number, else page | the same | yes | none published | not said; by hand | not said | wallet-payments | «اختبار محلي» |
| Basata code | server | the same | yes | none published | not said; by hand | not said | kiosk-payments | «اختبار محلي» |
| Bank instalments, by the bank's code | page | no: Kashier publishes no way to ask for plans, so the shop shows no figure | yes | as for a page | not said; by hand | not said | payment-sessions (`bank_installments[qnb]`) | «اختبار محلي» |
| Bank instalments, one plan (`installments.planId`) | would need the card number here | no | no | no | no | no | installment-plans | «غير مدعوم» |
| valU | page | no | yes | as for a page | not said; by hand | not said | payment-sessions (`bnpl[valu]`) | «اختبار محلي» |
| Souhoola, Forsa, Contact, MOGO, TRU, Octo | page | no | after the contract gives the name for the page | as for a page | not said; by hand | not said | installment-plans names them, no page gives their name there | «يتطلب اعتماد التاجر» |
| Aman | page, if the contract gives its name | no | its own steps ask for a code sent by SMS, which the shop never handles | no | at Aman | no | kiosk-payments | «يتطلب اعتماد التاجر» |
| Erada | | | | | | | no official document was found | «غير مدعوم» |
| A link for one order, account, amount and time | page that lasts a day, for the channel `pay_link` | the order's amount | yes | as for a page | as the way it was paid by | the same | payment-sessions | «اختبار محلي» |
| `/v2/payment-link` | | | the address of the link is not in the published answer | `DELETE` is published | | | payment-links | «غير مدعوم» |
| Google Pay | | | | | | | apple-pay: not offered | «غير مدعوم» |
| `cash` | | | records money somebody took by hand and proves nothing | | | | kiosk-payments | «غير مدعوم» |

No plan is taken: the engine asks for one only from a connector that can say whether it still stands, and Kashier publishes no such question. A lender whose name for the page nobody has in writing is refused with `not_sent_lender_name_is_not_known` instead of being shown and hoped for.

A card page also takes Apple Pay and the other way round, and the description says so (`pageOpens`): a shop that closes one of the two cannot publish the other. An open choice (`hosted_page`) is cards alone.

## What the contract has to answer

1. The field of the QR, and whether it is text or a picture.
2. The unit of `validity`, its least and its greatest.
3. The body and the answer of `CANCEL` on a collection nobody paid, until when it works, and what `TRANSACTION_FORCE_CLOSURE` does.
4. Whether InstaPay takes an address for notifications with the request. It is not published, so none is sent and the one written in the dashboard has to be set.
5. Whether wallets, Basata, bank instalments and each lender give money back at all, and whether they and InstaPay give back a part.
6. The name of each lender and bank for the page, and whether their prices can be asked for.
7. Whether an order keeps `CAPTURED` after a part was given back. Its refund answer names `PARTIALLY_REFUNDED`; its list of order states does not.
8. Whether a page, a Basata code or a request to a wallet can be ended before its time, and how long a request to a wallet lasts.

## A line a guard waits for

`tests/Unit/Ci/NoTestReachesALiveProviderTest.php` has to be told what the hosts of `config/kashier.php` are. Its list is kept by hand and is the owner's to change. Proposed for `PROVIDER_ENDPOINTS`:

`'test-api.kashier.io', 'test-fep.kashier.io', 'api.kashier.io', 'fep.kashier.io'`
