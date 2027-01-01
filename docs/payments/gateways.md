# The gateways that stood before

Every gateway the shops had before the one engine: what each can really do, whose account it is called as, and where the notifications of the connectors come in. Nothing here was checked with a provider: no account of one exists in this work. **Nothing is switched on in production.**

## Where it stands

| Piece | State |
|---|---|
| MyFatoorah, Paymob, Tabby and Tamara with an account of a company | stood before |
| Stripe, PayPal, Paystack, Flutterwave, RazorPay, PayTabs, SSLCommerz, bKash, Paytm, LiqPay, MercadoPago, senangPay: start, return, notification and question as the account of the payment | built, tested with made-up providers |
| The page of company accounts asks for the keys of the chosen gateway | built, tested |
| A description of every gateway (`GatewaysThatStood`), with its own fields and what it cannot do | built, tested; the words were not read by a person who speaks them |
| One door for the notifications of every connector, and hearing again | built, tested on the engine with the made-up provider of `tests/Support/Payments` |
| Notices of refunds | built, tested on the engine: the refund they name is read at its provider |
| Refunds at the provider for the twelve | stopped because none of them has a refund written, and the abilities of each account have to be read in its contract first |
| Paymera and MTN Cash with several accounts | through the connectors of the part "Local gateways"; their older controllers stay on the one set of keys |
| The 23 add-ons and CinetPay | described only. Their code is in none of the seven shops |
| The engine choosing among the accounts of these gateways, in a market a person moves | built, tested with every one of the thirteen that have an address of their own |
| The same for Tabby and Tamara | stopped: the engine's router starts a gateway without a connector only where `PaymentGatewayCatalog::startRoutes()` has its address, and pay-later has its own way in. `MovesAGateway::plan()` does not ask that yet, so moving one of them would take it off the page until it is taken back. Asked of the part "Engine" |

**Next:** when Tabby and Tamara have an address the engine can send a customer to, add them to `AGatewayThatStoodIsGovernedByTheEngineTest`.

**First step for whoever goes on:** `vendor/bin/phpunit tests/Feature/PaymentEngine/Gateways`, then `php scripts/payments/gateway_table.php --check`.

## What each gateway can do

Made by a script out of the files of each shop, never by hand. An ability is written where the file and the line that prove it are found in that very checkout (`scripts/payments/gateway_proofs.php`). "Accounts of companies" also needs the gateway on the list of `config/gcc.php`.

- **connected**: the engine reaches the provider through a connector. **addon**: it runs on a controller of its own; where "start" is empty, there is an address and the code behind it was never in the shop, so it starts nothing. **name_only**: a name in a list. **manual** and **internal**: no provider.
- **"…, connector"** is the same provider reached by the engine through a connector of another part. What it can do is the list it declares, which is the list the engine asks it by. The row without that word is the controller that stood before, and it goes on serving what it serves.
- No gateway here gives a statement through its code. Statement files of any gateway are read by `GatewayStatementCheck`, which stood before.
- "Found by our reference" means that a payment whose answer was lost can be looked for.
- `myfatoorah` and `my_fatoorah` are older spellings of `fatoorah`, and keep answering.

Shops are written together where their rows are the same. The first group is the branch of this part; the others are as they stood on the day in the table of drift below.

<!-- table: php scripts/payments/gateway_table.php -->

**lavkoo**

