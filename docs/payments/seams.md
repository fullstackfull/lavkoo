# Where the parts meet

One subject has one owner. What two parts built about the same thing, and how it was made one. Every point has a test that failed before the repair.

## 1. Units kept while a customer pays

The store keeps them in `checkout_holds`, and Odoo in `odoo_stock_holds` where several shops sell from one shelf. Both name the payment in `attempt_id`, and both end together. `UnitsHeldWhilePaying` is the only door: whoever keeps, shortens or lets go of units there does it at Odoo as well.

- Another basket of the same customer does not take the units of their open code, neither here nor at Odoo. It has to find units of its own.
- Another way to pay for the same basket takes the units over when the code is ended, and keeps them for its own minutes.
- An order takes the units kept for its own payment, found by `orders.transaction_ref`. Where nothing was kept for that payment, it takes what its customer held, as before.
- A payment that failed may be tried again at once for the last units: what Odoo still keeps of it is given back before it is asked again.

Tests: `tests/Feature/Odoo/StockAndOrders/CentralHoldTest.php`.

## 2. A refund has one name

`RefundsOfTheEngine` (in the documents of Odoo) reads `payment_attempt_refunds` and gives each the name it has in the shop: the refund of the desk (`refund`), the cancellation (`cancellation`), or its own (`gateway_refund`) where neither was decided. `GivenBack` writes the name the engine is asked by and reads it back, so the desk, the engine, the settlement and Odoo cannot name one refund differently.

| State in the engine | Told as money that left |
|---|---|
| given back | once, the day it was heard |
| finished by hand | waits: nothing says which way it went, so no journal is guessed |
| asked, waiting, not known | waits, also where the desk wrote it down already |
| refused, left for a person | no |

- The settlement asks for the entry in Odoo under that same name. Before, it asked under one that nobody writes.
- A refund on the page of a payment is noted for Odoo the moment it is known, and by the hourly look.
- The settlement itself still reads only what went through the provider; money given back by hand is matched when a line of a statement names it.

## 3. Words with two meanings

The parts had given one key two meanings, and joined, the later one stood on both pages: a merchant account that was not carried over said ":account is switched off.", and the page of a purchase request said "Current and recent work" above its lines. Each meaning has its own key now.

## 4. One owner for each kind of statement

| Statement of | Kept in | Its fees become costs by | Its payout meets the bank by |
|---|---|---|---|
| a payment gateway | the import of `channel_statements`, settled in `payment_settlement_*` | the settlement, under `SettlementSwitches::COSTS` | `channel_bank_uses.payout_id` |
| a marketplace | `channel_statements` | its interface, or `ChannelMoney::COSTS`, or a draft bill, one of the three | `channel_bank_uses.payout_id` |
| a shipping company | `carrier_statements` on the page of its account | the statement itself (`CostsOfACarrier`), for an account that books costs | `channel_bank_uses.carrier_cash_movement_id` |
| a courier without a connection | `courier_cash_statements` | nothing | the amount written on its sheet |

- **The bank stands once**, in `channel_bank_lines`. While `bank_lines_are_laid_beside_payouts` is on, which line a transfer of a shipping company was is said on the page of the bank, and the book of the company reads it from there. Typing it by hand on the company's page is refused then. Where no bank is read it is typed by hand, as before.
- A line is used once, whatever it paid. Taking a use back, or the bank undoing its line, opens the transfer again.
- A source of a shipping company is no longer offered among the statements of channels. One that stands makes no bill and is offered for no tie, whatever switches are on.
- The matching kind `carrier_settlements` reads the transfers of the companies' own statements and the lines of the bank.
- The older book of couriers leaves out the parcels of an account whose statements are taken on its own page, and refuses a sheet that names one. What it had counted before stays.
- `CarrierStatementChanged` has no listener and needs none: costs are booked in the same step, and the matching and the bank read the statement where it stands.

Tests: `ATransferOfACarrierIsOneLineOfTheBankTest`, `ThePagesOfRunningTest`, `SettlementsAndOdooTest`, `SettlementPagesTest`.
