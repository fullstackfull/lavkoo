# Every event that moves money, and what Odoo is told of it

Written by `php artisan odoo:financial-events` from the declarations in code. Do not edit it: change the declaration and write it again.

- A part declares its kinds in a class tagged `odoo.financial_events` (`DeclaresFinancialEvents`). It takes the place of the line proposed for it here when the code is the same.
- The same class may state company, currency and days (`StatesFactsOfEvents`), name tables that are a second record or move nothing (`NamesMoneyPlaces`), and name the words of a ledger (`NamesLedgerWords`).
- `tests/Unit/Architecture/EveryMoneyMovementHasADecisionTest.php` fails for a table with an amount, a ledger word or a payment purpose that has no line here.
- This page says what each event **is**. It does not say that it is built or switched on: that is in the page of its part.
- No account number, tax rate or registration is assumed anywhere below.

| Decision | Kinds | Meaning |
|---|---|---|
| makes a document | 41 | One document in Odoo, tied first to what is there already. |
| ties to a document | 21 | It belongs to a document another event makes, or that Odoo or the bank has. None is made. |
| matched only | 22 | Shown and compared. It books nothing. |
| held | 32 | Nothing is told until the reason is settled. It is shown as open. |

## The events

### channels

| Event | One source here | Decision | In Odoo | Why, and what keeps it from being counted twice | Company | Currency | Days | Taken back by |
|---|---|---|---|---|---|---|---|---|
| `channel.fee` | `operational_cost_entries` | ties to a document | `account.move` | A fee of the marketplace. The draft entries of costs that stand tell it today; the settlement ties to them and books no fee twice. | the company the account of the channel is set to | of the statement | `occurred_at` | an adjustment of the marketplace |
| `channel.payout_received` | `channel_bank_uses` | ties to a document | `account.bank.statement.line` | What the bank shows of a payout of a marketplace, a gateway or a carrier. It is no income. Its line is in Odoo already, and a second one is never written, because Odoo books it at once. | the company of the source of the statement | of the statement; what the bank shows is in the currency of its account, with the rate and its day kept | the day the bank booked it | the line of the bank that undoes it |
| `channel.refund` | `external_order_mappings` | makes a document | `account.move` | What the marketplace gave its customer back (`refunded_total`). The shop pays nothing itself: the next settlement is lower. | the company the account of the channel is set to | of the statement | the day the marketplace states | an adjustment of the marketplace |
| `channel.sale` | `external_order_mappings` | makes a document | `account.move` | A sale on a marketplace. One sale, also when an internal order (`payment_method = marketplace_prepaid`) was made to ship it: `invoice.order_sale` leaves those orders out. Per order or summed by settlement is a setting of the scope. | the company the account of the channel is set to | of the statement | the day of the order; tax by the tax decision | `channel.refund` |
| `channel.statement_line` | `operational_cost_invoices` | matched only | nothing | A line of a statement (`kind = marketplace_statement`). It proves sales, refunds, fees and holds that have events of their own, and is no event beside them. A line that belongs to nothing waits for a person. | the company the account of the channel is set to | of the statement | the period of the statement | a corrected statement |
| `gateway.fee` | `operational_cost_entries` | ties to a document | `account.move` | What a gateway kept. The draft entries of costs that stand tell it; the settlement of the gateway ties to them. | the company the account of the channel is set to | of the statement | the day of the payment, or of the statement | the statement |
| `settlement.aside` | `channel_statement_lines` | held | nothing | Nobody has said yet what it is. | the company of the source of the statement | of the statement; what the bank shows is in the currency of its account, with the rate and its day kept | the day of the line | a line with the other sign in a later statement; a statement taken by mistake is taken back whole |
| `settlement.bank_fee` | `channel_bank_uses` | held | `account.move` | It is booked while the line of the bank is reconciled in Odoo. Its account is a choice of the accountant. | the company of the source of the statement | of the statement; what the bank shows is in the currency of its account, with the rate and its day kept | the day the bank booked it | the line of the bank that undoes it |
| `settlement.discount` | `channel_statement_lines` | matched only | nothing | A discount changes what is owed and is no fee; who pays it is written beside it. | the company of the source of the statement | of the statement; what the bank shows is in the currency of its account, with the rate and its day kept | the day of the line | a line with the other sign in a later statement; a statement taken by mistake is taken back whole |
| `settlement.exchange_difference` | `channel_bank_uses` | held | `account.move` | Odoo works out its own when it reconciles. The one here is shown and not written. | the company of the source of the statement | of the statement; what the bank shows is in the currency of its account, with the rate and its day kept | the day the bank booked it | the line of the bank that undoes it |
| `settlement.fee_tax` | `channel_statement_lines` | held | `account.move` | Whether the tax of a fee is claimed back is a decision of tax. Without a tax chosen for it no bill is written. | the company of the source of the statement | of the statement; what the bank shows is in the currency of its account, with the rate and its day kept | the day of the line | a line with the other sign in a later statement; a statement taken by mistake is taken back whole |
| `settlement.fees` | `channel_statement_lines` | makes a document | `account.move` | A draft bill of the channel, only where it was chosen, and never where the ledger of the costs holds the same fees and posts them (`channel.fee`). | the company of the source of the statement | of the statement; what the bank shows is in the currency of its account, with the rate and its day kept | the day of the line | a line with the other sign in a later statement; a statement taken by mistake is taken back whole |
| `settlement.held` | `channel_statement_lines` | matched only | nothing | It is still owed to the shop: no fee and no loss. | the company of the source of the statement | of the statement; what the bank shows is in the currency of its account, with the rate and its day kept | the day of the line | a line with the other sign in a later statement; a statement taken by mistake is taken back whole |
| `settlement.payout` | `channel_payouts` | matched only | nothing | An announcement is a claim and not money. | the company of the source of the statement | of the statement; what the bank shows is in the currency of its account, with the rate and its day kept | the day it was announced | the payout is ended |
| `settlement.tax_withheld` | `channel_statement_lines` | held | nothing | What the channel paid to the tax office in the name of the shop waits for its accountant. | the company of the source of the statement | of the statement; what the bank shows is in the currency of its account, with the rate and its day kept | the day of the line | a line with the other sign in a later statement; a statement taken by mistake is taken back whole |

### documents

