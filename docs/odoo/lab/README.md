# Lab: a real test Odoo, and what it answered

Part of [the shops and Odoo](../PROGRAM.md). A test Odoo is not the customer's: what stands here was answered by Community from its public source, with invented data and an invented tax of 10%.

## A test Odoo in your own container

```
scripts/odoo-lab/lab.sh install 19.0    # packages, source, Python: 1–2 minutes
scripts/odoo-lab/lab.sh make    19.0    # modules, then invented data: about a minute
scripts/odoo-lab/lab.sh start   19.0    # http://127.0.0.1:8919 (18.0: 8918, 17.0: 8917)
scripts/odoo-lab/lab.sh where   19.0    # address, database, logins, keys, ids, as JSON
scripts/odoo-lab/lab.sh reset   19.0    # as it was when made, in seconds
scripts/odoo-lab/lab.sh stop    19.0
scripts/odoo-lab/lab.sh record  19.0    # asks every question again and rewrites docs/odoo/lab/19.0.md
scripts/odoo-lab/lab.sh compare 19.0    # asks the simulator the same; needs no Odoo
scripts/odoo-lab/lab.sh accept 19.0     # the table of acceptance on the running one
```

Run as root on Ubuntu 24.04. The hosts it needs: `github.com`, `archive.ubuntu.com`, `pypi.org`, `files.pythonhosted.org`; all were open. Keys are made in the container, kept outside the repository, and worth nothing elsewhere. It listens on the machine itself only.

What is in it: three companies (`north` in SAR, `gulf` in KWD with three decimals, `east` that the integration user is not in), four warehouses, a lipstick in two colours with barcodes, a cream billed on delivery, a shipping fee, a perfume the supplier sends straight, taxes of 10% on top and included, a customer, a supplier, an employee, two analytic accounts, books of `north` closed until 2026-06-30, and three users with a key each: `shop` (sales, stock, purchases, billing: the narrow integration user), `catalogue` (also goods, prices, the books, expenses) and `reader` (one company, stock).

For tests there is a [simulator](simulator.md) that was compared with these answers.

The answers in full: [19.0](19.0.md) · [18.0](18.0.md) · [17.0](17.0.md).

## What whoever writes to Odoo must know

**The request**
1. JSON-2 (19.0): the arguments by name, `ids` and `context` beside them. `create` takes `{"vals_list": [{…}]}` and answers a bare list of ids; `write` takes `{"ids": [n], "vals": {…}}`; `search_read`, `search_count` need `domain` even when it is empty. In 19.0 these names are the same in all 366 models of the lab. A wrong name is refused with 422 and nothing is done, except in `search_read`, which passes what it does not know on. This settles what `OdooClient::json2NotSettled()` left open.
2. Before 19.0 the names differ from model to model (`write` of `sale.order.line` calls it `values`). Over XML-RPC give the arguments of `create` and `write` by their place.
3. A list of ids that was left out is no error: `read` without `ids` answers `[]`.
4. An empty field is `false` in both, a link is `[id, "name"]`, an amount is a float. An amount sent as text (`"1.235"`) is taken as the same figure.

**When it fails**
5. One call is one transaction: of two contacts in one `create`, the second refused, none is there. Two calls are two transactions: the order of the first stays when the second is refused.
6. **On 17.0 and 18.0 a fault is no proof that nothing happened.** A method that gives nothing back does its work, keeps it, and *then* answers `cannot marshal None unless allow_none is enabled`. Met: `account.move/button_draft` (17.0), `sale.advance.payment.inv/create_invoices` (both, and the invoice is there), steps of the expense report. Read the record again after every fault of a business method.
7. An answer that never arrived does not stop the work: the client went away and the contact was there.
8. JSON-2 tells the kind by the status: 401 key, 403 right or company, 404 model, method, or a record that is gone, 422 refused by a rule or a wrong argument, 500 a field that is not there. XML-RPC always answers HTTP 200: fault 1 anything broken, 2 a rule or a missing record, 3 key, 4 right or company. A wrong database is an HTML page with 404 (JSON-2) and fault 1 (XML-RPC).

