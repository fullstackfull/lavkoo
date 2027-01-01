# Documents: invoices, credit notes, payments, refunds, balances, tills, commissions

What is covered, shop by shop: [coverage.md](coverage.md). Accounts and journals: [accounts.md](accounts.md). The register of every event that moves money is [financial-events.md](financial-events.md). It is written by `php artisan odoo:financial-events`.

## State

| Piece | State |
|---|---|
| Register of financial events, its guard and its page | built |
| Thirty-two writes, each a switch of its own in the policy of the engine, off for every scope | built; the centre of the engine is where they are opened |
| Book of documents (`odoo_documents`): where each stands and why one waits | built |
| Who issues the official invoice, per market | built, asked of the scope's policy |
| Invoice as a draft, and its posting | passed on the simulator (JSON-2, and XML-RPC of 17) |
| Credit note for each time money went back, apart from goods and from money | passed on the simulator |
| Payment: once for all the orders it paid for, posted, set against each invoice | passed on the simulator |
| Refund: after it was carried out, set against its note | passed on the simulator |
| The shop notes the money of an order in the transaction that moves it, and an hourly run (`odoo:note-money`) finds what was missed | built |
| Wallet top-up: money in, and the same amount owed to the customer | passed on the simulator |
| Commission invoice of a seller, bill of a creator, payouts of both | passed on the simulator |
| State, number and open amount coming back; nothing follows from them here | passed on the simulator |
| Rows to match: invoice, notes, payments and refunds of each order, both sides | passed on the simulator |
| A day of the tills: its tickets in one invoice, one payment for each way, a note for a ticket that came back | passed on the simulator |
| What waits is asked again once a day, and at once when a person asks | built |
| An event whose document waits for a decision is held by the engine and not counted as told; saving the choices tells it again at once | built, tested with ten askings, two payments of one order, and another scope |
| The tax of every line, asked of the tax part | verified on a test Odoo 17.0, 18.0 and 19.0 |
| Page "Documents in Odoo" (`admin.accounting.odoo.documents.index`): how many stand where, what holds them back, asking again | built |
| Copy of an invoice: the paper Odoo printed, for who may see the page, each asking in the trail, off unless `copies` is true | passed on the simulator; the field was read by hand on a test Odoo 17.0, 18.0 and 19.0 |
| Coverage table, guide to accounts and journals | built |
| Cash a rider hands over, as one entry | verified on a test Odoo 17.0, 18.0 and 19.0 |
| What a rider earned and was paid, bonus, referral reward, points: one entry each, by what was chosen | passed on the simulator; the same kind of entry as above |
| A refund the gateway sent that names no request of the desk | passed on the simulator |
| Goods of a seller, as our sale or as money taken for the seller, and the bill of a settlement | the second with its return and its bill verified on a test Odoo 17.0, 18.0 and 19.0; the first on the simulator |
| Page "Your choices for the books" (`admin.accounting.odoo.documents.choices.index`): who issues, the journals, services and accounts of every document, the questions below, by name once read from Odoo; and what is still missing for each kind of document | built; verified on a test Odoo 17.0, 18.0 and 19.0, the contact for guests too |
| Half of a creator's order coming back: note, refund, the next statement and its bill | passed on the simulator, through the commission of the shop itself |

**Verified on a test Odoo 17.0, 18.0 and 19.0** (Community, in the container, invented data, 2027-01-01): an order invoiced, paid, half given back and the money returned, with nothing left open and nothing made twice; three decimals in dinars; a price with its tax in it; a payment made in Odoo coming back; a top-up, a commission invoice and the paid bill of a creator; a day of the tills with a ticket corrected. Not verified on Enterprise, and not on an Odoo of the shops. Not switched on in production.

```
scripts/odoo-lab/lab.sh start 19.0 && mkdir -p /tmp/where && scripts/odoo-lab/lab.sh where 19.0 > /tmp/where/19.0.json
ODOO_LAB_WHERE=/tmp/where vendor/bin/phpunit --filter '19.0' tests/Feature/Odoo/Documents/TheDocumentsStandInEveryReleaseTest.php
```

Without `ODOO_LAB_WHERE` the same test runs on the simulator.

## What was found

- One sale is written in several places: the order, `order_transactions`, `transactions`, the wallets of the platform and of the seller, and the ledger of the seller. Only the order is told as the sale.
- One transfer to a seller has three doors (a payout, a settlement marked paid, an old withdrawal) and one ledger. The ledger is told.
- The share of a seller in a delivery the customer did not pay moves the wallets and has no entry in the ledger. The two books do not say the same.
- A till counts no drawer and keeps no session.
- Cash a seller collects itself is a running total with no entry for each order.
- An order edited after its invoice is printed again under the same number, with no credit note.