| Event | One source here | Decision | In Odoo | Why, and what keeps it from being counted twice | Company | Currency | Days | Taken back by |
|---|---|---|---|---|---|---|---|---|
| `auction.claim` | `auction_transactions` | held | `account.payment` | What the winner pays for the article. The add-on is not in this repository, so its rules cannot be read and nothing is told. | the storefront the payment was started in | the money of the payment | the day it was paid | not known |
| `auction.commission` | `auction_commission_receipts` | held | `account.payment` | What the owner of the article pays the platform, once for each article. A second payment is kept as `paid_again` and is money to give back, not income. The add-on is not in this repository, so its rules cannot be read and nothing is told. | the storefront the payment was started in | the money of the payment | the day it was paid | the second payment given back |
| `auction.entry_fee` | `auction_transactions` | held | `account.payment` | What a bidder pays to take part. Whether it is earned or goes back to those who lose is not known here. The add-on is not in this repository, so its rules cannot be read and nothing is told. | the storefront the payment was started in | the money of the payment | the day it was paid | not known |
| `balance.money_held_until_delivery` | `order_transactions` | matched only | nothing | `admin_wallets.pending_amount`: the shop's own view of paid orders that are not delivered. The payment and the invoice say it already. | the company of the wallet entry; none stated waits | `wallet_transactions.currency_code`; none stated is the money of the store | from checkout to delivery | delivery or cancellation |
| `creator.commission` | `profile_ledger_entries` | makes a document | `account.move` | `commission`: owed to a person for a sale they brought. Told from the statement a second person approved, once. The figure is the one of `CommissionLedger`; a line that waits or is on trial is owed to nobody. It is a cost beside the sale and no share of a seller. | the company of the entry; an entry by hand carries 0 and waits for a company | `profile_ledger_entries.currency` | the day the statement was approved | `creator.reversal` |
| `creator.fee_or_correction` | `profile_ledger_entries` | ties to a document | `account.move` | `campaign_fee`, `bonus` and `correction`, entered by hand and agreed by a second person. They are lines of the statement they fall into. Their company is not named, so the statement waits until it is. | the company of the entry; an entry by hand carries 0 and waits for a company | `profile_ledger_entries.currency` | the day it was agreed | a correction with the other sign |
| `creator.paid` | `profile_ledger_entries` | makes a document | `account.payment` | `paid`: a person was paid outside the shop and a second person agreed. The shop pays nobody. The payment is written down in Odoo once that is so, tied to the entry, posted only by an approval and set against the bill of its statement. | the company of the entry; an entry by hand carries 0 and waits for a company | `profile_ledger_entries.currency` | `profile_statements.paid_on` | a correction |
| `creator.reversal` | `profile_ledger_entries` | ties to a document | `account.move` | `reversal`: goods came back. It lowers the next statement and is no document of its own. | the company of the entry; an entry by hand carries 0 and waits for a company | `profile_ledger_entries.currency` | the day of the entry | nothing |
| `credit_note.cancellation` | `orders` | makes a document | `account.move` | An order that was invoiced and then cancelled: what its invoice still holds after earlier notes. An order cancelled before it was invoiced has no invoice and needs none. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | the day of the cancellation | a new sale, never the old invoice opened again |
| `credit_note.official_number` | `legal_entity_credit_notes` | ties to a document | `account.move` | The number of the note the shop itself issues for one refund (`source_type`, `source_id`). It is the reference of the one credit note of that refund. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | `allocated_at` | a number is never taken back |
| `credit_note.refund` | `refund_requests` | makes a document | `account.move` | One `out_refund`, tied to the invoice, for a refund the desk granted. It is neither the goods coming back nor the money going out: both have events of their own. A credit note Odoo made from the return is tied. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | the day the refund was granted | an approved reversal of the note |
| `invoice.edit_of_an_order` | `order_edit_histories` | ties to a document | `account.move` | An edit changes the one invoice while it is a draft. Once it is posted the difference waits for an approved credit note or a further invoice. The shop prints an edited invoice again under its number, so no credit note of the shop exists for an edit and none is looked for. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | the day of the edit | the next edit |
| `invoice.official_number` | `legal_entity_invoice_numbers` | ties to a document | `account.move` | The number of the paper the shop itself issues. It stands as the reference of the one invoice. Where Odoo issues, the number of Odoo comes back and the shop gives none. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | `allocated_at` | a number is never given twice nor taken back |
| `invoice.order_sale` | `orders` | makes a document | `account.move` | One `out_invoice` for one order that is a sale (paid or delivered, `InvoiceNumberAllocator::isDue()`). An invoice Odoo made from the sales order, or one a marketplace issued, is tied and none is made. The rows in `order_transactions` and the wallets of the platform are copies of the same sale and are never sent. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | invoice: the day of its number, else of payment or delivery; due: by the terms of the journal; tax: as the tax decision says | a credit note, never an edit of a posted invoice |
| `invoice.sale_of_a_seller` | `orders` | makes a document | `account.move` | An order whose goods belong to a seller of the marketplace (`seller_is = seller`). The owner chooses `seller_sales` for the scope, and may for one seller: `principal` makes the invoice of a sale of our own; `agent` makes an `out_receipt`, in which what is passed on to the seller carries no tax and only the delivery the company makes is its sale. Until it is chosen none is made. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | as for a sale of our own | as for a sale of our own |
| `payment.at_the_till` | `orders` | makes a document | `account.payment` | Cash or card at the counter, for the ticket or once for the session as `till.sale` is told. The amount is the sale, not `paid_amount`, which includes the change that was given back. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | the day of the sale | a refund |
| `payment.authorised` | `bnpl_payment_attempts` | matched only | nothing | A promise or a hold on a card. No money has moved, so nothing is booked; it is shown until it is captured or let go. | the company of the orders it covered, and of `payment_gateway_accounts` where one is recorded; two companies wait | the money the gateway took: `order_payment_shares.payment_currency` | `authorised_at`, `expires_at` | release or expiry |
| `payment.captured` | `order_payment_shares` | makes a document | `account.payment` | Money a gateway took: one payment in the clearing journal of the gateway, however many orders it covered and however often the gateway told it. The bank is not touched until the transfer arrives, which is `channel.payout_received`. | the company of the orders it covered, and of `payment_gateway_accounts` where one is recorded; two companies wait | the money the gateway took: `order_payment_shares.payment_currency` | the day it was taken | `refund.through_the_gateway` |
| `payment.cash_on_delivery` | `orders` | makes a document | `account.payment` | Cash taken at the door when the order was delivered. It pays the invoice in the journal of whoever holds the cash. That the courier hands it over later is a transfer between journals and no second payment. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | the day of delivery | a refund, or a correction of the delivery |
| `payment.due_of_an_edit` | `order_edit_histories` | makes a document | `account.payment` | The amount an edit left to pay, once it is paid. It has a row of its own in `order_payment_shares` when a gateway or the wallet paid it, and is then read from there and not from the edit. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | the day it was paid | a refund |
| `payment.offline_transfer` | `offline_payments` | held | `account.payment` | What the customer says they sent is a claim. Even when a person marked the order paid, the bank line is the proof: the payment is tied to `account.bank.statement.line`, and is registered without one only by an approval. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | the day the order was marked paid | the approval withdrawn before posting, a reversal after |
| `payment.pay_later_captured` | `bnpl_attempt_operations` | makes a document | `account.payment` | A capture of a purchase in instalments. The provider owes the whole amount to the shop and the customer owes the provider: the instalments are no events of the shop. | the company of the orders it covered, and of `payment_gateway_accounts` where one is recorded; two companies wait | the money the gateway took: `order_payment_shares.payment_currency` | `settled_at` | the operation `refund` of the same attempt |
| `points.earned` | `loyalty_point_transactions` | makes a document | `account.move` | `order_place` in the book of points. The owner chooses `points`: `when_earned` makes one entry at the worth of a point that was chosen; `when_used` tells nothing here, and the discount is given when they are turned into money. Until it is chosen none is made. | the company of the points entry; none stated waits | points have none; their worth is of the scope | the day they were credited | `points.taken_back` |
| `points.taken_back` | `loyalty_point_transactions` | makes a document | `account.move` | `refund_order`: points of goods that came back. The opposite entry of `points.earned`, where that one is made. | the company of the points entry; none stated waits | points have none; their worth is of the scope | the day of the refund | nothing |
| `points.turned_into_money` | `wallet_transactions` | makes a document | `account.move` | `loyalty_point` in the wallet and `point_to_wallet` in the points are the two sides of one event: the wallet entry is the source. One entry to the wallets, from what was put aside for points or from the discounts, by the choice of `points.earned`. | the company of the wallet entry; none stated waits | `wallet_transactions.currency_code`; none stated is the money of the store | the day it was credited | an approved correction |
| `promotion.referral_discount` | `orders` | matched only | nothing | `refer_and_earn_discount` has lowered the invoice already. The row `referral_discount` in `transactions` says who bore it and is no second cost. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | the day of the order | the refund of the order |
| `promotion.referral_reward` | `referral_reward_grants` | makes a document | `account.move` | A wallet credit for bringing a customer, once for each pair. It follows the choice of `wallet.top_up_bonus`. | the company of the wallet entry; none stated waits | `wallet_transactions.currency_code`; none stated is the money of the store | the day of the grant | an approved correction |
| `refund.after_a_cancellation` | `cancellation_returns` | makes a document | `account.payment` | Money of a cancelled order that a person gave back outside the shop and wrote down. A cancellation that paid the wallet has a wallet entry instead, and the two exclude each other. | the company frozen on the order when it was placed | the money of the payment it goes back to: `order_payment_returns.currency` | the day it was written down | an approved reversal |
| `refund.by_the_desk` | `refund_requests` | makes a document | `account.payment` | Money the desk gave in cash or by hand. Marked `digitally_paid` it is the same money as the refund of the gateway and is told once, as that one. | the company frozen on the order when it was placed | the money of the payment it goes back to: `order_payment_returns.currency` | the day it was marked paid | an approved reversal |
| `refund.into_the_wallet` | `wallet_transactions` | makes a document | `account.payment` | `order_refund`: the shop owes the customer the amount in their wallet and no cash leaves. It settles the credit note in the journal of the wallet. | the company of the wallet entry; none stated waits | `wallet_transactions.currency_code`; none stated is the money of the store | the day of the wallet entry | spending it, or an approved correction |
| `refund.of_an_edit` | `order_edit_histories` | makes a document | `account.payment` | What an edit left to give back, once it was given. In the wallet it is `return_order_amount_by_admin`, by hand it is `manually`; one of the two rows is told, by the way that was used. | the company frozen on the order when it was placed | the money of the payment it goes back to: `order_payment_returns.currency` | the day it was given | the next edit |
| `refund.through_the_gateway` | `myfatoorah_refunds` | makes a document | `account.payment` | Money the gateway confirmed to have sent back (also `bnpl_attempt_operations` with `refund`, and `payment_attempt_refunds`). Requested is not sent. One that names no request of the desk is told as money that left and corrects no invoice; beside a refund by hand of the same amount the two are one, and beside one of another amount it waits for a person. Nothing read from Odoo ever asks a gateway for it. | the company frozen on the order when it was placed | the money of the payment it goes back to: `order_payment_returns.currency` | `executed_at`, `heard_at` | the gateway saying it came back |
| `return.exchange` | `refund_requests` | matched only | nothing | Another article in the place of the money (`exchange_order_id`): the second order costs nothing. Goods move and belong to the stock; no amount does. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | the day it was agreed | the refund the shop gives instead |
| `rider.cash_handed_over` | `delivery_man_transactions` | makes a document | `account.move` | `cash_in_hand` in the book of the rider: the cash reached the shop. One entry from the account of the riders to the cash box and never a second payment of an order. A seller that collects from its own rider is not told. | not recorded; the rider works for the platform or for one shop | `delivery_man_transactions.currency_code`; none stated is the money of the store | the day it was collected | an approved correction |
| `rider.cash_in_hand` | `delivery_man_transactions` | matched only | nothing | Cash of `payment.cash_on_delivery` that a rider still holds. The payment stands in the journal of that rider already. | not recorded; the rider works for the platform or for one shop | `delivery_man_transactions.currency_code`; none stated is the money of the store | the day of delivery | `rider.cash_handed_over` |
| `rider.charge_earned` | `delivery_man_transactions` | makes a document | `account.move` | `deliveryman_charge`: owed to a rider of the platform for a delivery. The owner chooses `riders`: as a service bought, one entry from its cost to what riders are owed; as a wage nothing is told here, for the wages hold it. Until it is chosen none is made. | not recorded; the rider works for the platform or for one shop | `delivery_man_transactions.currency_code`; none stated is the money of the store | the day of delivery | nothing records it |
| `rider.payout` | `withdraw_requests` | makes a document | `account.move` | A withdrawal of a rider that was approved. It pays what `rider.charge_earned` left open, and follows its choice. | not recorded | `withdraw_requests.currency_code` | the day it was approved | nothing records it |
| `seller.cash_kept_by_the_shop` | `seller_wallets` | held | `account.move` | `collected_cash`: a seller that delivers itself holds the cash, commission of the platform in it. Only a running total is kept, with no entry for each order, so nothing can be tied to it safely. | not recorded | the money of the store | not recorded | not recorded |
| `seller.commission` | `vendor_ledger_entries` | makes a document | `account.move` | `commission_charge`, less `return_adjustment`: what the platform earned. Told as the commission invoice of an approved settlement (`legal_entity_commission_invoices`). Where none was issued nothing is told. It is the figure of the ledger and is never worked out again from the order. | the company of the entry of the ledger; none stated waits | as `VendorLedger::currenciesOf()` reads the label of the entry | the day the settlement was approved | a credit note of the same series |
| `seller.commission_given_back` | `vendor_ledger_entries` | ties to a document | `account.move` | `return_adjustment`: commission that went back with returned goods. It lowers the commission of its settlement and is no document of its own. | the company of the entry of the ledger; none stated waits | as `VendorLedger::currenciesOf()` reads the label of the entry | the day of the entry; `available_at` when it may be paid | nothing |
| `seller.discount_share` | `vendor_ledger_entries` | ties to a document | `account.move` | `discount_share`: what the platform pays the seller of a coupon or a set. The invoice of the customer carries the lower price already, so this is owed to the seller beside it and is in the bill of `seller.earning`. | the company of the entry of the ledger; none stated waits | as `VendorLedger::currenciesOf()` reads the label of the entry | the day of the entry; `available_at` when it may be paid | the same type with the other sign |
| `seller.earning` | `vendor_ledger_entries` | makes a document | `account.move` | `order_earning`: owed to the seller for goods that were theirs. Told with `seller.refund` and `seller.discount_share` as one bill of an approved settlement, before the commission, which has a paper of its own. Where the company sells, it is the purchase of the goods; where the seller does, it empties what was taken for them. Until `seller_sales` is chosen none is made. | the company of the entry of the ledger; none stated waits | as `VendorLedger::currenciesOf()` reads the label of the entry | the day of the entry; `available_at` when it may be paid | `seller.refund` |
| `seller.fee_or_adjustment` | `vendor_ledger_entries` | held | `account.move` | `shipping_fee`, `penalty`, `bonus` and `manual_adjustment`. The first three have a name and no writer today. An adjustment that only lets a payout go again (`payout_release`, `payout_failed`) is not told at all, any other waits for a person who names it. | the company of the entry of the ledger; none stated waits | as `VendorLedger::currenciesOf()` reads the label of the entry | the day of the entry; `available_at` when it may be paid | an entry with the other sign |
| `seller.free_delivery_share` | `transactions` | held | `account.move` | `free_shipping_over_order_amount`: who bore the delivery the customer did not pay. It moves the wallets and has no entry in the ledger, so the ledger does not hold all that is owed. It waits for the owner to say which of the two books decides. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | the day of delivery | nothing records it |
| `seller.payout` | `vendor_ledger_entries` | makes a document | `account.payment` | `payout` with status `paid`: money that has left. A payout, a settlement marked paid and an old withdrawal are three doors to one ledger, and the ledger entry is the one that is told. A reserved entry is no payment. | the company of the entry of the ledger; none stated waits | as `VendorLedger::currenciesOf()` reads the label of the entry | the day it was marked paid | a failed transfer |
| `seller.refund` | `vendor_ledger_entries` | ties to a document | `account.move` | `refund`: the seller gives the earning of returned goods back. It lowers the bill of its settlement (`seller.earning`), and turns it into a refund where more went back than was sold. | the company of the entry of the ledger; none stated waits | as `VendorLedger::currenciesOf()` reads the label of the entry | the day of the entry; `available_at` when it may be paid | nothing |
| `seller.settlement` | `vendor_ledger_entries` | ties to a document | `account.move` | An approved `vendor_settlements` is the day its commission invoice is told, and that invoice is the document (`seller.commission`). The earnings in it are the bill of `seller.earning`. An entry belongs to one settlement, so it is told once. What nobody settled yet is shown as open. | the company of the entry of the ledger; none stated waits | as `VendorLedger::currenciesOf()` reads the label of the entry | `approved_at`, for the period it names | a reversal; an approved settlement is frozen |
| `till.difference_at_closing` | `orders` | held | `account.move` | Counted cash less what the tickets say. The tills of the shop count no drawer and nothing records the figure today; it is there only once somebody closes a day here and types it. It is shown and never balanced by itself. | the company of the session | the currency of the session | the day that was closed | an approved entry |
| `till.sale` | `orders` | makes a document | `account.move` | A counter sale (`order_type = POS`). The scope tells it either ticket by ticket or once for a day that is over, with every ticket tied to that one document. A ticket told with its day is never an invoice of its own. | the company frozen on the order when it was placed | `orders.currency_code`; the stored amounts times `currency_rate`, both frozen | the day of the sale, by the clock of the company | a credit note for the ticket |
| `till.unsent_sale_written_off` | `pos_sale_idempotency_keys` | held | nothing | A sale a phone took money for and never sent. The server never had it, so what it says is not proof. It waits for a person who has the cash or knows where it went. | the company of the shop of the till | as the phone wrote it | the day it was written off | the sale entered by hand |
| `wallet.credit_by_hand` | `wallet_transactions` | held | `account.move` | `add_fund_by_admin`: a gift, an amends, cash received or a correction, and the entry does not say which. A person names it. A referral reward has the same word and is told apart by `referral_reward_grants`. | the company of the wallet entry; none stated waits | `wallet_transactions.currency_code`; none stated is the money of the store | the day it was credited | an approved correction |
| `wallet.spent` | `wallet_transactions` | makes a document | `account.payment` | `order_place` and `due_payment_for_order`: what the shop owed the customer pays the invoice. No cash moves and nothing is earned beside the invoice. The share in `order_payment_shares` names the same debit and is not sent beside it. | the company of the wallet entry; none stated waits | `wallet_transactions.currency_code`; none stated is the money of the store | the day of the wallet entry | `refund.into_the_wallet` |
| `wallet.top_up` | `wallet_top_ups` | makes a document | `account.payment` | Money in, and the same amount owed to the customer. Odoo lets a payment stand only against what a partner owes, so it is two: one into the journal of the gateway and one out of it into the journal of wallets, set against each other. It is no sale. The sale is the order the wallet pays later, so the amount is earned once. | the company of the wallet entry; none stated waits | `wallet_transactions.currency_code`; none stated is the money of the store | the day it was credited | an approved correction |
| `wallet.top_up_bonus` | `wallet_transactions` | makes a document | `account.move` | `admin_bonus`: money nobody paid. The owner chooses `gifts`: a cost of marketing, or a discount. One entry from that account to the wallets, when it is given. Until it is chosen none is made. | the company of the wallet entry; none stated waits | `wallet_transactions.currency_code`; none stated is the money of the store | the day it was credited | an approved correction |

