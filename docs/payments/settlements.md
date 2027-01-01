# Settlements: what the customer paid, what the provider owes, what arrived

Part of [PROGRAM.md](PROGRAM.md). Branch `claude/pay-settlements`. Nothing here moves money, books an entry or asks a customer for anything.

## Where it stands

| | |
|---|---|
| Built | accounts with dated rules and tariffs, one record for each payment, refund and dispute, lines tied to payments, shares of transfers, differences for two people, the running costs, seven pages, facts for Odoo. For Egypt: charges by way and lender, the shop's share of instalments, claims on payments, the report |
| Bound | to the engine, whose payments and refunds are read every hour, and to the general import, whose tables are read and never written to |
| Proved | with invented data on SQLite, MariaDB 10.11 and MySQL 8.0: on the real engine with a provider that does not exist, on a fake of the import (`StatementsInMemory`), and on the real import in a throwaway merge with `claude/odoo-channels` at `818f35b6d`. No provider, bank or Odoo was asked |
| Off | both switches, for every shop |
| Waits | for `claude/odoo-channels` to join this base. Until then there are no statements, every payment waits for its evidence, and five tests of `TheStatementsOfTheImportAreReadTest` are skipped |

## First step for whoever goes on

1. When `claude/odoo-channels` is on the base, run `TheStatementsOfTheImportAreReadTest`. Its five skipped tests run by themselves then.
2. Replace the number field "source of its statements" on the page of the rules with a choice of the sources of the import, and link a statement to its page there.
3. The engine stores `way` and `programme` of an attempt now, and the payments and the report read them. Each connector with a page of many ways has to keep `paid_way` and `paid_programme` (see Iraq below).
4. Get one real export from Kashier, Fawry and Paymob (see below) and compare its columns with the template `gateway_statement` of the import.
5. Disputes: the engine keeps none yet. `MoneyOfPayments::takenAway()` takes one as soon as it does; `MoneyOfTheEngine` is where to read it.

## The two switches (`PolicyRegistry`)

- `settlements_of_gateways_are_kept`: off, there is no record, no page and no line in the menu.
- `fees_of_payments_come_from_their_settlement`: off, the fee in the running costs comes from the contract of the gateway, as before. It does nothing while the first is off.

`payments:settlements` runs every hour at minute 47 and does nothing while they are off. It writes down what the engine collected and gave back, lays the statements beside it, and finds what is late. The engine does not call this part, so no customer waits for it.

## How it works

`payment_settlement_profiles` and `_tariffs` are the rules of an account from a day. Once approved they are never changed: new terms are new rules, and a payment keeps the ones it was taken under. `_items` holds one row for a payment, a refund or a dispute, with the currency of the order, of the payment, of the settlement and of the books apart, and the source and day of each rate. `_ties` says which line of a statement speaks of which payment, `_shares` how much of a transfer was for one payment, `_differences` what does not agree.

- **Which rules hold:** market, then currency, company, channel, then the general ones. Of two alike, the later start.
- **A rate belongs to its day.** The shop keeps the rate of now only, so it values a payment of today or of the night before. An older one in another currency waits for the provider to say the amount.
- **Only an approved statement counts.** The import asks a person to approve it; until then it is not read here.
- **Unknown is not nought.** A tariff nobody wrote gives no expected amount, and the page says so. A fee on a refund comes back only where the rules say it does.
- **A line is tied by a reference, never by an amount.** Two references that lead to two payments tie neither.
- **Once only.** A line has one tie in force. The same movement in another statement is seen and not counted until two people say that it is a second movement. Two alike within one statement are two.
- **A transfer counts when the bank shows it.** If less arrives than was announced, the shortage stays on the transfer, because whose part it was is not known.
- **Held money** is neither a fee nor lost, and its release is no sale.
- **A difference** is explained by one person and agreed to by another. Nothing is booked to close it. Two that cancel out are both shown. If its figures change after that, a new one opens.
- **The fee in the costs** has one place for each order: the estimate, and then the real fee in its stead. The tax on a fee is left out of it. Closed days are left alone.