## Decisions that can be taken back

- A sale is told from the order and not from the settlement on delivery.
- A payment is told once for each payment, shared over the orders it covered.
- A top-up of a wallet is a debt to the customer and no sale.
- An invoice Odoo made of the sales order is tied. One is made only where there is none, and one that says another amount is left alone and waits.
- Each line is told net of its discounts. Where the pieces do not divide, a line is told as two (2 at 3.33 and 1 at 3.34), so Odoo comes to the same total with no rounding line.
- A tax the tax part decided that is not the tax the customer was charged stops the invoice.
- Posting asks a person unless the scope says otherwise.
- The day of an invoice is the day in the market of the shop, not on the server.
- The dues of sellers and creators are told from an approved settlement or statement, not entry by entry. The commission of a seller is the invoice the shop issued; the earnings are a bill of their own from the same settlement, once question 1 is answered.
- A payout to a seller is a payment to them that is set against nothing: one payout may pay several settlements, and the accountant sets them against each other. The payment of a creator is set against the bill of their statement.
- A top-up is two payments, for Odoo lets a payment stand only against what a partner owes. The bonus is not in it.
- What is heard from Odoo is the documents tied here, and no others in the same books. A settled one is followed for 180 days.
- The shop keeps no session of a counter, so a session is a day of the market in one currency. It is told when the day is over there. Each ticket is given its part of the day before anything is sent and keeps it; one that arrives later goes into a next part.
- The invoice of a day is written to the partner of guests, and so are the notes of its tickets, whoever bought.
- A difference at closing is not told, for nothing in the shop records one. A session of a till of Odoo is made by Odoo and is not touched from here.
- The tax part is asked for a sale nobody asked about yet. What it holds back is held here with its word. Where the lines of a document name several fiscal positions, none is sent.
- A copy is the paper Odoo itself printed (`invoice_pdf_report_file`). Where it printed none there is none, and none is printed for the asking. It is not kept here.
- The page looks its document up itself and not through the route, which looks up before the countries of the employee are known.
- A refund gives two rows to match: the note and the money.
- A refund of a gateway that names no request is money that left and no note, for nobody said which goods it was for. Where a refund by hand of the same amount waits beside it, the two are one payment, whichever was told first. Where the amounts differ, or the payment was for several orders, a person decides (`refund_not_named`).
- Money that only moves between accounts of the company (cash of riders, gifts, points) is one entry of two lines. Its accounts are named by the scope; none is guessed.
- A seller sold as an agent: the customer's paper is a receipt (`out_receipt`), which is no tax invoice of the company. What is passed on to the seller has no tax and its own product; the delivery is ours where the company makes it. It is not tied to a sales order, so such orders must not be told as sales orders either.
- A ticket of a till with goods of such a seller is not on the invoice of the day (`ticket_of_a_seller`).
- The bill of a seller is the sales of the settlement less what went back, before the commission. Fees and corrections by hand are not in it and wait for a person.
- Choosing that the stock books the cost of goods stops the draft entries of the costs for goods in that company, so it is booked once. Nothing else changes in them, and where nothing is chosen they are as they were.
- A failure of the noting never stops the sale; a deadlock does, for the whole transaction has to run again.
- A credit note states the tax that is the part of the tax of the line which the amount is of the line, rounded for that note alone, for Odoo rounds each note by itself. Several notes of one line may so come to a unit more or less of tax than the line had.
- A credit note lowers the quantity invoiced on the sales order, as the reversal of Odoo does.
- A document of an order whose sales order is tied waits (`sale_line_not_tied`) until each of its lines is tied too, the fee for shipping as line `shipping`. Without it the sale would be invoiced once more.
- A discount the sales order keeps as a line of its own is named on the invoice at nothing, for the prices of the goods are net of it. Otherwise Odoo keeps the sale `to invoice`. Tried on real Odoo 17, 18 and 19.
- A credit note for half brings the sale back to `to invoice`, for that piece, where the product is billed when ordered. This is Odoo's own way, and nobody may invoice such a sale by hand.
- An order edited after its invoice was posted waits for a person. No note is guessed.
- A payment is set against an invoice only where what Odoo would take is the very share of that invoice.
- The bank transfer a customer says they sent is no payment. The line of the bank is matched in Odoo.
- The approval of a posting is bound to its amount: the amount is the version of the write.

## What a scope has to be told

In the settings of its policies. What is missing keeps the document waiting with that reason.