### expenses

| Event | One source here | Decision | In Odoo | Why, and what keeps it from being counted twice | Company | Currency | Days | Taken back by |
|---|---|---|---|---|---|---|---|---|
| `expense.bank_deduction` | `shop_expenses` | ties to a document | `account.move` | The bank statement of Odoo holds the entry already; the expense is tied to it. | the company of `shop_expenses.country` | `shop_expenses.currency` | the day of the bank | the bank |
| `expense.between_companies` | `shop_expense_shares` | held | nothing | Two companies settle by papers the accountants make. Which papers is a question of policy, so the shop keeps their numbers and makes none. | the company of `shop_expenses.country` | `shop_expenses.currency` | the day the papers were made | the accountants |
| `expense.bill` | `shop_expenses` | makes a document | `account.move` | One bill for one approved expense, found by the mark of the shop before a second is made. | the company of `shop_expenses.country` | `shop_expenses.currency` | `issued_on` of the paper, `served_on` for the books, `due_on` | `expense.credit_note` |
| `expense.cost_of_an_order` | `operational_cost_entries` | makes a document | `account.move` | Picking, packing, storage, delivery and the like, from `OperationalCosts`. The draft entries that stand (`PKSA-COST-…`) stay the one way they are told; this part tells none. A bill for the same service replaces the estimate and is not told beside it. | the company of the scope | `operational_cost_entries.base_currency` | `period_date` | the entry that supersedes it |
| `expense.cost_of_goods` | `shop_expense_goods_parts` | held | nothing | What the goods of a purchase order would bear of a cost that brought them in. Whether it enters their value is a question of policy; the record is kept and nothing is made of it. The bill itself is `expense.bill`. | the company of `shop_expenses.country` | `shop_expense_goods_parts.currency` | `issued_on` of the expense | taking the record back |
| `expense.credit_note` | `shop_expenses` | makes a document | `account.move` | A paper of its own that takes back; the first bill is not changed. | the company of `shop_expenses.country` | `shop_expenses.currency` | `issued_on` of the paper, `served_on` for the books, `due_on` | a new bill |
| `expense.employee` | `shop_expenses` | makes a document | `hr.expense` | What an employee paid is owed to the employee; no supplier bill is made beside it. | the company of `shop_expenses.country` | `shop_expenses.currency` | `issued_on` | the refusal in Odoo before it is posted, an approved reversal after |
| `expense.further_paper` | `shop_expenses` | matched only | nothing | A card slip, a statement and a bill of one fee are three papers of one expense. | the company of `shop_expenses.country` | `shop_expenses.currency` | `issued_on` | nothing: it moves no money of its own |
| `expense.payment` | `shop_expense_payments` | matched only | nothing | The payment is entered from the bank statement in Odoo. Entering it from here too would pay the bill twice in the books. | the company of `shop_expenses.country` | `shop_expense_payments.currency` | `paid_on` | the bank |
| `expense.payroll` | `shop_expenses` | held | nothing | The wages of a month as one sum, where the owner has opened it. Their entry belongs to the payroll, so the shop makes none. | the company of `shop_expenses.country` | `shop_expenses.currency` | `issued_on` | the payroll |
| `expense.repayment` | `shop_expense_payments` | matched only | nothing | It closes what is owed to the employee and is no expense. | the company of `shop_expenses.country` | `shop_expense_payments.currency` | `paid_on` | the bank |
| `expense.service_bill` | `operational_cost_invoices` | makes a document | `account.move` | A bill of kind `service`. One `in_invoice` per provider and number; the costs it covers become what it says. This part tells none; an expense written for the same paper names it in `cost_invoice_id`. | the company of the scope | `operational_cost_invoices.currency` | `invoice_date` | a credit note of the provider |
| `expense.transfer` | `shop_expenses` | ties to a document | `account.move` | Money between two accounts of one company, or an advance, is no cost; its bank entry stands in Odoo. | the company of `shop_expenses.country` | `shop_expenses.currency` | the day of the bank | the bank |