**References**
9. Nothing we can write is unique. `client_order_ref`, `ref` of an invoice, `memo` of a payment, `default_code`, even `name` of an order: each was accepted twice, and so was a posted supplier bill with the same supplier reference. Only `barcode` is refused twice. So search before, search after, and one writer at a time.
10. The one door with a unique name is `load` with an external id: twice gives one record, and six at the same moment gave one record. The narrow user may use it for contacts, and may not read or write `ir.model.data` itself. It takes text rows, runs no business method, and overwrites on a second call.
11. A reference may be 300 letters. The search is exact: other capitals or a blank in front find nothing.

**Reading what changed**
12. `write_date` is answered in whole seconds and kept in millionths. On 17.0 and 18.0 the answered value finds its record with `>` and `>=`, and not with `=` or `<=`; on 19.0 with `=`, `>=` and `<=`, and **not with `>`**. A cursor asks `>=` the last second, always, and drops what it already has. Records of one call share the value.
13. Writing the same value again moves it, so a moved date is not yet a change.
14. It is **not** moved: on the order by a changed description of a line; on the product by a delivery, so stock is followed by `stock.quant` or `stock.move` and never by the product. It **is** moved: on the order by a changed price or a delivery that is done, on the invoice by a payment, on the quant by a reservation, on the variant by a price of its template.
15. An archived record is found only with the context `active_test: false`.

**Orders and stock**
16. `action_confirm` makes the delivery and reserves at once; no invoice. A second time is refused.
17. **Odoo does not guard the last piece.** Two orders confirmed at the same moment, each for all ten pieces: both `sale`, both deliveries `assigned` in full, `free_qty` −10, on all three releases. One after the other, the second is confirmed too, and its delivery waits. A hold is proved only by reading `free_qty` (not below zero) and the reserved quantity after confirming; shops that share stock need a queue of their own or shares.
18. `free_qty` has the reservations taken off already; `virtual_available` also counts what is on its way. A quotation holds nothing.
19. A part delivered: write `quantity` and `picked` on the move, then `button_validate`. It answers a window and does nothing until it is called with the context `skip_backorder: true`; the rest is then a delivery of its own. A second `button_validate` answers `true` and moves nothing.
20. `action_cancel` of an order on 17.0 and 18.0 answers a window and **does nothing**, unless the context has `disable_cancel_warning: true`. On 19.0 it cancels at once, also after a part was delivered. The delivered goods stay delivered.
21. A return through `stock.return.picking` (`create_returns` on 17.0, `action_create_returns` after; the quantity offered is all on 17.0 and zero after) brings the goods back, lowers `qty_delivered`, and makes no credit note.

**Invoices and money**
22. The invoice of an order: `sale.advance.payment.inv`, `create_invoices`. It takes only what may be billed (a product billed on delivery waits), names the order in `invoice_origin`, and is refused a second time. An invoice made by hand counts for the order only if its lines name the order lines in `sale_line_ids`.
23. `action_post` answers `false` and has posted. A second time it is refused. Writing `state` = `posted` posts as well: keep `state` out of every field list. A draft has no number on 18.0 and 19.0; on 17.0 the first draft of a journal already shows one, others `/`.
24. **On 17.0 the lines of a posted invoice can be changed over the API**; 18.0 and 19.0 refuse. `ref` can be changed on all. The billing user may take a posted invoice back to draft; it keeps its number.
25. A credit note with `reversed_entry_id` is set against its invoice by itself when it is posted; one that names it only in `invoice_origin` stays open.
26. A payment: `account.payment.register` with the context `active_model`, `active_ids`, then `action_create_payments`. The reference is `communication`, kept in `memo` (18.0, 19.0) or `ref` (17.0). In Community the invoice is `paid` at once, before any bank; whether the bank saw it is `is_matched` of the payment. With nothing open it is refused.
27. A bank line set against a payment, without the screen of Enterprise: draft, the suspense line to the account the payment waits on, post, `reconcile`. It worked on all three with the user of the books; the billing user may not make a bank line.
28. A bill dated inside a closed period is posted **in a later month without a word**: `invoice_date` 15 June kept, `date` 31 July. Read `date` back.
29. Three decimals: 3 × 1.235 KWD + 10% = 3.705 + 0.371 = 4.076 on 18.0 and 19.0. **On 17.0 a price is rounded to two decimals first**: 1.24, 3.720 + 0.372 = 4.092. There the setting `Product Price` must be raised before a shop with three decimals is connected; compare the total before posting.
30. `analytic_distribution` `{"<account>": 75, "<account>": 25}` shares one bill of 120 into 90 and 30. The line names its account in the field of the account's plan (`x_plan2_id`), and **`account_id` is empty** for every plan but the first: read the field of the plan.
31. The general chart of accounts (`generic_coa`) sets the currency of the company to the dollar when it is loaded: check it at the connection.

