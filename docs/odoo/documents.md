# Documents: invoices, credit notes, payments, refunds, balances, tills, commissions

The register of every event that moves money is [financial-events.md](financial-events.md). It is written by `php artisan odoo:financial-events`.

## State

| Piece | State |
|---|---|
| Register of financial events, its guard and its page | built |
| Who issues the official invoice, per market | next |
| Invoice, posting, payment, correction, refund as abilities of their own | next |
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
- The dues of sellers and creators are told from an approved settlement or statement, not entry by entry.

## Questions for the owner

The writing each one touches stays closed until it is answered.

1. A seller of the marketplace: does the company sell the goods itself, or as an agent for a commission?
2. Points: is part of the sale put off until they are used, and at what worth?
3. The bonus on a top-up and the reward for a referral: a cost of marketing when given, or a discount when spent?
4. What riders of the platform earn: wage, or a service bought?
5. The cost of goods sold: booked by Odoo through its stock, or by the draft entries that stand?

## From Premier Dash

Nothing taken yet.

## First step for whoever goes on

Read `app/Services/Odoo/Documents/Register`, then build who issues the invoice for each market. The other pieces ask it first.