### payments

| Event | One source here | Decision | In Odoo | Why, and what keeps it from being counted twice | Company | Currency | Days | Taken back by |
|---|---|---|---|---|---|---|---|---|
| `gateway_settlement.difference` | `payment_settlement_differences` | held | nothing | A difference is shown until there is evidence or two people agreed why. No entry is made to balance it. | the company that holds the merchant account | of the statement | the day it was found | evidence, or two people who agree why |
| `gateway_settlement.expected` | `payment_settlement_items` | matched only | nothing | What a payment should bring is an estimate and books nothing. The payment itself is entered once, by the event of the payment. | the company that holds the merchant account | of the payment | the day the payment was taken | the payment ends, or its tariff changes |
| `gateway_settlement.fee` | `payment_settlement_ties` | ties to a document | `account.move` | The real fee takes the place of the estimate in the running costs, in the same slot. Those entries, or the bill of the general settlements where it was chosen, tell it; this part does not. | the company that holds the merchant account | of the statement | the day of the line | the statement is taken back |
| `gateway_settlement.fee_tax` | `payment_settlement_ties` | held | `account.move` | Whether the tax of a fee is claimed back is a decision of tax. | the company that holds the merchant account | of the statement | the day of the line | the statement is taken back |
| `gateway_settlement.held` | `payment_settlement_ties` | matched only | nothing | Held money is still owed to the shop: no fee, no loss, and no sale when it is released. | the company that holds the merchant account | of the statement | the day it was held and the day it was let go | its release |
| `gateway_settlement.share_of_a_transfer` | `payment_settlement_shares` | matched only | nothing | How much of a transfer was for one payment. The transfer is booked once, from the line of the bank. | the company that holds the merchant account | of the statement | the day the transfer arrived | the payout is ended |
| `payment.without_an_order` | `payment_follow_ups` | held | `account.payment` | Money a gateway took and no order stands against, or a second payment of one order: two attempts that both took money, or one accepted after the order was cancelled. It is the money of the customer and no revenue. It waits until an order stands against it or a person gives it back. | the company of the orders it covered, and of `payment_gateway_accounts` where one is recorded; two companies wait | the money the gateway took: `order_payment_shares.payment_currency` | the day it was taken | the order, or the money given back |
| `refund.disputed_by_the_bank` | `myfatoorah_webhook_events` | held | `account.payment` | A chargeback. The shop keeps no record of one beyond what a gateway tells or a statement lists. It waits for the statement (`channel.statement_line`) and for a person. | the company frozen on the order when it was placed | the money of the payment it goes back to: `order_payment_returns.currency` | the day of the statement | the dispute won |

