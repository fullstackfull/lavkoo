# What of the money is covered, shop by shop

Part of [the shops and Odoo](PROGRAM.md). Every event with its source and its reason is in [financial-events.md](financial-events.md); this page says what is **built** for the customer's side and the dues.

## The seven shops

One engine, built here and carried to the other six by script. Settings differ, code does not.

| Shop (repository) | Home country in its configuration | The documents of this page |
|---|---|---|
| lavkoo | SA | built and tested here, every ability off |
| web_pharmacy_98 | SY | not carried over yet |
| web_iraqcosmatic_98 | IQ | not carried over yet |
| cartsyria_web_98 | SY | not carried over yet |
| adaralarous_web_98 | KW | not carried over yet |
| juilab_web_98 | IT | not carried over yet |
| kwit_web_98 | KW | not carried over yet |

The home countries are those the tax part read ([taxes.md](taxes.md)). The code of the other six was **not read** by this part: whether one has a way of paying, a till or a table of its own is to be checked when the code is carried over, with `php artisan odoo:financial-events` and its guard, which fails for a table with an amount nobody decided on. Which of the ways below a shop has switched on is a setting of its server and is not known here.

## The flows

Direction: **out** is told to Odoo, **both** is told and its state is heard back. Right: a person with the module of operational costs who opened the write for that company. Posting also asks for an approval unless the scope says otherwise.

Tests: **lab** is verified on a test Odoo 17.0, 18.0 and 19.0 (Community, invented data); **sim** is passed on the simulator only.

| The amount a person sees | Event | Service (`app/Services/Odoo/Documents`) | Document | Operation of Odoo | Direction | Test |
|---|---|---|---|---|---|---|
| Total of an order, with discounts, delivery and tax | `invoice.order_sale` | `Invoicing/TellsInvoices` | customer invoice | `account.move` `create`, `action_post` | both | lab |
| The tax of each line | the decision of the tax part | `Invoicing/TaxFromTheDesk` | line of the invoice | `tax_ids`, `fiscal_position_id` | out | sim; 19.0 lab |
| Paid by card or gateway | `payment.captured` | `Payments/TellsPayments` | customer payment | `account.payment` `create`, `action_post`, then `js_assign_outstanding_line` on the invoice | both | lab |
| Paid at the door | `payment.cash_on_delivery` | the same | the same | the same | both | lab |
| Pay later, once captured | `payment.pay_later_captured` | the same | the same | the same | both | sim |
| Paid from the wallet; paid in parts; one payment for several orders | `wallet.spent`, `payment.captured` | the same | the same, one for each payment | the same | both | sim |
| Returned goods, in money | `credit_note.refund` | `Corrections/TellsCreditNotes` | credit note | `account.move` `create` (`out_refund`), `action_post` | both | lab |
| Cancelled after the invoice; made cheaper by an edit | `credit_note.cancellation`, `refund.of_an_edit` | the same, and `Payments/TellsRefunds` | credit note, refund | the same | both | sim |
| Money given back | `refund.by_the_desk`, `refund.into_the_wallet`, `refund.through_the_gateway` | `Payments/TellsRefunds` | payment out | `account.payment` `create`, `action_post`, set against the note | both | lab for cash; sim for the rest |
| Wallet top-up | `wallet.top_up` | `Payments/TellsTopUps` | two payments, in and into the wallet | `account.payment`, set against each other | out | lab |
| A day of the tills | `till.sale` | `Tills/TellsTillDays`, `Tills/TellsTillPayments` | one invoice, one payment for each way | `account.move`, `account.payment` | both | lab |
| Commission of a seller | `seller.commission` | `Dues/TellsDues` | customer invoice to the seller | `account.move` | both | lab |
| Payout of a seller | `seller.payout` | `Dues/TellsPayouts` | payment out | `account.payment` | both | sim |
| Statement of a creator and its payment | `creator.commission`, `creator.paid` | `Dues/TellsDues`, `Dues/TellsPayouts` | supplier bill, payment out | `account.move` (`in_invoice`), `account.payment` | both | lab |
| State, number, open amount | none: it is shown | `Hearing/HearsInvoices`, `Hearing/HearsPayments` | the same documents | read | from Odoo | lab |
| Copy of an invoice | none: it is shown | `Desk/CopyOfAnInvoice` | the paper Odoo printed | read `invoice_pdf_report_file` | from Odoo | sim; the field read by hand on the three releases |
| Both sides beside each other | all of the above | `Matching/OrdersToMatch`, `Matching/TillDaysToMatch` | rows to match | read | from Odoo | sim |

Settlements of marketplaces and gateways, bank, costs, purchases, stock and taxes are in the pages of their own parts.

## Not covered, and why

| Flow | Why | What opens it |
|---|---|---|
| Goods of a seller of the marketplace: the customer's invoice, and what the seller earned (`invoice.sale_of_a_seller`, `seller.earning`, `seller.refund`, `seller.discount_share`) | principal or agent is a matter of contract and policy. Opening `seller_sales` as `principal` makes the invoice; the earnings stay held | question 1 of [documents.md](documents.md) |
| Points (`points.*`) | whether a part of the sale is put off, and its worth | question 2 |
| Bonus on a top-up, referral reward | cost of marketing or discount | question 3 |
| What riders earn, and their withdrawals | wage or service | question 4 |
| Cash a rider hands over (`rider.cash_handed_over`) | decided as a transfer between journals, **not built** | a next piece of work |
| A refund sent back by the gateway that names no request of the desk | **not built**: nothing here ties it to an order for certain | a next piece of work |
| Bank transfer of a customer | a claim until the bank shows it; Odoo matches the bank line | the bank part |
| Wallet credit by hand | the entry does not say why it was given | a person names it |
| Delivery a seller did not pay (`seller.free_delivery_share`), cash a seller keeps | two books disagree, or keep only a total | the owner says which book decides |
| Difference at closing a till | the shop counts no drawer | a count of the drawer |
| Gift cards | the shop sells none | |
| Auctions | the add-on is not in this repository | |
| Bad debts, discounts for early payment, exchange differences | the shop has no event of them. They are made in Odoo by a person; the open amount that changes is heard | |