| Gateway | Standing | starts | asked | found by our reference | writes to us | captures | cancels | gives back | a part of it | refund asked | connection tested | accounts of companies | Named in |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| `bkash` | addon | yes | yes |  |  |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `fatoorah` | addon | yes | yes |  | yes |  |  | yes | yes |  | yes | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `flutterwave` | addon | yes | yes | yes |  |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `liqpay` | addon | yes | yes | yes | yes |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `mercadopago` | addon | yes | yes | yes |  |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `mtn_cash` | addon | yes | yes |  |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `paymera` | addon | yes | yes |  |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `paymob_accept` | addon | yes | yes | yes |  |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `paypal` | addon | yes | yes |  |  |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `paystack` | addon | yes | yes | yes |  |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `paytabs` | addon | yes | yes |  | yes |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `paytm` | addon | yes | yes | yes |  |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `razor_pay` | addon | yes | yes |  |  |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `senang_pay` | addon | yes |  |  | yes |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `ssl_commerz` | addon | yes | yes | yes |  |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `stripe` | addon | yes | yes |  |  |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `tabby` | name_only | yes | yes | yes | yes | yes | yes | yes | yes | yes |  | yes | accounts |
| `tamara` | name_only | yes | yes | yes | yes | yes | yes | yes | yes | yes |  | yes | accounts |
| `amazon_pay` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `cashfree` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `ccavenue` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `esewa` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `foloosi` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `hubtel` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `hyper_pay` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `instamojo` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `iyzi_pay` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `maxicash` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `mercadopago_pix` | addon |  |  |  |  |  |  |  |  |  |  |  | start address |
| `momo` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `moncash` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `payfast` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `phonepe` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `pvit` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `sixcash` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `swish` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `tap` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `thawani` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `viva_wallet` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `worldpay` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `xendit` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `cinetpay` | name_only |  |  |  |  |  |  |  |  |  |  |  | currencies written down |
| `asiapay, connector` | connected | yes | yes | yes | yes |  |  | yes |  |  | yes | yes | the engine |
| `deema, connector` | connected | yes | yes | yes | yes |  |  | yes | yes |  | yes | yes | the engine |
| `fawrypay, connector` | connected | yes | yes | yes | yes |  |  | yes | yes |  | yes | yes | the engine |
| `fastpay, connector` | connected | yes | yes | yes | yes |  |  | yes | yes | yes | yes | yes | the engine |
| `fib, connector` | connected | yes | yes |  | yes |  |  | yes |  | yes | yes | yes | the engine |
| `madfu, connector` | connected | yes | yes | yes |  |  |  |  |  |  | yes | yes | the engine |
| `kashier, connector` | connected | yes | yes | yes | yes |  |  | yes | yes | yes | yes | yes | the engine |
| `mtn_cash, connector` | connected | yes | yes | yes |  |  |  |  |  |  | yes | yes | the engine |
| `paymera, connector` | connected | yes | yes |  |  |  |  |  |  |  |  | yes | the engine |
| `paymob_accept, connector` | connected | yes | yes | yes | yes |  |  | yes | yes | yes | yes | yes | the engine |
| `qi_card, connector` | connected | yes | yes | yes | yes |  | yes | yes | yes |  | yes | yes | the engine |
| `tabby, connector` | connected | yes | yes | yes | yes | yes | yes |  |  |  | yes | yes | the engine |
| `taly, connector` | connected | yes |  |  | yes |  |  | yes | yes |  | yes | yes | the engine |
| `tamara, connector` | connected | yes | yes | yes | yes | yes | yes |  |  |  | yes | yes | the engine |
| `wayl, connector` | connected | yes | yes | yes | yes |  |  | yes | yes | yes | yes | yes | the engine |
| `zaincash, connector` | connected | yes | yes |  | yes |  |  | yes | yes | yes | yes | yes | the engine |
| `ziina, connector` | connected | yes | yes |  | yes |  |  | yes | yes | yes | yes | yes | the engine |
| `cash_on_delivery` | manual |  |  |  |  |  |  |  |  |  |  |  |  |
| `offline_payment` | manual |  |  |  |  |  |  |  |  |  |  |  |  |
| `wallet` | internal |  |  |  |  |  |  |  |  |  |  |  |  |

**iraq, syria, cartsyria, daralarous, kwit, juvilab**

| Gateway | Standing | starts | asked | found by our reference | writes to us | captures | cancels | gives back | a part of it | refund asked | connection tested | accounts of companies | Named in |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| `bkash` | addon | yes | yes |  |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `fatoorah` | addon | yes | yes |  | yes |  |  | yes | yes |  | yes | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `flutterwave` | addon | yes | yes | yes |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `liqpay` | addon | yes | yes | yes | yes |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `mercadopago` | addon | yes | yes | yes |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `mtn_cash` | addon | yes | yes |  |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `paymera` | addon | yes | yes |  |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `paymob_accept` | addon | yes | yes | yes |  |  |  |  |  |  |  | yes | start address, offered by default, form in the panel, currencies written down, accounts |
| `paypal` | addon | yes | yes |  |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `paystack` | addon | yes | yes | yes |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `paytabs` | addon | yes | yes |  | yes |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `paytm` | addon | yes | yes | yes |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `razor_pay` | addon | yes | yes |  |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `senang_pay` | addon | yes |  |  | yes |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `ssl_commerz` | addon | yes | yes | yes |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `stripe` | addon | yes | yes |  |  |  |  |  |  |  |  |  | start address, offered by default, form in the panel, currencies written down |
| `tabby` | name_only | yes | yes | yes | yes | yes | yes | yes | yes | yes |  | yes | accounts |
| `tamara` | name_only | yes | yes | yes | yes | yes | yes | yes | yes | yes |  | yes | accounts |
| `amazon_pay` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `cashfree` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `ccavenue` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `esewa` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `foloosi` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `hubtel` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `hyper_pay` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `instamojo` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `iyzi_pay` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `maxicash` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `mercadopago_pix` | addon |  |  |  |  |  |  |  |  |  |  |  | start address |
| `momo` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `moncash` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `payfast` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `phonepe` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `pvit` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `sixcash` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `swish` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `tap` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `thawani` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `viva_wallet` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `worldpay` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `xendit` | addon |  |  |  |  |  |  |  |  |  |  |  | start address, form in the panel, currencies written down |
| `cinetpay` | name_only |  |  |  |  |  |  |  |  |  |  |  | currencies written down |
| `cash_on_delivery` | manual |  |  |  |  |  |  |  |  |  |  |  |  |
| `offline_payment` | manual |  |  |  |  |  |  |  |  |  |  |  |  |
| `wallet` | internal |  |  |  |  |  |  |  |  |  |  |  |  |

