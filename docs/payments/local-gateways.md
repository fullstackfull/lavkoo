# Paymob in Egypt, Paymera and MTN Cash in Syria

Branch `claude/pay-local-gateways`, from `claude/payments-base`. Nothing here is switched on, and nothing was verified on an account of a provider: **there are no keys here, so every "works" below means "on the simulator"**.

## Where it stands

**Done**: the three connectors run through the payment engine from the choice of the account to the answer, with their simulators, the page of the MTN code, the words in seven languages, and the switch "whole amounts only" of the Paymera that stood before. Paymob settles by itself. Paymera and MTN Cash are started and read, and **the money they collect waits for a person**, for the reason under "Next", point 1.

**Next**
1. The engine settles only what the provider told with amount **and currency**, and a connector may not fill in a currency from our side. Neither Paymera nor MTN Cash is known to name one. Either their answers turn out to carry a currency (a test account shows it), or the engine learns to take the currency recorded for the terminal as proof. Until one of the two, every payment accepted there is "amount not told" on the list of payments to look at.
2. The door for notifications, `payments.notify`, comes from the part "Gateways". Until then no `notification_url` is sent to Paymob, and a payment is found by the customer who comes back and by `payments:follow-up`.
3. Refunds against an attempt are not in the engine yet. `refund()` and `readRefund()` of Paymob wait for it.
4. One test payment with each provider, in the order of [What waits for a test account](#what-waits-for-a-test-account).

**First step for whoever goes on**: `php vendor/bin/phpunit tests/Feature/PaymentEngine/LocalGateways`, then point 1. `TheJourneysOfEgyptAndSyriaTest` shows all three from start to end, and `tests/Feature/Concurrency/LocalGatewaysConcurrencyTest` several at once, which needs MariaDB or MySQL.

**To open one in a market**, which is for the owner alone: an account of the company with the fields below (`region` for Paymob), checked; an assignment to the market in its currency; the gateway moved to the new way in that market and offered there. While a market was not moved, Paymob, Paymera and MTN Cash run there exactly as before.

| Part | Where |
|---|---|
| Connectors | `app/Services/Payments/Local/{Paymob,Paymera,MtnCash}` |
| What the three share: one call and its answer, the check that an attempt and an account belong together | `app/Services/Payments/Local` |
| The page of the MTN code | `app/Http/Controllers/Payment_Methods/MtnCashCodeController.php`, `routes/admin/payments/local-gateways.php` |
| Simulators | `tests/Support/Payments/Simulated{Paymob,Paymera,MtnCash}.php`. The one of Paymob follows its documentation; the other two follow the integration that stood before, because no description by those providers was found |

**Files the carrying script leaves out: none.** No file here names a shop, a company or an account. That a market is Egypt or Syria is the setup of Lavkoo, which is in `docs/payments/markets.md`. A connector is offered to nobody until an account is assigned to a market in the panel.

## Paymob

One account has one **region**, and the region is the only thing that says which host is called. An attempt keeps the region it was started in, so a payment of Egypt and one of Saudi Arabia are made, asked about and given back at the same moment, each at its own host, whatever the shop's settings say in between. The Paymob that stood before, which the Saudi shop uses, was not changed.

| Region | Host the server calls | Page the customer pays on |
|---|---|---|
| `egypt` | `accept.paymob.com` | `eg.checkout.paymob.com` |
| `saudi_arabia` | `ksa.paymob.com` | `ksa.paymob.com/unifiedcheckout/`, as today |
| `uae` | `uae.paymob.com` | see `PaymobRegion` |
| `oman` | `oman.paymob.com` | see `PaymobRegion`; rials are not offered, because how Paymob counts thousandths was not found |

### Fields, and where the owner gets them

| Field | In the dashboard of Paymob | |
|---|---|---|
| `region` | the country the account was opened in | required |
| `public_key`, `secret_key`, `api_key` | Settings → Developers → API Keys. Test and live have keys of their own, and a key begins with the letters of its country | required |
| `hmac` | the HMAC secret of the same account. The documentation read does not say on which page it is | required |
| `integration_id` | Settings → Payment Integrations, the number for cards | required |
| `integration_id_wallet`, `integration_id_apple_pay`, `integration_id_google_pay` | the same page | only the ways that are offered |

### Addresses

Both are sent with each payment, the first as soon as the engine has one: `notification_url` is the notification address of the engine for this account and `redirection_url` its return address. They need not be written into the dashboard, as far as the documentation says; whether one written there goes before is to be seen on a test account.

### What is refused before a payment starts

An unknown region, keys of another region or of the other environment, a missing key, no integration number, an amount with more than two decimals, a customer without a name, e-mail or telephone. Paymob's answer names the currency and the environment of each integration number; where one does not fit, the customer is not sent to pay.

### How an answer is read

- `success` with `is_auth` and nothing captured is an **authorisation**, not a collection.
- A notification is believed only with the signature of its account, and even then it says only where to look: Paymob does not sign our reference, so the state is read from Paymob.
- The number of a transaction is kept with the attempt only when it took the money. A declined try, or the hold before a capture, has a number of its own, and the payment may still be made after it.
- A lost answer is looked for under our reference and nothing is created again.
- 125.50 EGP is 12550. Each line is sent as one piece at the price of all its pieces, then the tax, then delivery and other charges. A discount is taken off the goods by their share, to the last piastre.
- A refund has no key at Paymob that makes a repeat harmless. One whose answer was lost is unknown and **must not be sent again** before a person has looked.

### The documentation, read on 2026-12-31

All under `https://developers.paymob.com/paymob-docs`; in brackets the day each page says it was changed.

| Read | What was taken from it |
|---|---|
| Overview (2026-08-03) | the hosts of Egypt, Oman, Saudi Arabia and the Emirates |
| Create intention (2026-10-15) | the fields, the sum of the lines, `special_reference`, the two addresses, the answer |
| Unified Checkout redirection (2026-07-22) | the page the customer is sent to |
| HMAC of a transaction (2026-06-01), of a card token (2026-11-16) | which fields are signed, in which order |
| Transaction inquiry, refund, void and capture (2026-06-28) | by number and by our reference, with a token made from the API key; 400 for more than is left |
| Credentials (2026-07-21) | where keys and numbers are |
| `github.com/PaymobAccept/API-Postman-Collections` at `19968f0` (2026-09-15) | the same calls as examples |

**Not found**: an API for settlements (the dashboard gives a CSV of at most one month), what an inquiry answers when it finds nothing, on which page the HMAC secret is, whether `notification_url` goes before the one in the dashboard, whether a line may be below zero, whether `quantity` multiplies, whether a transaction number is unique across regions.

## Paymera

| Field | What it is | |
|---|---|---|
| `terminal_id`, `token` | Paymera gives them with the contract | required |
| `username` | for a terminal opened without a secret key | one of the two |
| `secret_key`, `platform` | where Paymera gave a secret key, and the platform name that goes with it | one of the two |
| `terminal_currency` | must be `SYP` | required |
| `terminal_unit` | `whole`, once a test payment of 1500 was shown by Paymera as 1500 pounds | required |
| `unit_proof` | the number of that payment at Paymera | required |

**Addresses**: `callbackURL` and `triggerURL` are both the return address of the engine, sent with each payment. Paymera signs nothing, so what it calls there is only a reason to ask it.

- Without the currency, the unit and its proof nothing is sent, and the reason is named.
- Only whole pounds are taken. 12.75 is refused and another way is offered; nothing is rounded.
- `A` collected, `P` waiting, `F` failed, `C` cancelled. It is asked by the number Paymera gave, at the terminal of the attempt.
- Accepted at another figure or terminal, or with neither a number nor an amount, goes to a person.
- Paymera has no inquiry by our reference. Where the answer to the creation is lost the payment stays unknown, and a person looks for the attempt's number in the notes at Paymera.
- Money is given back by hand.

**The Paymera that stood before** has a new setting, "Amounts sent to Paymera". Off, as it is everywhere, an amount is rounded as before. With "Whole amounts only", one with a fraction is not sent and the customer is led back to choose another way. A payment that was sent before the switch is still read at the figure it was sent with.

## MTN Cash

| Field | What it is | |
|---|---|---|
| `terminal_id`, `serial` | MTN gives them with the contract | the serial is optional |
| `api_url` | the address of the service, one for testing and one for real | required, `https` |
| `private_key` | the key the terminal was activated with | required |
| `currency_fractional` | `Currency.Fractional` as MTN answers the activation | required; nothing is assumed |

**Addresses**: MTN sends no notification and nobody back. The customer writes the number of the wallet and the code on `/payment/mtn-cash-code/{payment}` of the shop and is then led to the return address of the engine.

- It is its own gateway with its own account; Paymera's switch does not open it.
- The number of the invoice comes from the attempt, so two presses are one invoice. It is looked for before it is made.
- A wrong code and one that is too old are told in words and fail nothing. A lost answer to the code is read from the invoice.
- The attempt keeps how many coins made a pound when it started, and is read with that after the terminal was set up anew.
- The telephone number and the code are in no log and are not kept with the attempt. The number of the wallet is in the session of the customer until the code is written.
- Money is given back by hand.

## What waits for a test account

There are no test accounts yet, so this is for the day they come. Use a copy of the shop that no customer sees, with the keys for testing alone. Go down the list and **stop at the first answer that is not as written**: write down what came, without keys, telephone numbers or codes, and change nothing by hand. What a step proves is written into this file with its day.

### Paymob in Egypt

| | Do | The answer must look like this |
|---|---|---|
| 1 | Write the keys and the region into the account, and press "check". Nothing is made by this | It passes and names the merchant number of the Egyptian account. Another number: these are the keys of somebody else |
| 2 | Start a payment of 125.50 EGP and close the page without paying | The page of `eg.checkout.paymob.com` opens, shows 125.50 and only the ways whose numbers were written. The attempt is "waiting" |
| 3 | Ask about that payment (`payments:follow-up`) | Still "waiting" or "unknown", never "paid". Write down what Paymob answers where nobody paid: its documentation does not say |
| 4 | Pay it with the test card of Paymob's own page for testing, and come back | "Paid", 12550 in the events of the attempt, EGP, environment `test` |
| 5 | Start another, pay, and close the browser before it comes back | "Paid" by the notification alone. If nothing comes, see whether the address in the dashboard of Paymob goes before the one sent with the payment |
| 6 | Pay a third with a card that is declined, then with a good one on the same page | "Failed", then "paid" with the number of the second try |
| 7 | Give 25.50 of a paid one back, in the dashboard until the engine gives money back | The payment stays "paid". The inquiry names 2550 as given back |
| 8 | The same as 4 with the number for wallets | As in 4 |

### Paymera in Syria

| | Do | The answer must look like this |
|---|---|---|
| 1 | Press "check" | It says that the fields are complete and that Paymera was **not** asked. Nothing more can be known without a payment |
| 2 | Ask Paymera in writing: which currency this terminal takes, whether 1500 means 1500 pounds, and whether its answer about a payment names amount and currency | An answer in writing. Without it, do not go on |
| 3 | Only then write the currency and the unit into the account, and as proof the letter. Start a payment of 1500 and do not pay | The page of `egate-t.paymera.cc` shows **1500**, not 15 and not 150000. Any other figure: clear the unit, and stop |
| 4 | Ask about it (`payments:follow-up`) | `P`, which is "waiting" |
| 5 | Pay it on the test page and come back | `A`. It is "for a person to look at", with "amount not told", until point 1 of "Next" is settled. Write down the **names** of all fields in `Data`, not what stands in them |
| 6 | Write the number of that payment as `unit_proof` in place of the letter | |
| 7 | Start one of 12.75 | It is not offered, and Paymera is asked nothing |
| 8 | Start one and cancel it on Paymera's page | `C` or `F`, and another way can be chosen |

### MTN Cash in Syria

| | Do | The answer must look like this |
|---|---|---|
| 1 | Write the fields and press "check". It asks about an invoice nobody has and makes nothing | MTN answers with an `Errno` of its own. No answer: the address, the terminal or the key is wrong |
| 2 | Compare `currency_fractional` with `Currency.Fractional` in MTN's answer to the activation | The same figure. Nobody guesses it |
| 3 | Start a payment of the smallest amount MTN takes, and write no number | One invoice at MTN, at that amount in pounds. Press "pay" twice: still one |
| 4 | Ask for a code and write a wrong one | "The code is not right", and the invoice still waits |
| 5 | Wait until the code is too old, write it, then ask for a new one | "The code is too old", then a new code. Write down how long one lives |
| 6 | Write the right code | The invoice is paid once, at the same amount. In the shop it is "for a person to look at" until point 1 of "Next" is settled |
| 7 | Let one invoice run out | After fifteen minutes the payment is over and another can be started |

### When all three are through

Only then one real payment of the smallest amount each, by somebody of the shop, looked up at the provider and given back there. That, and opening a market, is for the owner alone.

## What the other shop has

Read only: `fullstackfull/web_pharmacy_98`, `main` at `89cd1ec6db840c8cea4fa89ba726bf3e0c9ae073` (2027-01-01). No account, key, number, data or setting of a country was copied.

| Source there | Here | Taken or left, and why |
|---|---|---|
| `PaymeraController`, `MtnCashPaymentController`, `MtnCashTerminal`, `MtnCashTransaction`, `PaymentGatewayTrait`, `PaymentGatewayCatalog`, `TerminalCurrency`, `GatewaysThatCanBeAsked`, `routes/web/routes.php`, `PaymobController`, `PaymobTransactionInquiry`, `_mtn-terminal.blade.php`, `docs/integrations/paymera.md` | the same paths | nothing to take: they were byte for byte the same |
| `PaymeraCallbackTest`, `PaymeraTakesOnlyTheCurrencyOfItsTerminalTest`, `TheCheckoutChoosesTheCurrencyThePaymeraTerminalTakesTest`, `AnMtnCashInvoiceSettlesThePaymentItWasMadeForTest`, `BuildsATerminalOfMtn` | the same paths | the same |
| `payment-methods/mtn-cash/payment.blade.php` | the same path | left: it differs in one line, the font of that shop |
| migration `2026_08_10_800030_seed_paymera_payment_gateway_setting.php` | none | left: it writes an empty row that is off, and Lavkoo offers a gateway nobody has set up without one |
| `docs/audit/paymera-gateway-integration.md` | none | left: a report about that shop |
| `PaymeraGatewayTest`, `PaymeraPaymentFlowTest`, `PaymentGatewayCheckTest`, `GatewayReadinessTest` | none | left: they test that shop's own setup; the same ground is covered by the tests above and by those of this part |

**Its ways to pay in Syria**

| Way | What it is |
|---|---|
| Paymera | a connection |
| MTN Cash | a connection |
| Offline payment methods | by hand: rows written in the panel, which are not in the repository, so which ones it has cannot be said from here |
| Cash on delivery | by hand |
| Wallet of the shop | inside the shop, no provider |
| Syriatel Cash, Sham Cash and others | not there, not even as a name |

## Decisions, each of which can be taken back

1. Connectors stand beside the controllers that stood before, which keep serving what they serve today.
2. Paymob is not started for a customer without an e-mail address. None is made up. The owner confirmed on 2027-01-01 that the address is required in Egypt; the checkout asks for it in the parts "Markets" and "Doors".
3. Where there is both delivery and a discount, Paymob is shown them as one line, because the reader of the basket gives no separate figures.
4. An inquiry that Paymob answers with 404 is "unknown" and not "never paid".
5. Saudi Arabia keeps the page it is sent to today.
6. Paymera and MTN Cash are given no currency in what they answer, although their accounts take one alone. Money that waits for a person is the safer of the two mistakes.