### purchases

| Event | One source here | Decision | In Odoo | Why, and what keeps it from being counted twice | Company | Currency | Days | Taken back by |
|---|---|---|---|---|---|---|---|---|
| `dropship.collected_from_customer` | `direct_collections` | held | nothing | What was collected from the customer stands apart from what we owe the supplier. Whether the two may be set off is a question of the contract and the books. | the company of the scope | `direct_collections.currency` | `happened_on` | the refund of the customer |
| `dropship.delivery` | `direct_deliveries` | matched only | `stock.move` | From the supplier to the customer. The goods never lay on a shelf of ours: no unit, no layer and no value of stock here. | the company of the scope | of the request | `happened_at` | a return to the supplier |
| `dropship.mediated_sale` | `supply_sources` | held | nothing | The shop only mediates: which document its commission needs, and to whom, is for the tax adviser to say. No purchase is ever written. | the company of the scope | of the sale | the day of the sale | a return |
| `dropship.request` | `direct_orders` | ties to a document | `purchase.order` | The order that the rule of Odoo made from the sale is tied. One is made from here only where the owner set that the shop makes it. | the company of the scope | `direct_orders.currency` | `sent_at` | cancellation |
| `dropship.supplier_cost` | `provider_fulfillments` | held | `purchase.order` | `provider_cost`: what whoever sends the goods says they cost. It is an estimate until their bill comes, and is then told as `purchase.supplier_bill`, never beside it. | the company of the scope | `provider_fulfillments.currency` | `shipped_at` | cancellation or return |
| `purchase.claim_on_supplier` | `supplier_claims` | held | nothing | What we ask back is no receivable until the supplier says so with a credit note. Whether it is accrued before is a question of the books. | the company of the scope | of the request | the day it was opened | their credit note, or giving it up |
| `purchase.goods_received` | `inventory_cost_layers` | held | `stock.picking` | Goods in stock at a cost, before their bill. Odoo books it by itself where stock is valued automatically; no entry is made from here. | the company of the scope | `inventory_cost_layers.currency` | `received_at` | a return to the supplier |
| `purchase.order` | `purchase_orders` | makes a document | `purchase.order` | An order for our own shelves, written as a request nobody has confirmed. It books nothing until goods or a bill come. | the company of the scope | `purchase_orders.currency` | `ordered_at` | cancellation |
| `purchase.supplier_bill` | `operational_cost_invoices` | makes a document | `account.move` | One `in_invoice` for each supplier and number of theirs, looked for first and written as a draft. The costs it became are never told beside it, and the estimate before it is no bill. | the company the bill was approved for; another company is refused | `operational_cost_invoices.currency` | `invoice_date` | `purchase.supplier_credit_note` |
| `purchase.supplier_credit_note` | `operational_cost_invoices` | makes a document | `account.move` | Only a note the supplier sent: one `in_refund`, tied to the bill it corrects. | the company the bill was approved for; another company is refused | `operational_cost_invoices.currency` | `invoice_date` | the supplier |
| `purchase.supplier_paid` | `supplier_money` | matched only | `account.payment` | What was given to a supplier: a top-up, a prepayment or a payment. It is made and written where the money moves. A top-up and what is paid out of it later are one outflow, and the use is no second one. | the company of the scope | `supplier_money.currency` | `happened_on` | what the supplier gives back |

### shipping

| Event | One source here | Decision | In Odoo | Why, and what keeps it from being counted twice | Company | Currency | Days | Taken back by |
|---|---|---|---|---|---|---|---|---|
| `carrier.cash_collected` | `carrier_money_lines` | matched only | nothing | What a company says it took at the doors. Each order was paid by `payment.cash_on_delivery` already, and the company holds the cash until it hands it over. The fees in the same lines are costs and go by `expense.cost_of_an_order`. | the company of the country of the account | of the line | the day the company names | the statement is taken back |
| `carrier.cash_handed_over` | `carrier_cash_movements` | ties to a document | `account.bank.statement.line` | Cash a company collected at the doors and paid over, less what it kept. It empties the clearing account of the company and is no income. Its line of the bank is in Odoo already, and a second one is never written. The sheet of a courier without a connection is the same event from another paper. | the company of the country of the account; of a sheet, the companies of the orders in it | of the transfer | the day the bank booked it | the line of the bank that undoes it, or a corrected statement |

### stock-orders

| Event | One source here | Decision | In Odoo | Why, and what keeps it from being counted twice | Company | Currency | Days | Taken back by |
|---|---|---|---|---|---|---|---|---|
| `sale.order_placed` | `orders` | matched only | `sale.order` | An order is a promise and books nothing. Its sale in Odoo is written once under the reference of the order, and the invoice is made from it where one exists. | the company of the order | `orders.currency_code` | the day it was placed | cancellation |
| `stock.cost_of_goods_sold` | `inventory_cost_consumptions` | held | `account.move` | The cost of what left. Odoo books it by itself when the stock is valued automatically, and the present draft entries of costs book it too: one of the two, chosen in the scope and never both. Until it is chosen, the present way stays. | the company of the scope | `inventory_cost_consumptions.currency` | `consumed_at` | `reversed_at`, when goods come back sound |
| `stock.value_lost_or_found` | `stock_movements` | held | `stock.move` | Counting differences, damage and expiry. The shop records pieces and no value, and Odoo values an adjustment itself, so an entry from here would be the second. | the company of the scope | not recorded | the day of the movement | the opposite movement |

### taxes

