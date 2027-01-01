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

The parts had given one key two meanings, and joined, the later one stood on both pages: a merchant account that was not carried over said ":account is switched off.". Each meaning has its own key now.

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

## 5. Every table with an amount has an answer for Odoo

`docs/odoo/financial-events.md` is written from what the parts declare. Thirty-one tables had come with the new parts and nobody had answered for them, and two more could not be seen at all: the engine keeps an amount as it was written, so the guard, which looked for numbers, passed over `payment_attempts` and `payment_attempt_refunds`. It reads amounts in words now.

What is tied to an event that stands:

| New record | Event |
|---|---|
| an attempt of the engine | `payment.authorised`, `payment.captured`; money without an order is `payment.without_an_order` |
| a refund of the engine | the refund it carries out: `refund.through_the_gateway`, `refund.by_the_desk`, `refund.after_a_cancellation` |
| a capture of a later payment | `payment.pay_later_captured` |
| a difference of a settlement, a fee, held money, a share of a transfer | `gateway_settlement.*`, now with company, currency, days and what takes it back |
| cash a carrier holds | `carrier.cash_collected`: compared, books nothing, because the order was paid by `payment.cash_on_delivery` |
| cash a carrier paid over | `carrier.cash_handed_over`, from the transfer and from the sheet of a courier alike |
| a fee of a parcel | `expense.cost_of_an_order`, told by the running costs and by nobody else |
| a wholesale price of a line | `invoice.order_sale`: the price stands in the line of the order |

What reaches no stream, and why:

| Record | Reason |
|---|---|
| offers of several sellers on one card, wholesale prices and groups | a price that is offered. What was charged stands in the order |
| what is suggested to buy (`purchase_terms`, `sales_paces`, `empty_shelves`) | advice. It becomes `purchase.order` when a person orders |
| what a provider says of its instalments, its tariff, the limits of an account or a road | terms. What they came to stands in the payment |
| the prices of the units in a parcel | for the papers of the parcel. The sale stands in the order |
| items of a comparison | each compares records that have events of their own |

A statement of a carrier could also be read in three places: at its desk, in the file desk of the carriers without a connection, and in the sheet of the companies goods are entrusted to. Only the desk books a fee or counts cash. Where an account has `takes_statements` on, the other two turn its statement away and say where it is read; with the switch off, which is how it stands everywhere, they work as before.

## 6. One basket, one price on every paper

`OneBasketHasOnePriceOnEveryPaperTest` takes one basket through the whole road: goods at the price of a group, goods of the shop and of a seller, two rates of tax, an invitation and a delivery that is free over an amount. The seller, the units, the price and the tax are asked of the basket of the payment, of the orders, of the units in a parcel, of the invoice and the sale for Odoo, and of the question about the tax.

They did not agree. Four readers each had their own way to lay the discount of an order on its lines:

| Reader | What it did |
|---|---|
| the invoice for Odoo | took a delivery that was free off the goods, and read a percentage of a cashier as an amount |
| the sale for Odoo | took an invitation off after the tax, while the basket takes it off before |
| the question about the tax | took the shares of a refund, which weigh each line with its tax; with two rates no line had the price of the invoice, and the invoice waited for good |
| the running costs | read a percentage of a cashier as an amount |

`DiscountsOfAnOrder` is the one place now, and it does what the basket does: coupon, invitation and the discount of a cashier lie on the goods in the shares of their cost after their own discount; a free delivery lies on the delivery. The question about the tax takes its amounts from the lines of the invoice, to the last unit.

Not changed: what a refund of one line of several rates offers is still weighed with the tax, as it was before these parts. The value a parcel names for its goods is the price before the discounts of the whole order; its cash and its total are those of the order.

## 7. One second person, in one set of words

The rights of the three panels are one already: paying, shipping and Odoo all ask `StaffModuleAccess` and `StaffCountryScope`, and each only names its own rights. What a second person is was written in several places, and they differed.

There are two kinds, and each has one home:

| Kind | Home | Who uses it |
|---|---|---|
| A switch or a key that the shop may want two people for | `SecondApprover`, by the switches of the platform's policy; the request lies in the inbox | shipping, Odoo and, from now on, paying |
| A paper that one person writes and another approves, always | `AnotherPerson` | sellers of a market, papers of collecting, proved countries, instalment papers, rules of a settlement, differences of a settlement, money a gateway told of that fitted no payment |

- **Switches of paying.** With `second_approver_for_integration_switches` on, publishing the settings of the gateways or of the instalments, moving a gateway or taking it back, and switching the new pages wait for a second person, as they do in shipping and Odoo. A draft is seen only by the one who wrote it, so what it changes travels with the request. The words typed on the page are the reason. Another draft needs another approval. Off, nothing changes.
- **Papers.** The papers of sellers and of collecting ask for the second person themselves, whatever calls them, decide once and hold the row while they do. A paper that nobody is known to have written is approved by nobody. Where nobody else holds the right, the page of the collecting papers lets the writer approve alone, as it did, and the log says `approved_alone`.
- **The audit log.** Every approval of a paper names `written_by` and `approved_by`. The papers of sellers wrote no line before and write three now: `payments.seller_paper_written`, `_approved` and `_taken_back`.

Kept as they are: the requests of matching with Odoo and of the commissions of creators (`ApprovalEngine`, several approvers), and the expenses, whose rules name roles and amounts.
