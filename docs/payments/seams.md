# Where the parts meet

One subject has one owner. What two parts built about the same thing, and how it was made one. Every point has a test that failed before the repair.

## 1. Units kept while a customer pays

The store keeps them in `checkout_holds`, and Odoo in `odoo_stock_holds` where several shops sell from one shelf. Both name the payment in `attempt_id`, and both end together. `UnitsHeldWhilePaying` is the only door: whoever keeps, shortens or lets go of units there does it at Odoo as well.

- Another basket of the same customer does not take the units of their open code, neither here nor at Odoo. It has to find units of its own.
- Another way to pay for the same basket takes the units over when the code is ended, and keeps them for its own minutes.
- An order takes the units kept for its own payment, found by `orders.transaction_ref`. Where nothing was kept for that payment, it takes what its customer held, as before.
- A payment that failed may be tried again at once for the last units: what Odoo still keeps of it is given back before it is asked again.

Tests: `tests/Feature/Odoo/StockAndOrders/CentralHoldTest.php`.