## Ways, lenders and instalments

Written for [egypt.md](egypt.md), and good for every market. No rate is written by us: a charge nobody entered gives no expected amount.

- **A charge may hold for one way of paying, one bank, lender or network of outlets, and one origin of card.** The lender goes before the way, the way before the origin. If a payment does not say its lender and a charge for one exists, the page says that it is unsure.
- **The shop's share of an instalment plan** is a charge of its own (`instalments`) beside the fee, each with its tax. Where no share is written, a fee written for that way or lender is the whole price. The general fee alone is not taken for it: then the cost is not known.
- **What the credit costs the customer** is between the customer and the lender. It is no charge here, and no figure of it is kept.
- **The customer's instalments at the lender are no payments to the shop.** A payment is written from the engine only. A line of a statement that names no payment of ours is a difference, and a transfer is no income.
- **A refund** has its own charge by way and lender. Whether the first fee and the share come back is said for each of them.

## Iraq

The same tables carry the six gateways of [iraq.md](iraq.md); nothing was added for them.

- **Dinars.** The books keep three places. A provider states whole dinars, so an expected fee of 378.750 stands beside a stated 379 and the 0.250 is shown. It is an open difference until the rules of the account name an amount up to which a difference is rounding, in the currency of the settlement. Nothing is rounded to fit.
- **A bank inside the page of another provider.** The money of Wayl stays Wayl's: account, gateway, rules and statement are those of the attempt. Which way the customer took there is `way` and `programme` of the payment. A statement is read beside the payments of its own accounts only, so a line of Wayl that says FIB never reaches a payment at FIB, even under the same number.
- **How a connector says it.** When the customer chose on the provider's page, it keeps `paid_way` (a value of `PaymentMethodKind`) and `paid_programme` (our name, such as `fib`) beside the attempt, in `ProviderAnswer::$keep`, no later than the answer that proves the payment. They go before the way the attempt was begun with. A word that is no name of ours is left out. Until they are there, the page says that a charge for one way may have held.
- **Two real payments of one order**, at one gateway or at two, both stay in the books. The later one is a claim for a person.

Not solved here: the reader of files (`FiguresOfAStatement`) refuses `25,000` in dinars when nothing in the file shows what the comma means, and takes `25.000` for 25 dinars and three places. A provider that writes whole dinars with a point between the thousands would be read a thousand times too small, and every payment would show as a difference.

## Claims: money for a person

`ClaimsOnPayments` opens a difference with somebody who follows it. It is closed by evidence or by two people, and nothing is given back from here.

| Claim | Where it comes from | When it ends |
|---|---|---|
| paid twice | the engine marked both attempts; the later one is the claim | when it went back |
| paid after the order was cancelled, or after its goods were let go | the engine | when it went back, or the engine takes its mark away |
| the gateway refused the refund | a refused refund; the same one tried again is one claim | when a later refund covers it |
| owed to the customer | a person writes it on the page of the payment, for example where a gateway gives back the whole payment only | when two people agree, or the whole payment went back |

## The report

By shop, company, merchant account, gateway, way, lender or month, each currency by itself: attempts, payments and orders apart, what waits for an answer, collected, refunded, fees with their tax, received by the bank, still to arrive, held, and how many do not agree. Each line leads to its payments and each payment to its order, attempt, statement, transfer and entry. It shows nothing of a customer.
A fee is the provider's own figure where a statement gives it, and the expected one elsewhere. Attempts by way or lender are not shown until the engine stores them.

## Statements of Kashier, Fawry and Paymob

Read on 2027-01-01 in their public documents. Nothing was asked of a provider. **None of the three publishes the columns of its file**, so none was invented, and no reader of its own was written. A file goes through the template `gateway_statement` of the import, where a person matches the columns and sees a preview.

