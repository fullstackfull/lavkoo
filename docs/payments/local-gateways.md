# Paymob in Egypt, Paymera and MTN Cash in Syria

Branch `claude/pay-local-gateways`, from `claude/payments-base`. Nothing here is switched on, and nothing was verified on an account of a provider: **there are no keys here, so every "works" below means "on the simulator"**.

## Where it stands

**Done**: the three connectors run through the payment engine from the choice of the account to the answer, with their simulators, the page of the MTN code, the words in seven languages, and the switch "whole amounts only" of the Paymera that stood before. Paymob settles by itself, is told the notification address of each account, and gives back a part or the whole through the refunds of the engine. A terminal of MTN is offered only for what its own coins can make. The gaps of Paymob in Egypt are filled in the connector: see [Paymob in Egypt: what was there and what was missing](#paymob-in-egypt-what-was-there-and-what-was-missing). Paymera and MTN Cash are started and read, and **the money they collect waits for a person**, for the reason under "Next", point 1.

**Next**
1. The engine settles only what the provider told with amount **and currency**, and neither Paymera nor MTN Cash is known to name one. So each payment accepted there is put aside until one person writes what the provider's panel shows and another approves it ([engine.md](engine.md#money-put-aside)). Or the contract of the account says that its one currency is meant where an answer names none: a choice on the sheet of the contract, off at first, offered only where the contract holds exactly one currency, written with the password and, where the shop asks for it, a second person. It counts for payments begun after it. A test account shows whether the answers carry a currency after all.
2. The kiosk stays closed at the first opening of Egypt (decision of 2027-01-01, below). The other ways do not wait for it.
3. One test payment with each provider, in the order of [What waits for a test account](#what-waits-for-a-test-account).

**First step for whoever goes on**: `php vendor/bin/phpunit tests/Feature/PaymentEngine/LocalGateways`, then point 1. `TheJourneysOfEgyptAndSyriaTest` shows all three from start to end, and `tests/Feature/Concurrency/LocalGatewaysConcurrencyTest` several at once, which needs MariaDB or MySQL.

**To open one in a market**, which is for the owner alone: an account of the company with the fields below (`region` for Paymob), checked; an assignment to the market in its currency; the gateway moved to the new way in that market and offered there. While a market was not moved, Paymob, Paymera and MTN Cash run there exactly as before.

| Part | Where |
|---|---|
| Connectors | `app/Services/Payments/Local/{Paymob,Paymera,MtnCash}` |
| What the three share: one call and its answer, the check that an attempt and an account belong together | `app/Services/Payments/Local` |
| The page of the MTN code | `app/Http/Controllers/Payment_Methods/MtnCashCodeController.php`, `routes/admin/payments/local-gateways.php` |
| Simulators | `tests/Support/Payments/Simulated{Paymob,Paymera,MtnCash}.php`. The one of Paymob follows its documentation; the other two follow the integration that stood before, because no description by those providers was found |

**Files the carrying script leaves out: none.** No file here names a shop, a company or an account. That a market is Egypt or Syria is the setup of Lavkoo, which is in `docs/payments/markets.md`. A connector is offered to nobody until an account is assigned to a market in the panel.

## Paymob in Egypt: what was there and what was missing

Looked at on 2027-01-01 at `101c82692`, before anything was added. `paymob_accept` stays the one identity: no second connector, settings, notification handler or migration. "Built" is always on the simulator. The tests are in `tests/Feature/PaymentEngine/LocalGateways`; where no file is named it is `EveryWayOfPaymobInEgyptTest`.

| Ability | Found | Now | Proof |
|---|---|---|---|
| One region for starting, asking, notifying and refunding; the Saudi payment beside it | complete | unchanged | `APaymobAccountHasOneRegionTest`, now also with both notifications and 1,250.50 pounds |
| Intention, hosted page, `special_reference`, signature, inquiry, refund | complete | unchanged | `APaymentThroughPaymobTest`, `TheJourneysOfEgyptAndSyriaTest` |
| 1,250.50 pounds are 125050 piastres | complete | unchanged | as above |
| The payment that stood before (`PaymobController`, `PaymobTransactionInquiry`): one `integration_id`, one host for all questions | being worked on | its repairs are a request of their own, number 345 | `PaymobSaudiBaselineTest` stays as it is |
| A number for each way | four ways only, all sent together | built: 19 ways, each alone when it was chosen | `test_a_way_that_was_chosen_is_the_only_one_paymob_is_told_of` |
| A number for each currency | missing | built: `EGP 123, USD 456` in one field; a number alone stays valid for all | `test_each_currency_has_a_number_of_its_own_and_an_old_account_needs_none` |
| A number for each account and environment | complete: an account is of one environment | unchanged | `APaymobAccountHasOneRegionTest` |
| The number that was really used | read, not kept | built: kept with the attempt, with the kind of card or wallet; one that was not asked for goes to a person | `test_money_taken_through_a_number_that_was_not_asked_for_waits_for_a_person` |
| Cards, 3-D Secure on Paymob's page | complete | unchanged | `APaymentThroughPaymobTest` |
| Meeza | not named in the pages read | waits for the provider: nothing is said of it | |
| Wallets: Vodafone Cash, Orange Cash, e& money, WE Pay, banks | complete as one choice | the same. Paymob has one number for all, so a single one cannot be offered or hidden, and choosing one is refused | `test_what_cannot_be_kept_as_it_was_chosen_is_not_sent` |
| Apple Pay | a field | built in the shop; **waits for the provider**: approval of the merchant, and its number exists only live | on the simulator |
| Google Pay in Egypt | sent wherever a number was written | not supported: Paymob has it in the Emirates only, and it is sent nowhere else | `test_a_way_that_was_chosen_is_the_only_one_paymob_is_told_of` |
| Kiosk | missing | built: waits, the same page is shown again, no refund through it. Called "Kiosk" until Paymob names the network | `test_a_kiosk_is_waited_for_shown_again_and_gives_nothing_back` |
| The number to pay at the kiosk, in our own page | missing | waits for the provider: no page read says in which field it comes. The customer reads it on Paymob's page | |
| Pay links | missing | built: one way, amount, end and our reference; found by its order; ended; money that came first is told | the three tests of a link |
| valU, Souhoola, Forsa, Aman, Contact, MOGO, TRU, Sympl, KLIVVR, Halan, Mylo | missing | built; part or whole given back | `test_a_part_is_given_back_only_where_the_way_allows_it` |
| Seven, Premium | missing | built; the whole only. A part is refused before Paymob is asked, and never becomes the whole | the same |
| A claim on the order for a part that cannot be given back | missing | built with the engine: refused, nothing sent, written down for a person | `TheWayThatIsOpenedIsTheNumberPaymobIsToldTest` |
| Bank instalments | missing | built; **waits for the provider**: its number exists only live | `test_a_plan_of_a_bank_is_asked_for_again_and_sent_with_the_payment` |
| The affordability widget | missing | what a page gives it is built, always with our number, for seeing or choosing; **the page itself is of "Plans under the price"** | `test_the_widget_names_its_number_and_an_amount_in_piastres_and_no_secret` |
| A plan checked by the server, then `pre_selected_plan` | missing | built | `test_a_plan_nobody_can_confirm_now_is_not_sent` |
| The app | SDK not used | the hosted page serves it. By Paymob's page the Flutter SDK has cards, wallets, Apple Pay, Google Pay, bank instalments, valU, Souhoola, Forsa, Premium6 and Aman, and not the kiosk or the other lenders | |

**Premium and Premium6.** The page of lenders says "Premium", with mobile SDKs; the page of the Flutter SDK says "Premium6". No page says that they are one. Here a lender is its integration number and its name is never sent, so nothing depends on it. Whoever builds the SDK in asks Paymob first.

**Coming back.** The page of the intention says that `redirection_url` works for cards and wallets only. After a kiosk, a lender or a bank plan the customer may not be brought back: the notification and the question settle it, and the shop shows the order as waiting.

### What the other parts call

| Part | What | Why |
|---|---|---|
| Engine, before publishing | `whyNotOpen()` (`SaysWhatItCanOpen`) | refuses a way without a number in this currency, another number than the one on the account, a way Paymob does not have there, and a page that would show a way the shop closed |
| Engine, when a payment is stored | `ways()` (`KnowsItsNumbers`) | the number comes from the account and from no client |
| Engine | `link()` (`MakesPaymentLinks`), ended by `end()` | made by `AsksTheProvider::startAsALink()`. No page of the shop asks for one yet |
| Panel | `CredentialField::isOf($region)` | an account is asked only for the numbers of its region |
| Paying later, plans | `PaymobBankPlans::widget()` and `of()` | amount and number have to reach the widget as numbers, its script is a module, and it is pinned to one version with its fingerprint |

### From the way a shop opens to the number Paymob is told

`TheWayThatIsOpenedIsTheNumberPaymobIsToldTest` walks this through the engine for all 18 ways of Egypt, each beside a payment of Saudi Arabia.

- The number stands on the account. The engine takes it from there when the payment is stored. One written beside a way in the settings of a shop may repeat it; where the two differ, or there is none, the settings cannot be published.
- A plan is asked for again before the start. Gone: the payment ends and the customer chooses again. No answer: nothing is sent and it may be tried again.
- **A kiosk holds the next way back.** No page read says that its number ends or how to end it, so a customer who took one cannot choose another way for the same order until a person ends it. **Decision of 2027-01-01** (the owner left the choice to this part): the kiosk stays closed at the first opening, and no lifetime is assumed. A number taken for dead that is still paid would be a second payment for one order. It is looked at again when one of these is known:
  - on Paymob's test account, a number left unpaid is seen to end, and what the inquiry then answers is written down;
  - or Paymob says in writing how long a number lives.

  The page "Create intention" has a field `expiration` with the example 3600 and no word on its unit, its limits or the kiosk; the page of the kiosk names no lifetime (both read on 2027-01-01). So the field is not sent.

  The connector names the kiosk in `nobodyEnds`, so the customer is told before choosing it. No other way is named: the pages of the wallets, the bank instalments and the lenders do not say that the customer is given something to pay or approve later (read on 2027-01-01). Whether the request on the phone of a wallet stays open is to be seen on the test account.
- Money of a kiosk, and a part through Seven or Premium, is refused before Paymob is asked and can be written down as a claim for a person.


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
| `integration_id_kiosk`, `integration_id_bank_instalments`, and one for each lender, as `integration_id_valu` | the same page | Egypt only, and only what is offered |

A field holds one number, or one for each currency: `EGP 123, USD 456`. If one of them cannot be read, the account starts nothing and "check" says so.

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
| Mobile wallets, kiosk, bank instalments (2026-06-01), BNPLs (2026-06-16), Apple Pay and Google Pay (2026-12-10), read on 2027-01-01 | the regions, what is given back, which numbers exist only live |
| Affordability widget (2026-08-23), read on 2027-01-01 | its options and `pre_selected_plan` |
| Create and cancel QuickLink (2026-09-23, 2026-06-01), read on 2027-01-01 | the form of a link, its answer, ending it |
| Flutter SDK (2026-09-23), read on 2027-01-01 | what it can pay with |
| npm `paymob-widget` 1.0.5 (2026-07-15), read on 2027-01-01 | the address it asks for the plans, `/api/ecommerce/installment-plans/product`, **which the documentation does not name** and may change |
| `github.com/PaymobAccept/API-Postman-Collections` at `19968f0` (2026-09-15) | the same calls as examples |

**Not found**: an API for settlements (the dashboard gives a CSV of at most one month), what an inquiry answers when it finds nothing, on which page the HMAC secret is, whether `notification_url` goes before the one in the dashboard, whether a line may be below zero, whether `quantity` multiplies, whether a transaction number is unique across regions, the network behind the kiosk and the field of its number, the time zone of the end of a link (Egypt's is sent), whether the reference of a link becomes that of its order (it is found by the order), and the form of the answer with the plans from Paymob's own pages.

## Paymera

| Field | What it is | |
|---|---|---|
| `terminal_id`, `token` | Paymera gives them with the contract | required |
| `username` | for a terminal opened without a secret key | one of the two |
| `secret_key`, `platform` | where Paymera gave a secret key, and the platform name that goes with it | one of the two |
| `terminal_currency` | must be `SYP`; without it the account is not opened, not offered, and the panel says why | required |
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
| `currency_fractional` | `Currency.Fractional` as MTN answers the activation | required; nothing is assumed. The units of an attempt are counted in these coins |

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
7. Ways that are paid elsewhere or lent are shown only when they were chosen by name, never beside the card on a page nobody asked them on.
8. A bank is promised only with its plan, because Paymob's page opens with all banks of the number.
9. A link names one way, because the documentation shows one number, and is made in Egypt only.
10. The widget is pinned to version 1.0.5 and not to `latest`: it runs on the pages of the shop.
