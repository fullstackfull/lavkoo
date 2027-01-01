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