<!-- end of the table -->

To write it again, with checkouts of the other shops at hand:

```
php scripts/payments/gateway_table.php --shop=<name>=<checkout> [--shop=...] --write
```

## The account of a payment

A payment is stamped with its account when it starts, and is that account's to the last question. `TakesTheAccountOfAPayment` gives a controller the account of the payment in its hand, for one payment at a time. Where the account cannot be opened (deleted, or a key is missing) nothing is sent: the settings of the shop and the account of another company are never the second choice. A payment without a stamp runs on the settings of the shop, as it always did.

While accounts of companies are off, which is how every shop is shipped, no gateway is called differently.

**Known limit, stood before:** when accounts are switched off again while stamped payments are open, `EnsureGatewayTakesThisPayment` answers 404 for those payments.

## The door of notifications

`POST /api/payments/notifications/{gateway}/{token}`; the token is the one of the account (`webhook_path_token`).

1. The token names the account, and the account's own secret is the only one that is tried.
2. The connector vouches for the delivery over the body as it came, and says what it is about.
3. What was said is kept in `payment_notices`: references, state, amount and currency. Never the body, a header, the provider's own words or anything of a customer.
4. The engine looks for the payment among those of this account alone, asks the provider, and settles by its answer and not by the delivery (`AsksTheProvider::hearANotice`). A provider that cannot be asked is believed by its signed word.
5. What came too early waits. `payments:follow-up`, which the clock runs every ten minutes, tries a notice again after a quarter of an hour, 200 times at most; then it is `given_up`, for a person. `payments:hear-notices-again --now` does it at once. An answer that was cut off is asked for again by the same run, as every open payment is.

Every refusal is the same 401. The older addresses, `/api/payments/account/{token}/webhook` (MyFatoorah), `/api/myfatoorah/webhook` and `/api/payments/bnpl/{provider}/notification`, stay as they are.

## What a customer is shown, and what the server takes

| Surface | Where the list comes from |
|---|---|
| Payment page of the website, footer | `MethodsThisMarketCanCollectWith` |
| Customer's app | `storefront_payment_methods` of `/api/v1/config`, which asks the same service; the older `payment_methods` where a shop has no markets |
| Wallet and the pages of an order on the website | every gateway that is on. **Not asked what the market can collect with.** The server refuses what it cannot take, so a customer may be shown a gateway and then be refused |
| Seller's app | starts no payment; it shows names only |

The third line belongs to the part "Doors" (`UserWalletController`, `UserProfileController`). `WhatIsShownIsWhatIsTakenTest` names the two files and lets no third one in.

## Where the shops have drifted

`php scripts/payments/compare_checkouts.php <one> <another> --same=lavkoo,aura [--lines]` compares the payment code of two shops by content, and answers 1 where they differ. Each of the six was compared with `claude/payments-base` at `2a114c685`.

Apart from what is new on that branch and what is only colour or logo, all six differ in one thing that matters:

- **`config/myfatoorah.php`: MyFatoorah's second lock ships open.** In Lavkoo `MYFATOORAH_ENABLED` and `MYFATOORAH_SCHEDULE_ENABLED` are off unless the server sets them; in the six they are on, and the file says so on purpose. The switch in the panel is still needed. Carrying Lavkoo's file over would close MyFatoorah in a shop that relies on it.

And the pharmacy shop has a migration of its own, `2026_08_10_800030`, that writes the row of Paymera, off and empty. The Syrian shop differs by one empty line in its routes and by nothing else.

## Decisions, each can be taken back

- The twelve kept their controllers. They are handed the account of the payment instead of being written again as connectors: what settles an order today stays one piece of code.
- MyFatoorah does not claim "refund asked": its question of a refund cannot tell a refusal from a wait. It does not claim "found by our reference" either.
- A detail that is not a secret, such as the address of a provider's host, is asked only of the gateways that use it.
- The door has no switch of its own. A connector that declares notifications and an account with a token and a secret are needed, and a shop has no such account as shipped.
- A refund is read by the same door, among the refunds of the account alone. One made on the provider's own site is none of ours: it waits, is given up and is left for a person.
- A MyFatoorah account that serves several shops is called at the host of its own country, whichever shop the payment is of; the currency is that of the payment's shop.
- A gateway with a connector is described by it alone. The names an account may hold a field under are in `GatewayAccountSecrets`, secrets in `NAMES` and the rest in `DETAILS`, and a test compares both with the fields of every connector. The region of an account is a column and no field.
- Notices are heard again by the run that follows payments, and not by a clock entry of their own, so its switch in the panel holds for both.
- The same notice delivered again asks the provider again. It costs one question and can never miss a state.
- A notification that waits is answered 200: the shop has kept it and needs no second delivery. So is an authentic one about a payment this account does not have.