| Event | One source here | Decision | In Odoo | Why, and what keeps it from being counted twice | Company | Currency | Days | Taken back by |
|---|---|---|---|---|---|---|---|---|
| `tax.charged_on_an_order` | `order_taxes` | matched only | nothing | What the order charged, which stays as it is. It is compared with what the rules say, `tax.output`, and a difference is for a person. An order with none recorded is an order whose tax is not known here, not one without tax. | the company of the order | as the order, at the rate kept with its tax | the day of the order | `tax.output_given_back` |
| `tax.collected_by_platform` | `odoo_tax_decisions` | matched only | nothing | The marketplace owes it. It is compared with the settlement and enters no account of ours. | the company that was asked about | of the document | as the sale | a correction of its own, by the rule and the rate of the original |
| `tax.import` | `odoo_tax_decisions` | held | nothing | Duty and tax at the border come with the bill of the carrier or the customs. Until that bill is there, the amount is an estimate. | the company that was asked about | of the document | the day of the customs paper | a correction of its own, by the rule and the rate of the original |
| `tax.input` | `odoo_tax_decisions` | ties to a document | `account.move.line` | The tax of a purchase is a line of the supplier bill, with the part that may be taken back told apart. | the company that was asked about | of the document | the tax day of the bill | a correction of its own, by the rule and the rate of the original |
| `tax.output` | `odoo_tax_decisions` | ties to a document | `account.move.line` | The tax of a sale is a line of its invoice. The invoice is made once, by the documents part, with the tax decided here. | the company that was asked about | of the document | the day the company chose: of the order or of its delivery | a correction of its own, by the rule and the rate of the original |
| `tax.output_given_back` | `odoo_tax_decisions` | ties to a document | `account.move.line` | The tax of a refund is a line of its credit note, by the treatment of the sale. | the company that was asked about | of the document | the day it was given back | nothing: what is given back is not taken again |
| `tax.owed_by_a_seller` | `odoo_tax_decisions` | matched only | nothing | A seller of ours owes it. It is passed on with what the seller is paid and is no tax of the company. | the company that was asked about | of the document | as the sale | a correction of its own, by the rule and the rate of the original |
| `tax.period` | `odoo_tax_decisions` | held | nothing | Closing a tax period, paying it and the tax on profit stay with the accountant. Only their data is given. | the company that was asked about | of the document | the period of the registration | a later period, by the accountant |
| `tax.reverse_charge` | `odoo_tax_decisions` | ties to a document | `account.move.line` | Owed and taken back on the same bill by the tax of Odoo; it adds nothing to what the supplier is paid. | the company that was asked about | of the document | the tax day of the bill | a correction of its own, by the rule and the rate of the original |
| `tax.withheld` | `odoo_tax_decisions` | held | nothing | What is kept back from a payment abroad is owed to the authority. Its account and its certificate are for the accountant to settle first. | the company that was asked about | of the document | the day of the payment | a correction of its own, by the rule and the rate of the original |

## Not told, and why

Each of these needs a decision of accounting, of tax or of the owner. None is guessed.

- `auction.claim`: What the winner pays for the article. The add-on is not in this repository, so its rules cannot be read and nothing is told.
- `auction.commission`: What the owner of the article pays the platform, once for each article. A second payment is kept as `paid_again` and is money to give back, not income. The add-on is not in this repository, so its rules cannot be read and nothing is told.
- `auction.entry_fee`: What a bidder pays to take part. Whether it is earned or goes back to those who lose is not known here. The add-on is not in this repository, so its rules cannot be read and nothing is told.
- `dropship.collected_from_customer`: What was collected from the customer stands apart from what we owe the supplier. Whether the two may be set off is a question of the contract and the books.
- `dropship.mediated_sale`: The shop only mediates: which document its commission needs, and to whom, is for the tax adviser to say. No purchase is ever written.
- `dropship.supplier_cost`: `provider_cost`: what whoever sends the goods says they cost. It is an estimate until their bill comes, and is then told as `purchase.supplier_bill`, never beside it.
- `expense.between_companies`: Two companies settle by papers the accountants make. Which papers is a question of policy, so the shop keeps their numbers and makes none.
- `expense.cost_of_goods`: What the goods of a purchase order would bear of a cost that brought them in. Whether it enters their value is a question of policy; the record is kept and nothing is made of it. The bill itself is `expense.bill`.
- `expense.payroll`: The wages of a month as one sum, where the owner has opened it. Their entry belongs to the payroll, so the shop makes none.
- `gateway_settlement.difference`: A difference is shown until there is evidence or two people agreed why. No entry is made to balance it.
- `gateway_settlement.fee_tax`: Whether the tax of a fee is claimed back is a decision of tax.
- `payment.offline_transfer`: What the customer says they sent is a claim. Even when a person marked the order paid, the bank line is the proof: the payment is tied to `account.bank.statement.line`, and is registered without one only by an approval.
- `payment.without_an_order`: Money a gateway took and no order stands against, or a second payment of one order: two attempts that both took money, or one accepted after the order was cancelled. It is the money of the customer and no revenue. It waits until an order stands against it or a person gives it back.
- `purchase.claim_on_supplier`: What we ask back is no receivable until the supplier says so with a credit note. Whether it is accrued before is a question of the books.
- `purchase.goods_received`: Goods in stock at a cost, before their bill. Odoo books it by itself where stock is valued automatically; no entry is made from here.
- `refund.disputed_by_the_bank`: A chargeback. The shop keeps no record of one beyond what a gateway tells or a statement lists. It waits for the statement (`channel.statement_line`) and for a person.
- `seller.cash_kept_by_the_shop`: `collected_cash`: a seller that delivers itself holds the cash, commission of the platform in it. Only a running total is kept, with no entry for each order, so nothing can be tied to it safely.
- `seller.fee_or_adjustment`: `shipping_fee`, `penalty`, `bonus` and `manual_adjustment`. The first three have a name and no writer today. An adjustment that only lets a payout go again (`payout_release`, `payout_failed`) is not told at all, any other waits for a person who names it.
- `seller.free_delivery_share`: `free_shipping_over_order_amount`: who bore the delivery the customer did not pay. It moves the wallets and has no entry in the ledger, so the ledger does not hold all that is owed. It waits for the owner to say which of the two books decides.
- `settlement.aside`: Nobody has said yet what it is.
- `settlement.bank_fee`: It is booked while the line of the bank is reconciled in Odoo. Its account is a choice of the accountant.
- `settlement.exchange_difference`: Odoo works out its own when it reconciles. The one here is shown and not written.
- `settlement.fee_tax`: Whether the tax of a fee is claimed back is a decision of tax. Without a tax chosen for it no bill is written.
- `settlement.tax_withheld`: What the channel paid to the tax office in the name of the shop waits for its accountant.
- `stock.cost_of_goods_sold`: The cost of what left. Odoo books it by itself when the stock is valued automatically, and the present draft entries of costs book it too: one of the two, chosen in the scope and never both. Until it is chosen, the present way stays.
- `stock.value_lost_or_found`: Counting differences, damage and expiry. The shop records pieces and no value, and Odoo values an adjustment itself, so an entry from here would be the second.
- `tax.import`: Duty and tax at the border come with the bill of the carrier or the customs. Until that bill is there, the amount is an estimate.
- `tax.period`: Closing a tax period, paying it and the tax on profit stay with the accountant. Only their data is given.
- `tax.withheld`: What is kept back from a payment abroad is owed to the authority. Its account and its certificate are for the accountant to settle first.
- `till.difference_at_closing`: Counted cash less what the tickets say. The tills of the shop count no drawer and nothing records the figure today; it is there only once somebody closes a day here and types it. It is shown and never balanced by itself.
- `till.unsent_sale_written_off`: A sale a phone took money for and never sent. The server never had it, so what it says is not proof. It waits for a person who has the cash or knows where it went.
- `wallet.credit_by_hand`: `add_fund_by_admin`: a gift, an amends, cash received or a correction, and the entry does not say which. A person names it. A referral reward has the same word and is told apart by `referral_reward_grants`.

## The words of the ledgers

