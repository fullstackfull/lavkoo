# Documents: invoices, credit notes, payments, refunds, balances, tills, commissions

The register of every event that moves money is [financial-events.md](financial-events.md). It is written by `php artisan odoo:financial-events`.

## State

| Piece | State |
|---|---|
| Register of financial events, its guard and its page | built |
| Switches: twelve abilities, each off for every scope | built, no page yet |
| Book of documents (`odoo_documents`): where each stands and why one waits | built |
| Who issues the official invoice, per market | built, asked of the scope's policy |
| Invoice as a draft, and its posting, as two abilities | built, against a fake in memory |
| Payment, correction, refund as abilities of their own | next |
| Credit note apart from goods and from money | next |
| Till sessions | next |
| Dues of sellers and creators from their own ledgers | next |
| State, number, open amount and permitted copy coming back | next |
| Coverage table per shop, guide to accounts and journals | next |

Nothing here is switched on, and nothing calls Odoo.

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
- The dues of sellers and creators are told from an approved settlement or statement, not entry by entry.

## Questions for the owner

The writing each one touches stays closed until it is answered.

1. A seller of the marketplace: does the company sell the goods itself, or as an agent for a commission?
2. Points: is part of the sale put off until they are used, and at what worth?
3. The bonus on a top-up and the reward for a referral: a cost of marketing when given, or a discount when spent?
4. What riders of the platform earn: wage, or a service bought?
5. The cost of goods sold: booked by Odoo through its stock, or by the draft entries that stand?

## Lines proposed for the lists of the guards

This part does not edit those lists. Until they have these lines, the guards named here stay red.

| List | Line |
|---|---|
| `ACompanyIsWrittenFromItsCountryTest::SOURCES` | `State/DocumentBook.php`: the company of the scope the document is written for |
| the same, `READS_ONLY` | `app/Models/OdooDocument.php`, `Invoicing/PaidOrderReader.php`, `Invoicing/TellsInvoices.php`, `Data/PaidOrder.php`: they read the company of the order |
| `docs/gcc/table-ownership.json` | `odoo_documents`: scope `legal_entity`, by `legal_entity_id`, the company of the scope; also owned by `scope_id` |
| `PersonalColumns` | `odoo_documents.reason`, `odoo_documents.reason_about`: a fixed word and the number of a record, never words of a person |
| the list of readers of the storefront key and `storefront-key-stored-readings.php` | `DayOfAMarket.php` (of 1: the clock of the shop), `Invoicing/PaidOrderReader.php` (read 1: the shop of the order), `State/DocumentBook.php` (row 1: the shop of the scope) |
| `HarnessMoneyColumnsMatchProductionTest::UNREADABLE` | `tests/Support/BuildsOdooDocuments.php`, 1: the tables come from `whole-shop-structure.json`; an amount is decimal(30,12) |
| the chunks, the strict mode and the real engine of the gate | `tests/Feature/Odoo` |

## From Premier Dash

Nothing taken yet.

## First step for whoever goes on

Read `Invoicing/TellsInvoices.php` and its test, then build the credit note and the payment the same way: read, tie what is there, make a draft, read it back, post.