| Provider | Documented | Not documented |
|---|---|---|
| Kashier | [settlement](https://developers.kashier.io/docs/accept-payments/settlement): an Excel file at `GET /v3/payment/settlement/windows/batches/export`; windows and batches as JSON, with `totalOriginalAmount`, `totalFees`, `totalVat`, `totalSettlementAmount`; an order says `isSettled`, `settlementWindowId`, `settlementBatchId`. Windows are in live mode only | the columns of the file; whether a fee comes back with a refund; the shop's share of instalments |
| FawryPay | [status V2](https://developers.fawrystaging.com/fawrypay/checkingPaymentStatus/getPaymentStatusV2): `paymentAmount`, `orderAmount`, `fawryFees`, `installmentInterestAmount` (paid by the customer) | any settlement file or interface. `fawryFees` is not said to be the merchant's commission, so it is not used as one |
| Paymob | [reports](https://developers.paymob.com/paymob-docs/payments-and-features/core-features/transaction-inquiry-and-reports): a CSV of transactions or transfers; the inquiry names `accept_fees_cents_int`, `vat_cents_int`, `settlement_amount_cents_int`, `is_settled` | the columns of the file, and what those fields mean: the samples are nought or empty |

A batch of Kashier holds totals and not payments, so it cannot be tied to a payment without the file. Reading it belongs to the connector of Kashier (`claude/pay-kashier`). There `merchantOrderId` is the number of our attempt and the provider's number is `orderId`, so a line that names a `TX-` number nobody told us before is still tied by ours.

## One bank line, once

Proposed to the channels of Odoo on 2027-01-01, to stand in the same words in `docs/odoo/channels.md`. What it says of them is how their code works at `818f35b6d`:

1. The bank lines and their uses are theirs alone: `channel_bank_lines` and `channel_bank_uses`. This part reads the uses and never writes, claims or releases one.
2. A line of the bank is used for a transfer in one place, `BankBook::payout()`. What of it is used there is free for nothing else, here or there.
3. A transfer of a gateway is a row of `channel_payouts`, as any other. `payment_settlement_shares` parts it among its payments and is no second use of the line.
4. The arrival at the bank is declared once, by them, as `channel.payout_received`. No event of this part books it.
5. They give `gateway_settlements` to the matching centre, one for each statement; this part gives `gateway_payments`, one for each payment.

## Who sees what

`payments_approve_settlements` decides; it, `payments_see_accounts` or `payments_export` opens the pages. An employee kept to some markets sees the payments and differences of those only. What a whole account comes to, and rules for every market, are for those who are kept to none. Approving rules and closing days ask for the password again.

## For Odoo

`SettlementOfPaymentEvents` names the movements; none of them creates a document here. `PaymentsToMatch` gives the kind `gateway_payments` with the sides `shop`, `gateway` and `bank`, one event for each payment. The import gives `gateway_settlements`, one for each statement. The two do not replace each other.
The real fee reaches Odoo by way of the running costs, once. When Odoo is away the hourly look goes on and the fee is entered once it is back. When Odoo entered it and its answer was lost, a person looks and nothing is sent again (`TheFeeIsInTheBooksOnceThoughOdooWasDownTest`).

"Odoo has it" says that an entry is linked to the payment. Whether its figures agree is said by the matching centre.

## Figures worked out by hand (tests)

- 100 SAR shown as 97 AED with fee 3, and 10 KWD shown as 119 AED with fee 4: 94 and 115, so 209. One transfer of 209 is used once; 207 leaves 2 open.
- 1,000 collected, 100 given back, 30 fees, 50 held: 820. 810 leaves 10 open, and the 50 stand apart.
- 1,000 by a bank's instalments, fee 2% and 1, share 6%, tax a tenth (all invented): fee 81, of it 60 for the share, tax 8.10, so 910.90.
- One settlement with InstaPay, a code and a lender, and a card missing from it: 391.20 arrived and 293.30 stated. Read again nothing is added; with the missing payment everything agrees.

## What it does not do

- A statement that was taken back leaves the last real fee in the running costs until a new one comes: that ledger does not go back from a real cost to an estimate.
- Payments that were not taken by the new engine have no record here.
- Money given back by hand gets no record: the engine does not say whether that was on the provider's own site or in another way. If it was there, the line in the statement belongs to no known refund and is shown as a difference for a person.
- Ziina tells `settled` and `fee_amount` with a payment, but not in which currency the fee is counted, nor whether `settled` is before or after it. They are not used as figures.
- There is no file to download.

## Pictures (invented data)

[The list](pictures/settlements-index.webp) · [one payment](pictures/settlements-show.webp) · [differences](pictures/settlements-differences.webp) · [an account](pictures/settlements-account.webp) · [its rules](pictures/settlements-profile.webp) · [the report by way of paying](pictures/settlements-report.webp) · [a payment by instalments](pictures/settlements-instalments.webp) · [rules with a lender](pictures/settlements-rules-of-a-lender.webp)

## For the owner, not guessed

1. Is the tax on a fee recovered, or a cost? It is left out of the costs until somebody says.
2. On which day is a fee booked: of the payment, of the statement or of the transfer?
3. To which account does the difference of exchange go?
4. Is the shop's share of instalments booked with the fees of the gateway or to an account of its own? Until somebody says, it is part of the fee.
5. One real settlement export each from Kashier, Fawry and Paymob.

## Lines proposed for the lists kept by hand

None was edited here. These guards stay red until somebody who keeps the list agrees.

`docs/gcc/table-ownership.json`, section `tables`:

| Table | `scope` | `by` | `why` |
|---|---|---|---|
| `payment_settlement_profiles` | derived | `merchant_account_id -> payment_gateway_accounts` | The rules of one merchant account from a day; an empty market holds for all of its markets |
| `payment_settlement_tariffs` | derived | `profile_id -> payment_settlement_profiles` | What the provider charges under those rules |
| `payment_settlement_items` | storefront | `market` | One payment, refund or dispute, in the shop it was started in |
| `payment_settlement_ties` | derived | `item_id -> payment_settlement_items` | Which line of a statement speaks of which payment |
| `payment_settlement_shares` | derived | `item_id -> payment_settlement_items` | How much of a transfer was for one payment |
| `payment_settlement_differences` | derived | `merchant_account_id -> payment_gateway_accounts` | What does not agree, and who explained and agreed |

| Guard | Line | Reason |
|---|---|---|
| `ACompanyIsWrittenFromItsCountryTest`, READS_ONLY | `Settlements/OdooOfAPayment.php`, `Settlements/Odoo/PaymentsToMatch.php` | they hand on the company frozen with the attempt and write none |
| `PersonalColumns` | `payment_settlement_differences.reason`, `payment_settlement_profiles.branch` | a code of a list, and a branch of the company |
| `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest` and `tests/Fixtures/storefront-key-stored-readings.php` | `DifferencesFound` STORED, `ofProfile` 1; `Panel/ChoicesOfSettlements` STORED, `accounts` 2; `Panel/SettlementsInSight` STOREFRONT | the shop of an account, and the shops an employee may see |
| `StaffJobInventoryTest`, `EveryScheduledCommandDeclaresItsMarketTest`, `EveryScheduledTaskDeclaresItsMarketTest`, `TheClockRunsEachTaskAtItsHourTest` | `payments:settlements`, EVERY_MARKET_AT_ONCE, `47 * * * *` | reads the payments of all markets in one pass, each by the rules of its own account |
| `CiEveryTestDirectoryRunsOnARealEngineTest`, `CiStrictModeCoverageIsDeclaredTest`, `gate-chunks.txt` | `tests/Feature/PaymentEngine` | one line for all parts of payments |
| `PolicyRegistryLegalSeparationTest` | the two switches, group `finance` | off by default |
| `EveryColumnAddedToOurOwnTablesRollsBackTest`, REACHES_OUR_OWN_TABLES | `2027_08_07_100100_tell_the_lender_and_its_share_in_a_settlement` | adds `programme` and `expected_share` to two tables of this part; its way back is tested in `TheTablesAreAddedAndTakenBackTest` |
| `NoWordIsAskedForInASpellingNoTranslatorWroteTest`, `CALLS_WHOSE_KEY_IS_BUILT_AT_RUNTIME` | the count this part adds, which the test prints | the key is made of the value of a closed list (`Settlements/Enums`), and every value has its text in all seven languages |