| Domain | Setting | What |
|---|---|---|
| invoicing | `issuer` | `shop`, `odoo` or `outside`: who issues the official invoice |
| invoicing | `sale_journal`, `shipping_product`, `guest_partner` | numbers in Odoo |
| invoicing | `seller_sales` | `principal`: our company sells them; `agent`: the seller does, through us |
| invoicing | `seller_sales_of.<number of the seller>` | the same for one seller. It comes before the rule for all |
| invoicing | `agent_product` | the product of what is passed on to a seller |
| invoicing | `cost_of_goods` | `stock`: Odoo books it; `costs`: the draft entries that stand do |
| payments | `points`, `point_worth` | `when_used`, or `when_earned` with the worth of one point |
| payments | `gifts` | `marketing` or `discount` |
| payments | `riders` | `service` or `wage` |
| payments | `entry_journal`, `account.<name>` | the journal of entries, and the accounts `cash_box`, `rider_cash`, `rider_cost`, `owed_to_riders`, `rider_bank`, `wallets`, `marketing_cost`, `discounts_given`, `points_owed` |
| invoicing | `tills` | `session`: a ticket is told with its day and not by itself |
| invoicing | `copies` | `true`: a copy of a posted invoice may be opened from the page |
| returns | `credit_note_journal` | left out, it is the journal of sales |
| payments | `journal.<way>`, `refund_journal.<way>` | the clearing journal of each way of paying; a refund leaves the journal it came into unless another is named |
| payments | `method_line.<way>`, `refund_method_line.<way>` | optional |
| payments | `journal.seller_payout`, `journal.creator_payout` | the journals payouts leave from |
| commissions | `commission_journal`, `commission_product`, `commission_taxes` | the last is a list of taxes, or `none` |
| commissions | `creator_journal`, `creator_product`, `creator_taxes` | the same for the bills of creators |
| commissions | `seller_goods_journal`, `seller_goods_product`, `seller_goods_taxes` | the bill of a seller whose goods we sell |
| commissions | `seller_share_journal`, `seller_share_product` | the bill of a seller we sell for; it has no tax |
| all four | `post_without_asking` | only `true` posts without a person |

Three things Odoo itself needs:

- Where the prices of a shop have the tax in them, the tax in Odoo has to be one that is in the price too. Five with a tax of ten in it is 4.55 and 0.45; on top of 4.55 Odoo comes to 0.46 and the invoice to 5.01. Such a draft is kept as `differs` and never posted.
- 17 rounds a price to two decimals until its setting for prices is raised. A shop with three decimals gets drafts kept as `differs` until then.
- From 18 on, the journal of a way of paying needs an account for money on its way. Without one a payment writes no entry and cannot be set against an invoice (`no_open_line_there`).

## Questions for the owner

Every answer is built and stands on the page "Your choices for the books", for each scope. Each stands at "Not decided" until somebody chooses, so saving one answer decides no other. The writing each one touches waits until then; only the cost of goods goes on as it does today.

1. A seller of the marketplace: does the company sell the goods itself, or as an agent for a commission?
2. Points: is part of the sale put off until they are used, and at what worth?
3. The bonus on a top-up and the reward for a referral: a cost of marketing when given, or a discount when spent?
4. What riders of the platform earn: wage, or a service bought?
5. The cost of goods sold: booked by Odoo through its stock, or by the draft entries that stand?

Smaller ones that came up while building the answers:

- As an agent, who declares the tax of the seller's goods? The receipt states none for them.
- Money put into a wallet by hand says no reason, so it waits for a person. Fees and corrections by hand of a seller do too.

## What an event is held for

Each teller goes through `Choices/OpenChoices`. What can be told of an event is told; then, if something has yet to be decided, the event is held under the name `documents.<reason>`. However often an order is asked for, one event waits for each name.

| Settled by | Names |
|---|---|
| the page of the choices, which tells the engine itself | `seller_policy_not_set`, `choice_not_made`, `account_not_set`, `no_issuer`, `shipping_product_not_set`, `no_journal`, `service_product_not_set`, `tax_not_decided`, `customer_not_tied` (the contact for guests; any other customer waits again) |
| elsewhere | `customer_not_tied` of a customer with an account, `product_not_tied`, `seller_not_tied`, `creator_not_tied` |

Whoever settles one elsewhere calls `AsksAgain::choiceWasMade('documents.<reason>', $scope)`: the taxes when a rule is approved, the matching and the trade when a customer or product is tied. Until they do, it is found within a day. Any other reason holds no event: it is over when something happens, such as an invoice being posted.

