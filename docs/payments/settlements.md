# Settlements: what the customer paid, what the provider owes, what arrived

Part of [PROGRAM.md](PROGRAM.md). Branch `claude/pay-settlements`. Nothing here moves money, books an entry or asks a customer for anything.

## Where it stands

| | |
|---|---|
| Built | accounts with dated rules and tariffs, one record for each payment, refund and dispute, lines tied to payments, shares of transfers, differences for two people, the running costs, six pages, facts for Odoo |
| Bound | to the engine, whose payments and refunds are read every hour, and to the general import, whose tables are read and never written to |
| Proved | with invented data on SQLite, MariaDB 10.11 and MySQL 8.0: on the real engine with a provider that does not exist, on a fake of the import (`StatementsInMemory`), and on the real import in a throwaway merge with `claude/odoo-channels` at `46c059bc9`. No provider, bank or Odoo was asked |
| Off | both switches, for every shop |
| Waits | for `claude/odoo-channels` to join this base. Until then there are no statements, every payment waits for its evidence, and four tests of `TheStatementsOfTheImportAreReadTest` are skipped |

## First step for whoever goes on

1. When `claude/odoo-channels` is on the base, run `TheStatementsOfTheImportAreReadTest`. Its four skipped tests run by themselves then.
2. Replace the number field "source of its statements" on the page of the rules with a choice of the sources of the import, and link a statement to its page there.
3. Disputes: the engine keeps none yet. `MoneyOfPayments::takenAway()` takes one as soon as it does; `MoneyOfTheEngine` is where to read it.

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

## Who sees what

`payments_approve_settlements` decides; it, `payments_see_accounts` or `payments_export` opens the pages. An employee kept to some markets sees the payments and differences of those only. What a whole account comes to, and rules for every market, are for those who are kept to none. Approving rules and closing days ask for the password again.

## For Odoo

`SettlementOfPaymentEvents` names the movements; none of them creates a document here. `PaymentsToMatch` gives the kind `gateway_payments` with the sides `shop`, `gateway` and `bank`, one event for each payment. The import gives `gateway_settlements`, one for each statement. The two do not replace each other.
The real fee reaches Odoo by way of the running costs, once. When Odoo is away the hourly look goes on and the fee is entered once it is back. When Odoo entered it and its answer was lost, a person looks and nothing is sent again (`TheFeeIsInTheBooksOnceThoughOdooWasDownTest`).

"Odoo has it" says that an entry is linked to the payment. Whether its figures agree is said by the matching centre.

## Figures worked out by hand (tests)

- 100 SAR shown as 97 AED with fee 3, and 10 KWD shown as 119 AED with fee 4: 94 and 115, so 209. One transfer of 209 is used once; 207 leaves 2 open.
- 1,000 collected, 100 given back, 30 fees, 50 held: 820. 810 leaves 10 open, and the 50 stand apart.

## What it does not do

- A statement that was taken back leaves the last real fee in the running costs until a new one comes: that ledger does not go back from a real cost to an estimate.
- Payments that were not taken by the new engine have no record here.
- Money given back by hand gets no record: the engine does not say whether that was on the provider's own site or in another way. If it was there, the line in the statement belongs to no known refund and is shown as a difference for a person.
- Ziina tells `settled` and `fee_amount` with a payment, but not in which currency the fee is counted, nor whether `settled` is before or after it. They are not used as figures.
- There is no file to download.

## Pictures (invented data)

[The list](pictures/settlements-index.webp) · [one payment](pictures/settlements-show.webp) · [differences](pictures/settlements-differences.webp) · [an account](pictures/settlements-account.webp) · [its rules](pictures/settlements-profile.webp)

## For the owner, not guessed

1. Is the tax on a fee recovered, or a cost? It is left out of the costs until somebody says.
2. On which day is a fee booked: of the payment, of the statement or of the transfer?
3. To which account does the difference of exchange go?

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
| `NoWordIsAskedForInASpellingNoTranslatorWroteTest`, `CALLS_WHOSE_KEY_IS_BUILT_AT_RUNTIME` | the count this part adds, which the test prints | the key is made of the value of a closed list (`Settlements/Enums`), and every value has its text in all seven languages |
