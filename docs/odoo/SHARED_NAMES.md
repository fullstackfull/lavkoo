# Names every part uses, so that links and matching meet

Proposed by the parts and agreed here on 2026-12-31. A new name is asked for, then added.

## `LocalRef`

| type | id | line | in Odoo |
|---|---|---|---|
| `product` | `products.id` | `type` of the variant, `variant_key` of a digital one, empty without variants | `product.product`, and with an empty line `product.template` |
| `customer` | `users.id` | | `res.partner` |
| `customer_address` | `shipping_addresses.id` | | `res.partner` |
| `supplier` | `suppliers.id` | | `res.partner` |
| `seller`, `creator` | their own ids | | `res.partner` |
| `order` | `orders.id` | `order_details.id` | `sale.order`, `sale.order.line` |
| `channel_order` | `external_order_mappings.id` | the line there | the sale of a marketplace, also when an internal order was made to ship it: one sale, never two |
| `return` | `return_shipments.id` | | `stock.picking` |
| `refund` | `refund_requests.id` | | the credit note and the money back, each its own model |
| `cancellation` | `orders.id` of the cancelled order | | the same two |
| `gateway_refund` | `payment_attempt_refunds.id` or `myfatoorah_refunds.id` of one that no refund and no cancellation was decided for | | `account.payment` |
| `carrier_transfer` | `carrier_cash_movements.id` of kind `transfer` | the use of a bank line | none: matched with the line of the bank |
| `payment` | the row that recorded the money | | `account.payment` |
| `purchase_order` | `purchase_orders.id`, goods into our own stock | the line | `purchase.order` |
| `direct_order` | `direct_orders.id`, what a supplier sends to the customer | `direct_order_lines.id` | `purchase.order`, `purchase.order.line` |
| `supplier_bill` | `operational_cost_invoices.id`, whose `supplier_bills` row names it by `invoice_id` | `operational_cost_invoice_items.id` | `account.move` |
| `supplier_money` | `supplier_money.id`, what was paid to a supplier or stands with them | | `account.payment`, made there; none is written from here |
| `expense` | the expense | its division | `account.move` or `hr.expense` |
| `channel_settlement`, `payout`, `vendor_settlement` | their own rows | the line | by the part |
| `tax` | `taxes.id` or the rule of the tax part | | `account.tax` |

## References

One maker of references, in the engine: installation, scope, type, id, short. A partner is one for a customer in a company, whatever market the customer bought in, so the reference of a partner names installation, company and customer, and not the market.

## Steps and business methods

- A step that is done is known by the `name()` of the write and its `of()`, not by its place in the list.
- `values()` of a business method are its keyword arguments; `context` is one of them. Nested lines are commands (`[0, 0, {…}]`), and `mayFill()` names them as `order_line.product_id`.
- An answer that is an action of Odoo (`ir.actions.…`, a wizard to be answered) is not done. Cancelling a confirmed sale in 17 and 18, and validating a part of a delivery, answer this way unless the context says otherwise.
- The same pair tied again only refreshes the values agreed.
- Fields that differ: a sale's line has `product_uom` and `tax_id` in 17 and 18, `product_uom_id` and `tax_ids` in 19; `stock.move.name` is gone in 19.

## Rows to match

1. `event` is `<type>:<id>`, and `<type>:<id>#<line>` for a line, the same from every side. A record of Odoo or the bank that belongs to nothing here gives `<side>:<model or account>:<id>`.
2. If one row of an event lies in the period, all its rows are given, those outside it too. A read that did not end throws.
3. `local` or `remote` is always filled: a record read twice counts once, two records of one reference are a duplicate.
4. A record shared by several events gives a row for each with its share in `amount` and the whole in `figures['whole']`.
5. `figures`, amounts: `net`, `tax`, `discount`, `shipping`, `fee`, `fee_tax`, `withheld`, `held`, `open`, `quantity`, `delivered`, `returned`, `company_amount` (at the frozen rate), `whole`. Words: `company`, `party`, `document`, `tax_class`, `product`, `unit`, `due_on`. `party` and `product` are the numbers here, on both sides. A figure only one side gives is no evidence, never zero.
6. `isFinal: false` is a draft in Odoo or a pending line of the bank: never matched, never arrived.
7. Optional, in `app/Services/Odoo/Matching/Contracts`: `SaysHowFarItRead`, and `TakesCorrections` with the tag `odoo.corrections`.
