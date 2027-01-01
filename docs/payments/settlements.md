# Settlements: what the customer paid, what the provider owes, what arrived

Part of [PROGRAM.md](PROGRAM.md). Branch `claude/pay-settlements`. Nothing here moves money, books an entry or asks a customer for anything.

## Where it stands

| | |
|---|---|
| Built | accounts with dated rules and tariffs, one record for each payment, refund and dispute, lines tied to payments, shares of transfers, differences for two people, the running costs, six pages, facts for Odoo |
| Proved | on a small fake of the import (`tests/Support/PaymentSettlements/StatementsInMemory.php`), on SQLite, MariaDB 10.11 and MySQL 8.0. No provider, bank or Odoo was asked |
| Off | both switches, for every shop |
| Waits | for the engine (`claude/pay-engine`) to tell it of payments, and for the import (`claude/odoo-channels`) to give it statements |

## First step for whoever goes on

1. Implement `Contracts\ProviderStatements` on the tables of the general import and bind it in `SettlementsServiceProvider` in place of `NoStatementsYet`. There is one import and one store of lines: nothing is read from a file here. Then prove the renamed file, the overlapping days and the second source on the real tables, as `ALineIsCountedOnceTest` does on the fake.
2. Have the engine call `MoneyOfPayments::taken()` when a payment is captured and `takenAway()` for a refund or dispute, and freeze `SettlementProfiles::inForce()` with the attempt.
3. Replace the number field "source of its statements" on the page of the rules with a choice, once the sources have a page.

## The two switches (`PolicyRegistry`)

- `settlements_of_gateways_are_kept`: off, there is no record, no page and no line in the menu.
- `fees_of_payments_come_from_their_settlement`: off, the fee in the running costs comes from the contract of the gateway, as before. It does nothing while the first is off.

`payments:settlements` runs every hour at minute 47 and does nothing while they are off.

## How it works

`payment_settlement_profiles` and `_tariffs` are the rules of an account from a day. Once approved they are never changed: new terms are new rules, and a payment keeps the ones it was taken under. `_items` holds one row for a payment, a refund or a dispute, with the currency of the order, of the payment, of the settlement and of the books apart, and the source and day of each rate. `_ties` says which line of a statement speaks of which payment, `_shares` how much of a transfer was for one payment, `_differences` what does not agree.

- **Which rules hold:** market, then currency, company, channel, then the general ones. Of two alike, the later start.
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
"Odoo has it" says that an entry is linked to the payment. Whether its figures agree is said by the matching centre.

## Figures worked out by hand (tests)

- 100 SAR shown as 97 AED with fee 3, and 10 KWD shown as 119 AED with fee 4: 94 and 115, so 209. One transfer of 209 is used once; 207 leaves 2 open.
- 1,000 collected, 100 given back, 30 fees, 50 held: 820. 810 leaves 10 open, and the 50 stand apart.

## What it does not do

- A statement that was taken back leaves the last real fee in the running costs until a new one comes: that ledger does not go back from a real cost to an estimate.
- Payments that were not taken by the new engine have no record here.
- There is no file to download.

## Pictures (invented data)

[The list](pictures/settlements-index.webp) · [one payment](pictures/settlements-show.webp) · [differences](pictures/settlements-differences.webp) · [an account](pictures/settlements-account.webp) · [its rules](pictures/settlements-profile.webp)

## For the owner, not guessed

1. Is the tax on a fee recovered, or a cost? It is left out of the costs until somebody says.
2. On which day is a fee booked: of the payment, of the statement or of the transfer?
3. To which account does the difference of exchange go?