The page sets every setting of the table above but two: `method_line.<way>`, which Odoo picks itself where it is left out, and `post_without_asking`, which would take the person out of the posting and is left closed on purpose.

`Choices/WhatIsMissing` says for each kind of document which fields are still empty, by what was chosen so far. It is shown on that page and holds back nothing itself; the document waits by its own rule. It does not know whether customers, products and taxes are tied. The page of the engine where the switches are does not show it yet: it could ask `WhatIsMissing::of()` there.

The ways of paying are cash on delivery, the two of the till, the wallet, each gateway that is on, and any way a payment waits for. A gateway is listed under the name its payments carry. The contact for guests is looked for by name, at most fifty at a time, and no other contact is read.

## Lines proposed for the lists of the guards

This part does not edit those lists. Until they have these lines, the guards named here stay red.

| List | Line |
|---|---|
| `EveryServiceClassIsReachedBySomethingTest` and the lists of the engine | see [engine.md](engine.md) |
| `ACompanyIsWrittenFromItsCountryTest::SOURCES` | `State/DocumentBook.php`: the company of the scope the document is written for |
| the same, `READS_ONLY` | `app/Models/OdooDocument.php`, `Invoicing/PaidOrderReader.php`, `Invoicing/TellsInvoices.php`, `Data/PaidOrder.php`, `Data/Due.php`, `Dues/DuesOfTheShop.php`, `Dues/TellsDues.php`, `Dues/TellsPayouts.php`, `Dues/PartnerOfADue.php`, `Orders/OrdersOfAScope.php`, `Corrections/TellsCreditNotes.php`, `Payments/TellsTopUps.php`, `Tills/*`, `Recording/*`, `Choices/CostOfGoods.php`, `Entries/TellsEntries.php`, `Entries/EntriesOfTheShop.php`, `Entries/ShopEntry.php`: they read the company of the record |
| `docs/gcc/table-ownership.json` | `odoo_documents`: scope `legal_entity`, by `legal_entity_id`, the company of the scope; also owned by `scope_id` |
| `PersonalColumns` | `odoo_documents.reason`, `odoo_documents.reason_about`: a fixed word and the number of a record, never words of a person |
| the list of readers of the storefront key and `storefront-key-stored-readings.php` | `DayOfAMarket.php` (of 1: the clock of the shop), `Invoicing/PaidOrderReader.php` (read 1: the shop of the order), `State/DocumentBook.php` (row 1: the shop of the scope), `Matching/OrdersToMatch.php`, `Recording/RecordsMoney.php`, `Recording/RecordsDues.php`, `Recording/AsksAgain.php`, `Payments/TellsTopUps.php`, `Tills/TicketsOfADay.php`, `Desk/CopyOfAnInvoice.php`, `Entries/EntriesOfTheShop.php`, `DocumentChoiceController.php` (the shop of the record), `Entries/MarketOfACurrency.php` (the countries served). The guard prints the counts |
| `HarnessMoneyColumnsMatchProductionTest::UNREADABLE` | `tests/Support/BuildsOdooDocuments.php`, 1: the tables come from `whole-shop-structure.json`; an amount is decimal(30,12) |
| the menu of accounting | a link to `admin.accounting.odoo.documents.index` |
| the chunks, the strict mode and the real engine of the gate | `tests/Feature/Odoo` |

## From Premier Dash

Read at `96e71f59f49a82249df093f9176c9ff4bc8a3763`, `backend/app/Domain`. Nothing depends on it and no file was copied.

| There | Here | |
|---|---|---|
| `PaymentMapper` | `Hearing/HearsPayments`, `Payments/PaymentSteps` | adapted: one word for `canceled` and `cancel`, and `memo` or `ref` by what the server has |
| `InvoiceLineMapper`, `InvoiceTaxMapper` | `Hearing/HearsInvoices`, `Matching/OrdersToMatch` | adapted: a credit note counts with its sign. The totals of the document are read and not the sum of its lines |
| `ReconciliationMapper` | `amount_open` and `payment_state` of `odoo_documents` | replaced: what is left open is asked of the document, and no table of settlements is kept |
| `DocumentPaperMapper` | `Desk/CopyOfAnInvoice` | replaced: it lists what somebody attached; here only the print of Odoo itself is given |
| `RecordedTax` | `Invoicing/TaxFromTheDesk` | not needed: the tax part decides |

It reads Odoo and writes nothing there. Everything that writes is new.

## First step for whoever goes on

`seller.free_delivery_share`: the wallets and the ledger of a seller do not say the same of a delivery the customer did not pay. Its rows are in `transactions`; once the owner says which book decides, it is one more line of `Dues/DuesOfTheShop::earning()`.