| Ledger | Word | Event |
|---|---|---|
| bnpl_attempt_operations.operation | `capture` | `payment.pay_later_captured` |
| bnpl_attempt_operations.operation | `cancel` | `payment.authorised` |
| bnpl_attempt_operations.operation | `refund` | `refund.through_the_gateway` |
| delivery_man_transactions.transaction_type | `deliveryman_charge` | `rider.charge_earned` |
| delivery_man_transactions.transaction_type | `cash_in_hand` | `rider.cash_handed_over` |
| loyalty_point_transactions.transaction_type | `order_place` | `points.earned` |
| loyalty_point_transactions.transaction_type | `point_to_wallet` | `points.turned_into_money` |
| loyalty_point_transactions.transaction_type | `refund_order` | `points.taken_back` |
| operational_cost_entries.cost_class | `product_cost` | `stock.cost_of_goods_sold` |
| operational_cost_entries.cost_class | `fulfillment` | `expense.cost_of_an_order` |
| operational_cost_entries.cost_class | `storage` | `expense.cost_of_an_order` |
| operational_cost_entries.cost_class | `payment_fee` | `gateway.fee` |
| operational_cost_entries.cost_class | `marketplace_fee` | `channel.fee` |
| operational_cost_entries.cost_class | `other` | `expense.cost_of_an_order` |
| profile_ledger_entries.type | `commission` | `creator.commission` |
| profile_ledger_entries.type | `reversal` | `creator.reversal` |
| profile_ledger_entries.type | `campaign_fee` | `creator.fee_or_correction` |
| profile_ledger_entries.type | `bonus` | `creator.fee_or_correction` |
| profile_ledger_entries.type | `correction` | `creator.fee_or_correction` |
| profile_ledger_entries.type | `paid` | `creator.paid` |
| transactions.payment_for | `coupon_discount` | `seller.discount_share` |
| transactions.payment_for | `set_discount` | `seller.discount_share` |
| transactions.payment_for | `referral_discount` | `promotion.referral_discount` |
| transactions.payment_for | `free_shipping_over_order_amount` | `seller.free_delivery_share` |
| vendor_ledger_entries.type | `order_earning` | `seller.earning` |
| vendor_ledger_entries.type | `commission_charge` | `seller.commission` |
| vendor_ledger_entries.type | `refund` | `seller.refund` |
| vendor_ledger_entries.type | `return_adjustment` | `seller.commission_given_back` |
| vendor_ledger_entries.type | `shipping_fee` | `seller.fee_or_adjustment` |
| vendor_ledger_entries.type | `penalty` | `seller.fee_or_adjustment` |
| vendor_ledger_entries.type | `bonus` | `seller.fee_or_adjustment` |
| vendor_ledger_entries.type | `manual_adjustment` | `seller.fee_or_adjustment` |
| vendor_ledger_entries.type | `payout` | `seller.payout` |
| vendor_ledger_entries.type | `discount_share` | `seller.discount_share` |
| wallet_transactions.transaction_type | `add_fund` | `wallet.top_up` |
| wallet_transactions.transaction_type | `add_fund_by_admin` | `wallet.credit_by_hand` |
| wallet_transactions.transaction_type | `order_refund` | `refund.into_the_wallet` |
| wallet_transactions.transaction_type | `return_order_amount_by_admin` | `refund.of_an_edit` |
| wallet_transactions.transaction_type | `loyalty_point` | `points.turned_into_money` |
| wallet_transactions.transaction_type | `order_place` | `wallet.spent` |
| wallet_transactions.transaction_type | `due_payment_for_order` | `wallet.spent` |
| what a payment was for | `digital_payment_success` | `payment.captured` |
| what a payment was for | `customer_order_edit_pay_due_amount_success` | `payment.due_of_an_edit` |
| what a payment was for | `add_fund_to_wallet_success` | `wallet.top_up` |
| what a payment was for | `auction_entry_fee_success` | `auction.entry_fee` |
| what a payment was for | `auction_claim_payment_success` | `auction.claim` |
| what a payment was for | `auction_cod_commission_success` | `auction.commission` |
| what a payment was for | `auction_commission_payment_success` | `auction.commission` |
| what is given back | `refund` | `refund.by_the_desk` |
| what is given back | `order_edit` | `refund.of_an_edit` |
| what is given back | `cancellation` | `refund.after_a_cancellation` |

## Tables that hold an amount and are not the source

| Table | A second record of |
|---|---|
| `admin_wallets` | `invoice.order_sale`, `seller.commission`, `balance.money_held_until_delivery` |
| `auction_commission_payments` | `auction.commission` |
| `auction_products` | `auction.commission` |
| `bnpl_payment_attempts` | `payment.authorised`, `payment.pay_later_captured` |
| `carrier_parcel_steps` | `carrier.cash_collected` |
| `carrier_parcels` | `expense.cost_of_an_order` |
| `carrier_statement_lines` | `carrier.cash_collected`, `carrier.cash_handed_over`, `expense.cost_of_an_order` |
| `carrier_transfer_parts` | `carrier.cash_handed_over` |
| `channel_bank_lines` | `channel.payout_received`, `settlement.bank_fee` |
| `channel_payout_parts` | `settlement.payout` |
| `channel_statement_lines` | `channel.sale`, `channel.refund` |
| `channel_statements` | `settlement.fees`, `settlement.held` |
| `coupon_redemptions` | `invoice.order_sale` |
| `coupons` | `invoice.order_sale` |
| `courier_cash_lines` | `carrier.cash_handed_over` |
| `courier_cash_statements` | `carrier.cash_handed_over` |
| `customer_market_loyalty_accounts` | `points.earned`, `points.taken_back` |
| `customer_market_wallet_accounts` | `wallet.top_up`, `wallet.spent` |
| `customer_wallet_histories` | `points.turned_into_money` |
| `customer_wallets` | `points.turned_into_money` |
| `delivery_syria_parcels` | `carrier.cash_handed_over`, `expense.cost_of_an_order` |
| `deliveryman_balances` | `rider.charge_earned`, `rider.cash_in_hand`, `rider.payout` |
| `deliveryman_wallets` | `rider.charge_earned`, `rider.cash_in_hand`, `rider.payout` |
| `direct_file_rows` | `carrier.cash_collected`, `carrier.cash_handed_over` |
| `direct_order_lines` | `dropship.request` |
| `direct_parcels` | `expense.cost_of_an_order` |
| `entrusted_errands` | `carrier.cash_collected` |
| `entrusted_parcels` | `expense.cost_of_an_order` |
| `external_order_lines` | `channel.sale` |
| `gateway_confirmations` | `payment.captured` |
| `inventory_cost_layers` | `purchase.goods_received`, `stock.cost_of_goods_sold` |
| `legal_entity_commission_invoices` | `seller.commission` |
| `money_not_handed_over` | `refund.by_the_desk`, `refund.of_an_edit`, `refund.after_a_cancellation` |
| `mtn_cash_transactions` | `payment.captured` |
| `myfatoorah_payment_attempts` | `payment.authorised`, `payment.captured` |
| `operational_cost_allocations` | `expense.cost_of_an_order` |
| `operational_cost_invoice_items` | `purchase.supplier_bill`, `expense.service_bill`, `channel.statement_line` |
| `order_details` | `invoice.order_sale`, `invoice.sale_of_a_seller` |
| `order_details_rewards` | `points.earned` |
| `order_discount_returns` | `seller.discount_share` |
| `order_discount_shares` | `seller.discount_share` |
| `order_item_commission_edits` | `seller.commission` |
| `order_item_commissions` | `seller.commission` |
| `order_payment_returns` | `refund.by_the_desk`, `refund.through_the_gateway`, `refund.into_the_wallet`, `refund.of_an_edit` |
| `order_transactions` | `invoice.order_sale`, `payment.cash_on_delivery`, `seller.earning` |
| `oto_parcels` | `expense.cost_of_an_order` |
| `payment_attempt_decisions` | `payment.without_an_order` |
| `payment_attempt_refunds` | `refund.through_the_gateway`, `refund.by_the_desk`, `refund.after_a_cancellation` |
| `payment_attempts` | `payment.authorised`, `payment.captured`, `payment.without_an_order` |
| `payment_requests` | `payment.captured`, `wallet.top_up`, `payment.due_of_an_edit`, `auction.entry_fee`, `auction.claim`, `auction.commission` |
| `paytabs_invoices` | `payment.captured` |
| `profile_commission_lines` | `creator.commission` |
| `profile_commission_movements` | `creator.commission`, `creator.reversal` |
| `profile_order_credits` | `creator.commission` |
| `profile_statements` | `creator.paid` |
| `provider_fulfillment_items` | `dropship.supplier_cost` |
| `purchase_order_items` | `purchase.order` |
| `referral_customers` | `promotion.referral_discount`, `promotion.referral_reward` |
| `refund_transactions` | `refund.by_the_desk`, `seller.refund` |
| `sales_channel_events` | `channel.payout_received` |
| `seller_wallets` | `seller.earning`, `seller.commission`, `seller.payout`, `seller.cash_kept_by_the_shop` |
| `shop_expense_company_papers` | `expense.between_companies` |
| `shop_expense_lines` | `expense.bill`, `expense.credit_note` |
| `supplier_bill_shares` | `purchase.supplier_bill`, `purchase.supplier_credit_note` |
| `supplier_bills` | `purchase.supplier_bill`, `purchase.supplier_credit_note` |
| `supplier_money_uses` | `purchase.supplier_paid` |
| `transactions` | `seller.discount_share`, `seller.free_delivery_share`, `promotion.referral_discount` |
| `users` | `wallet.top_up`, `wallet.spent`, `points.earned` |
| `vendor_payout_requests` | `seller.payout` |
| `vendor_settlements` | `seller.settlement` |
| `wholesale_order_lines` | `invoice.order_sale` |
| `withdraw_requests` | `seller.payout`, `rider.payout` |