**Goods sent by the supplier, and value**
32. Confirming the sale makes the purchase order by itself: a request (`draft`), one per sale, `origin` = the order, its line naming the sale line in `sale_line_id`. Making another would buy twice. Its delivery goes from supplier to customer, our shelf stays at zero, and it makes no entry of value while the goods are valued periodically.
33. Cancelling the sale leaves that request standing.
34. The bill of a purchase: `action_create_invoice`, a draft without date or reference; without `invoice_date` it is not posted. A second time is refused on 17.0 and 18.0; **on 19.0 it makes another, empty draft**.
35. Value by itself only for goods whose category is `real_time`. 17.0 and 18.0: an entry at the receipt and one at the delivery, `stock.valuation.layer` beside it. **19.0: no entry at the movement and no `stock.valuation.layer`**; the bill goes to stock and the customer's invoice carries the cost. In all three the customer's invoice of such goods holds the cost of the goods: an entry of cost of ours on top would count it twice.

**Rights and companies**
36. What a user may not do is refused by name. What a user may not *see* is simply missing: the quants of the other company are an empty list. An empty list proves nothing until the company and the right were asked (`has_access` from 18.0, `check_access_rights` on 17.0).
37. Without a context a user of two companies reads both. Every read and write names `allowed_company_ids: [the one]`. A company the user is not in is refused; on 17.0 an order for the second company with only the first in the context is **accepted**, later releases refuse it.
38. Cost and stock of a product depend on the company in the context.
39. The narrow user may not create or change products and prices; the user `catalogue` may, and which is the least right that is enough was not tried.

**Expenses**
40. 17.0 and 18.0 have a report (`hr.expense.sheet`) between expense and entry; 19.0 has none and posts through the window `hr.expense.post.wizard`, `action_post_entry`. The document is an `in_invoice` before and an `in_receipt` from 19.0. Posting needs the user of the books and a manager of expenses.
41. On 19.0 the window makes **one receipt for each employee**, whatever number of expenses is posted together, and dates it by its own `accounting_date`, which is today when it is left out. The day of the expense is not on it: a December expense posted in January is a January bill. Fill `accounting_date`.

**Invoice and sale**
42. An invoice that names the order only in `invoice_origin` is not an invoice of the order. Posted or not, the order stays `to invoice` with no invoice, and "Create invoice" makes a second one over the full amount, on all three releases. Each line of the invoice names its line of the sale in `sale_line_ids`, and a line that is not tied holds the invoice back.

**The bank**
43. The narrow user reads the lines of a bank statement and may not enter any. `amount` is in the currency of the bank and `amount_currency` in `foreign_currency_id`; without a foreign currency it is 0 and not the amount. `amount_residual` is in the foreign currency where there is one. The currency of the bank given as the foreign one is dropped together with its amount. A bank or cash journal made without accounts gets a cash account of its own, of the next free number and its own name, and the suspense account of the company. The same on all three releases.
44. A price (`product.pricelist.item`) of an article that belongs to a company: in a list of no company 17.0 and 18.0 refuse it ("Incompatible companies"), 19.0 takes it and gives the price the company of the article. In a list of that company all three take it.

From 18.0 on a new company has no warehouse until somebody makes one.

## Where it stands

- Test Odoo of 19.0, 18.0, 17.0: built, and all of the above **verified on a test Odoo** of each release.
- Not proved here: Enterprise, Odoo.sh and Odoo Online (no public source); several workers and a proxy in front; webhooks; electronic invoicing.
- [The simulator](simulator.md): built, compared question by question with the three recorded pages, and reached by the shop's own client and engine in `tests/Feature/Odoo/Lab`.
- [The table of acceptance](acceptance.md): the cases of the engine, of goods and of money run on the simulator and on the three test Odoos by the same tests.
- [The journeys](acceptance.md#the-journeys): five of an order, and the statement of a market; in the suite and on the three test Odoos, with all parts joined.
- Next, first step: one fee from four papers through the draft bill in Odoo; then the four differences shown side by side with matching, then expenses and taxes ([acceptance.md](acceptance.md) has the list).
