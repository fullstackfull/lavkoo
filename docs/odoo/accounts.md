# Guide to accounts and journals

For the accountant who sets a company up in Odoo. Part of [documents.md](documents.md). It names **no account number, rate or registration**: those are chosen in the books of each company. What is missing keeps a document waiting with its reason, and nothing goes to a default account.

The shop writes no account into an invoice, a bill or a payment. It names a journal, a partner, a product and a tax; Odoo takes the accounts from them. Only an entry between two accounts of the company names both, as they were chosen for it. So the accounts below are set **in Odoo**.

## What to have ready in Odoo

| For | In Odoo | Its setting here |
|---|---|---|
| Sales | a sales journal with its series | `invoicing.sale_journal` |
| Credit notes | the same journal, or one of its own | `returns.credit_note_journal` |
| Delivery charged to the customer | a service product with its income account | `invoicing.shipping_product` |
| Guests and tills | one partner | `invoicing.guest_partner` |
| Each way of paying | a bank or cash journal that **clears**: a gateway holds the money until it is transferred | `payments.journal.<way>` |
| Cash at the door | a cash journal of its own for each courier that hands cash over, or one for all | `payments.journal.cash_on_delivery` |
| Wallets | a journal whose account is a **debt to customers**, not cash | `payments.journal.wallet` |
| Commission of sellers | a sales journal and a service product with the income account of commissions | `commissions.commission_journal`, `commission_product`, `commission_taxes` |
| Dues of creators | a purchase journal and a service product with its expense account | `commissions.creator_journal`, `creator_product`, `creator_taxes` |
| Goods of sellers we sell | a purchase journal and a product with the account of goods bought for resale | `commissions.seller_goods_journal`, `seller_goods_product`, `seller_goods_taxes` |
| Goods sellers sell through us | a service product whose income **and** expense account are the same debt to sellers, and a purchase journal | `invoicing.agent_product`, `commissions.seller_share_product`, `seller_share_journal` |
| Cash of riders, gifts, points | a journal of entries, and the accounts named on the page of choices | `payments.entry_journal`, `payments.account.<name>` |
| Payouts | the bank journal they leave from | `payments.journal.seller_payout`, `payments.journal.creator_payout` |

From 18.0 on every journal of payments needs an account for money on its way (outstanding receipts and payments). Without it a payment writes no entry and cannot be set against an invoice.

## Each document

| Document | Issuer | Number and reference | What Odoo writes by itself | What must not be booked beside it |
|---|---|---|---|---|
| Customer invoice | as `issuer` says: the shop, Odoo, or a service outside | the number of Odoo; the reference of the shop in `ref`; the official number of the shop where the shop issues | receivable, income of each product, tax | revenue, tax or discount by an entry. The discount is in the price of the line |
| Credit note | the same | the same | the opposite, tied to the invoice | the refund of the money: it is a payment of its own |
| Payment | nobody: it is no paper for the customer | the reference in `memo` (18.0, 19.0) or `ref` (17.0) | journal of the way, against the receivable | the transfer of the gateway to the bank. It empties the clearing journal and is no income |
| Refund | nobody | the same | the receivable against the journal | |
| Top-up of a wallet | nobody: no sale | the same | money in, and the same owed to the customer | income. The sale comes when the wallet is spent |
| Day of the tills | as the invoice | one number for the day; each ticket by its number on its lines | as an invoice | an invoice for a ticket of that day |
| Commission of a seller | the shop, by its commission invoice | the number of that paper | receivable from the seller, income | the same commission from the ledger, entry by entry |
| Receipt for goods a seller sells through us | the company, and it is **no tax invoice** | as an invoice | receivable, the debt to the seller, and income with tax for the delivery alone | revenue for the goods |
| Bill of a seller, from a settlement | the seller; the settlement is its proof | the number of the settlement | payable, and the goods bought or the debt emptied | the commission: it is the invoice above |
| Entry for cash of riders, gifts or points | nobody | the reference in `ref` | the two accounts that were chosen | the same by hand |
| Bill of a creator | the creator; the statement is its proof | the number of the statement | payable, expense | |

## Who makes the effect

| Effect | Made by | Rule |
|---|---|---|
| Revenue and tax of a sale | the invoice in Odoo | once, for one order |
| Cost of goods sold | **either** Odoo through its stock **or** the draft entries of operational costs that stand today | never both; chosen for each company before stock is switched on (question 5 of [documents.md](documents.md)) |
| Fees of gateways, marketplaces and carriers | the draft entries of operational costs that stand | the settlement ties to them |
| Exchange difference | Odoo, when a document and its payment are set against each other | no entry from the shop |
| Rounding | nobody | the lines are told so that they come to the total. A document that does not is kept as `differs` |
| A difference that is left | a person | no balancing entry is ever made here |

## Currency

The document is in the currency of the order, with its own decimals (three for the Kuwaiti, Bahraini and Omani dinar or rial). The rate of the order is kept in the shop. Odoo turns the document into the money of the company at **its own** rate of the day: the two are compared and not made alike.

## Cost centres

The documents of this page carry no analytic account. A report by market or channel reads the reference. Costs carry theirs as they do today.

## Closed periods

An invoice dated in a closed period is posted by Odoo into a later month without a word: its own date stays and the accounting date moves. Close a month after the documents of its last day have arrived; the page "Documents in Odoo" shows what still waits.

## Before the first posting

1. Say who issues the official invoice of each market.
2. Name the journals, the products and the partner above.
3. Have the rules of tax approved and tied ([taxes.md](taxes.md)).
4. On 17.0, raise the decimals of product prices to three where the money has three.
5. Open the drafts first, and keep the approval of postings on. Compare a week of them before posting any.
6. The first day (`starts_on`) is the first day **after** the last one the old books hold.