## Tables whose figures move nothing

| Table | Why |
|---|---|
| `abandoned_cart_reminders` | A basket. Nothing is owed until it is an order. |
| `add_fund_bonus_categories` | A rule. The bonus that was given stands in `wallet_transactions.admin_bonus`. |
| `add_fund_bonus_categorieses` | The same rule under the second name one model gives it. |
| `address_cities` | Counts, places or marks. No money. |
| `admin_wallet_histories` | Nothing writes or reads it. |
| `ai_setting_logs` | Counts, places or marks. No money. |
| `ai_settings` | Counts, places or marks. No money. |
| `analytics_daily` | A figure for a report, counted from records that have events of their own. |
| `analytics_events` | A figure for a report, counted from records that have events of their own. |
| `analytics_sessions` | A figure for a report, counted from records that have events of their own. |
| `analytics_visitors` | A figure for a report, counted from records that have events of their own. |
| `api_snapshots` | Counts, places or marks. No money. |
| `approval_requests` | What a second person is asked about. The money moves where the approved change writes it. |
| `carrier_account_roads` | The most cash a company may be asked to collect on a road. A limit. |
| `carrier_parcel_units` | What the units in a parcel were sold for, for its papers. The sale stands in the order. |
| `cart_shippings` | A basket. Nothing is owed until it is an order. |
| `carts` | A basket. Nothing is owed until it is an order. |
| `category_shipping_costs` | A price or a rate offered. What was charged stands in the order. |
| `commission_rules` | A rule. What it came to stands in `order_item_commissions` and in the ledger of the seller. |
| `cross_border_shipping_rates` | A price or a rate offered. What was charged stands in the order. |
| `deal_of_the_days` | A price or a rate offered. What was charged stands in the order. |
| `delivery_syria_governorate_rates` | A price or a rate offered. What was charged stands in the order. |
| `digital_product_variations` | A price or a rate offered. What was charged stands in the order. |
| `direct_parcel_units` | What the units in a parcel were sold for, for its papers. The sale stands in the order. |
| `discount_agreements` | An agreement on shares. What it came to for an order stands in `order_discount_shares`. |
| `entrusted_parcel_units` | What the units in a parcel were sold for, for its papers. The sale stands in the order. |
| `exchange_rate_logs` | The history of a price or a rate. The rate an order was made at is frozen in the order. |
| `flash_deal_products` | A price or a rate offered. What was charged stands in the order. |
| `geo_country_levels` | Counts, places or marks. No money. |
| `geo_places` | Counts, places or marks. No money. |
| `inventory_location_balances` | Pieces, not money. Their value stands in `inventory_cost_consumptions`. |
| `inventory_pools` | A rule. What it came to stands where it was applied. |
| `inventory_source_policies` | A rule. What it came to stands where it was applied. |
| `legal_entities` | The company itself: its numbers are names, not amounts. |
| `odoo_approvals` | The amount a person allowed a document to be posted for. The document moves the money. |
| `odoo_documents` | Where a document stands in Odoo. The money stands in the order, the refund or the ledger the document was made of. |
| `odoo_matching_closing_items` | A comparison of records that have events of their own. |
| `odoo_matching_items` | A comparison of records that have events of their own. |
| `odoo_matching_limits` | How much of rounding may stand between two records. A limit. |
| `odoo_matching_shares` | A comparison of records that have events of their own. |
| `odoo_reconciliations` | A comparison of records that have events of their own. |
| `odoo_tax_rules` | A rule. What it came to stands in `odoo_tax_decisions`. |
| `odoo_trade_packs` | How many pieces a pack holds. No money. |
| `odoo_trade_price_rules` | A price or a rate offered. What was charged stands in the order. |
| `odoo_trade_units` | The ratio of two units. No money. |
| `operational_cost_reconciliations` | A comparison of records that have events of their own. |
| `oto_parcel_units` | What the units in a parcel were sold for, for its papers. The sale stands in the order. |
| `packing_units` | What a packed unit weighs. No money. |
| `pay_plan_papers` | What a provider says of its instalments. The customer owes them to the provider, so they are no events of the shop. |
| `payment_account_assignments` | Limits by which a way of paying is offered. |
| `payment_account_ways` | Limits by which a way of paying is offered. |
| `payment_routing_rules` | Limits by which a way of paying is offered. |
| `payment_settlement_tariffs` | The prices of a gateway, by its contract. What a payment cost stands in `payment_settlement_ties`. |
| `product_card_offers` | A price or a rate offered. What was charged stands in the order. |
| `product_metrics` | A figure for a report, counted from records that have events of their own. |
| `product_price_changes` | The history of a price or a rate. The rate an order was made at is frozen in the order. |
| `product_stocks` | A price or a rate offered. What was charged stands in the order. |
| `product_works` | Counts, places or marks. No money. |
| `products` | A price or a rate offered. What was charged stands in the order. |
| `profile_commission_rules` | A rule. What it came to stands in the ledger of the person. |
| `provider_catalog_items` | A price or a rate offered. What was charged stands in the order. |
| `provider_city_sync_runs` | Counts, places or marks. No money. |
| `provider_price_changes` | The history of a price or a rate. The rate an order was made at is frozen in the order. |
| `provider_product_mappings` | A price or a rate offered. What was charged stands in the order. |
| `reviews` | Counts, places or marks. No money. |
| `sales_channel_product_mappings` | A price or a rate offered. What was charged stands in the order. |
| `seller_bulk_jobs` | Counts, places or marks. No money. |
| `seller_insights` | A figure for a report, counted from records that have events of their own. |
| `seller_pricing_policies` | A rule. What it came to stands where it was applied. |
| `seller_sla_breaches` | A figure for a report, counted from records that have events of their own. |
| `seller_wallet_histories` | Nothing writes or reads it. |
| `sellers` | A rule. What it came to stands where it was applied. |
| `shipping_methods` | A price or a rate offered. What was charged stands in the order. |
| `shipping_rule_drafts` | A price or a rate offered. What was charged stands in the order. |
| `shipping_zones` | A price or a rate offered. What was charged stands in the order. |
| `shop_expense_budgets` | What may be spent. A plan. |
| `shop_expense_contracts` | What a draft of the next period begins with. Nothing is owed until a paper is approved. |
| `shop_expense_rules` | From which amount on whose approval is needed. |
| `stock_clearance_products` | A price or a rate offered. What was charged stands in the order. |
| `stock_clearance_setups` | A price or a rate offered. What was charged stands in the order. |
| `supply_agreements` | A rule: who sells the goods and at what commission. What it came to stands in the lines of the sale. |
| `taxes` | A rule. What it came to stands where it was applied. |
| `telemetry_daily` | A figure for a report, counted from records that have events of their own. |
| `wholesale_groups` | A rule. What it came to stands where it was applied. |
| `wholesale_prices` | A price or a rate offered. What was charged stands in the order. |

## Looked for and not found in the shop

Gift cards, vouchers bought for money, cash back, paid subscriptions (`subscriptions` is the newsletter), instalments the shop itself grants, bad debts and discounts for paying early, exchange differences, transfers between two companies, taxes withheld, a cash drawer that is counted. None has a table or a service here. The first that is built fails the guard until it has a line above.
