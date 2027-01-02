<?php

namespace App\Services\Odoo\Documents\Register;

use App\Enums\Bnpl\Operation;
use App\Enums\Odoo\FinancialDecision as Decision;
use App\Enums\Odoo\OdooDomain as Domain;
use App\Models\Profile\ProfileLedgerEntry;
use App\Models\VendorLedgerEntry;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;
use App\Services\Refund\GivenBack;

/** The events of invoices, credit notes, payments, refunds, balances, tills, commissions and dues. Nothing here sends anything: it says what each of them is. */
final class DocumentEvents implements DeclaresFinancialEvents, StatesFactsOfEvents, NamesMoneyPlaces, NamesLedgerWords
{
    private const COMPANY_OF_THE_ORDER = 'the company frozen on the order when it was placed';

    private const CURRENCY_OF_THE_ORDER = '`orders.currency_code`; the stored amounts times `currency_rate`, both frozen';

    private const COMPANY_OF_THE_LEDGER = 'the company of the entry of the ledger; none stated waits';

    private const CURRENCY_OF_THE_LEDGER = 'as `VendorLedger::currenciesOf()` reads the label of the entry';

    private const COMPANY_OF_A_PERSON = 'the company of the entry; an entry by hand carries 0 and waits for a company';

    private const COMPANY_OF_THE_WALLET = 'the company of the wallet entry; none stated waits';

    private const CURRENCY_OF_THE_WALLET = '`wallet_transactions.currency_code`; none stated is the money of the store';

    private const COMPANY_OF_THE_PAYMENT = 'the company of the orders it covered, and of `payment_gateway_accounts` where one is recorded; two companies wait';

    private const CURRENCY_OF_THE_PAYMENT = 'the money the gateway took: `order_payment_shares.payment_currency`';

    public function kinds(): array
    {
        return array_map(static fn (EventRow $row): FinancialEventKind => $row->kind, $this->rows());
    }

    public function facts(): array
    {
        return collect($this->rows())->mapWithKeys(static fn (EventRow $row): array => [$row->kind->code => $row->facts])->all();
    }

    public function recordsBesideTheSource(): array
    {
        return [
            'order_details' => ['invoice.order_sale', 'invoice.sale_of_a_seller'],
            'order_transactions' => ['invoice.order_sale', 'payment.cash_on_delivery', 'seller.earning'],
            'transactions' => ['seller.discount_share', 'seller.free_delivery_share', 'promotion.referral_discount'],
            'admin_wallets' => ['invoice.order_sale', 'seller.commission', 'balance.money_held_until_delivery'],
            'seller_wallets' => ['seller.earning', 'seller.commission', 'seller.payout', 'seller.cash_kept_by_the_shop'],
            'order_item_commissions' => ['seller.commission'],
            'order_item_commission_edits' => ['seller.commission'],
            'order_discount_shares' => ['seller.discount_share'],
            'order_discount_returns' => ['seller.discount_share'],
            'wholesale_order_lines' => ['invoice.order_sale'],
            'coupon_redemptions' => ['invoice.order_sale'],
            'coupons' => ['invoice.order_sale'],
            'refund_transactions' => ['refund.by_the_desk', 'seller.refund'],
            'money_not_handed_over' => ['refund.by_the_desk', 'refund.of_an_edit', 'refund.after_a_cancellation'],
            'order_payment_returns' => ['refund.by_the_desk', 'refund.through_the_gateway', 'refund.into_the_wallet', 'refund.of_an_edit'],
            'payment_requests' => ['payment.captured', 'wallet.top_up', 'payment.due_of_an_edit', 'auction.entry_fee', 'auction.claim', 'auction.commission'],
            'myfatoorah_payment_attempts' => ['payment.authorised', 'payment.captured'],
            'bnpl_payment_attempts' => ['payment.authorised', 'payment.pay_later_captured'],
            'payment_attempts' => ['payment.authorised', 'payment.captured', 'payment.without_an_order'],
            'payment_attempt_decisions' => ['payment.without_an_order'],
            'payment_attempt_refunds' => ['refund.through_the_gateway', 'refund.by_the_desk', 'refund.after_a_cancellation'],
            'paytabs_invoices' => ['payment.captured'],
            'mtn_cash_transactions' => ['payment.captured'],
            'gateway_confirmations' => ['payment.captured'],
            'users' => ['wallet.top_up', 'wallet.spent', 'points.earned'],
            'customer_market_wallet_accounts' => ['wallet.top_up', 'wallet.spent'],
            'customer_market_loyalty_accounts' => ['points.earned', 'points.taken_back'],
            'customer_wallets' => ['points.turned_into_money'],
            'customer_wallet_histories' => ['points.turned_into_money'],
            'order_details_rewards' => ['points.earned'],
            'referral_customers' => ['promotion.referral_discount', 'promotion.referral_reward'],
            'legal_entity_commission_invoices' => ['seller.commission'],
            'vendor_settlements' => ['seller.settlement'],
            'vendor_payout_requests' => ['seller.payout'],
            'withdraw_requests' => ['seller.payout', 'rider.payout'],
            'deliveryman_wallets' => ['rider.charge_earned', 'rider.cash_in_hand', 'rider.payout'],
            'deliveryman_balances' => ['rider.charge_earned', 'rider.cash_in_hand', 'rider.payout'],
            'profile_commission_lines' => ['creator.commission'],
            'profile_commission_movements' => ['creator.commission', 'creator.reversal'],
            'profile_order_credits' => ['creator.commission'],
            'profile_statements' => ['creator.paid'],
            'auction_commission_payments' => ['auction.commission'],
            'auction_products' => ['auction.commission'],
        ];
    }

    public function holdNoMovement(): array
    {
        return [
            'commission_rules' => 'A rule. What it came to stands in `order_item_commissions` and in the ledger of the seller.',
            'profile_commission_rules' => 'A rule. What it came to stands in the ledger of the person.',
            'discount_agreements' => 'An agreement on shares. What it came to for an order stands in `order_discount_shares`.',
            'add_fund_bonus_categories' => 'A rule. The bonus that was given stands in `wallet_transactions.admin_bonus`.',
            'add_fund_bonus_categorieses' => 'The same rule under the second name one model gives it.',
            ...array_fill_keys(['payment_routing_rules', 'payment_account_assignments', 'payment_account_ways'], 'Limits by which a way of paying is offered.'),
            'pay_plan_papers' => 'What a provider says of its instalments. The customer owes them to the provider, so they are no events of the shop.',
            'admin_wallet_histories' => 'Nothing writes or reads it.',
            'seller_wallet_histories' => 'Nothing writes or reads it.',
            'approval_requests' => 'What a second person is asked about. The money moves where the approved change writes it.',
            'odoo_approvals' => 'The amount a person allowed a document to be posted for. The document moves the money.',
            'odoo_documents' => 'Where a document stands in Odoo. The money stands in the order, the refund or the ledger the document was made of.',
            'legal_entities' => 'The company itself: its numbers are names, not amounts.',
        ];
    }

    public function words(): array
    {
        return [
            'vendor_ledger_entries.type' => [
                VendorLedgerEntry::TYPE_ORDER_EARNING => 'seller.earning',
                VendorLedgerEntry::TYPE_COMMISSION_CHARGE => 'seller.commission',
                VendorLedgerEntry::TYPE_REFUND => 'seller.refund',
                VendorLedgerEntry::TYPE_RETURN_ADJUSTMENT => 'seller.commission_given_back',
                VendorLedgerEntry::TYPE_SHIPPING_FEE => 'seller.fee_or_adjustment',
                VendorLedgerEntry::TYPE_PENALTY => 'seller.fee_or_adjustment',
                VendorLedgerEntry::TYPE_BONUS => 'seller.fee_or_adjustment',
                VendorLedgerEntry::TYPE_MANUAL_ADJUSTMENT => 'seller.fee_or_adjustment',
                VendorLedgerEntry::TYPE_PAYOUT => 'seller.payout',
                VendorLedgerEntry::TYPE_DISCOUNT_SHARE => 'seller.discount_share',
            ],
            'profile_ledger_entries.type' => [
                ProfileLedgerEntry::COMMISSION => 'creator.commission',
                ProfileLedgerEntry::REVERSAL => 'creator.reversal',
                ProfileLedgerEntry::CAMPAIGN_FEE => 'creator.fee_or_correction',
                ProfileLedgerEntry::BONUS => 'creator.fee_or_correction',
                ProfileLedgerEntry::CORRECTION => 'creator.fee_or_correction',
                ProfileLedgerEntry::PAID => 'creator.paid',
            ],
            'what is given back' => [
                GivenBack::BY_THE_DESK => 'refund.by_the_desk',
                GivenBack::ON_AN_EDIT => 'refund.of_an_edit',
                GivenBack::ON_CANCELLATION => 'refund.after_a_cancellation',
            ],
            'bnpl_attempt_operations.operation' => [
                Operation::Capture->value => 'payment.pay_later_captured',
                Operation::Cancel->value => 'payment.authorised',
                Operation::Refund->value => 'refund.through_the_gateway',
            ],
            'wallet_transactions.transaction_type' => [
                'add_fund' => 'wallet.top_up',
                'add_fund_by_admin' => 'wallet.credit_by_hand',
                'order_refund' => 'refund.into_the_wallet',
                'return_order_amount_by_admin' => 'refund.of_an_edit',
                'loyalty_point' => 'points.turned_into_money',
                'order_place' => 'wallet.spent',
                'due_payment_for_order' => 'wallet.spent',
            ],
            'loyalty_point_transactions.transaction_type' => [
                'order_place' => 'points.earned',
                'point_to_wallet' => 'points.turned_into_money',
                'refund_order' => 'points.taken_back',
            ],
            'delivery_man_transactions.transaction_type' => [
                'deliveryman_charge' => 'rider.charge_earned',
                'cash_in_hand' => 'rider.cash_handed_over',
            ],
            'transactions.payment_for' => [
                'coupon_discount' => 'seller.discount_share',
                'set_discount' => 'seller.discount_share',
                'referral_discount' => 'promotion.referral_discount',
                'free_shipping_over_order_amount' => 'seller.free_delivery_share',
            ],
            'what a payment was for' => [
                'digital_payment_success' => 'payment.captured',
                'customer_order_edit_pay_due_amount_success' => 'payment.due_of_an_edit',
                'add_fund_to_wallet_success' => 'wallet.top_up',
                'auction_entry_fee_success' => 'auction.entry_fee',
                'auction_claim_payment_success' => 'auction.claim',
                'auction_cod_commission_success' => 'auction.commission',
                'auction_commission_payment_success' => 'auction.commission',
            ],
        ];
    }

    /** @return list<EventRow> */
    private function rows(): array
    {
        return [
            ...$this->invoices(),
            ...$this->payments(),
            ...$this->refunds(),
            ...$this->balances(),
            ...$this->sellers(),
            ...$this->people(),
            ...$this->riders(),
            ...$this->auctions(),
        ];
    }

    /** @return list<EventRow> */
    private function invoices(): array
    {
        $ofTheOrder = ['company' => self::COMPANY_OF_THE_ORDER, 'currency' => self::CURRENCY_OF_THE_ORDER];

        return [
            new EventRow(...$ofTheOrder, code: 'invoice.order_sale', domain: Domain::Invoicing, source: 'orders', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: 'One `out_invoice` for one order that is a sale (paid or delivered, `InvoiceNumberAllocator::isDue()`). An invoice Odoo made from the sales order, or one a marketplace issued, is tied and none is made. The rows in `order_transactions` and the wallets of the platform are copies of the same sale and are never sent.',
                dates: 'invoice: the day of its number, else of payment or delivery; due: by the terms of the journal; tax: as the tax decision says', takenBackBy: 'a credit note, never an edit of a posted invoice'),
            new EventRow(...$ofTheOrder, code: 'invoice.official_number', domain: Domain::Invoicing, source: 'legal_entity_invoice_numbers', decision: Decision::TiesToADocument, odooModel: 'account.move',
                why: 'The number of the paper the shop itself issues. It stands as the reference of the one invoice. Where Odoo issues, the number of Odoo comes back and the shop gives none.',
                dates: '`allocated_at`', takenBackBy: 'a number is never given twice nor taken back'),
            new EventRow(...$ofTheOrder, code: 'invoice.sale_of_a_seller', domain: Domain::Invoicing, source: 'orders', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: 'An order whose goods belong to a seller of the marketplace (`seller_is = seller`). The owner chooses `seller_sales` for the scope, and may for one seller: `principal` makes the invoice of a sale of our own; `agent` makes an `out_receipt`, in which what is passed on to the seller carries no tax and only the delivery the company makes is its sale. Until it is chosen none is made.',
                dates: 'as for a sale of our own', takenBackBy: 'as for a sale of our own'),
            new EventRow(...$ofTheOrder, code: 'invoice.edit_of_an_order', domain: Domain::Invoicing, source: 'order_edit_histories', decision: Decision::TiesToADocument, odooModel: 'account.move',
                why: 'An edit changes the one invoice while it is a draft. Once it is posted the difference waits for an approved credit note or a further invoice. The shop prints an edited invoice again under its number, so no credit note of the shop exists for an edit and none is looked for.',
                dates: 'the day of the edit', takenBackBy: 'the next edit'),
            new EventRow(...$ofTheOrder, code: 'credit_note.refund', domain: Domain::Returns, source: 'refund_requests', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: 'One `out_refund`, tied to the invoice, for a refund the desk granted. It is neither the goods coming back nor the money going out: both have events of their own. A credit note Odoo made from the return is tied.',
                dates: 'the day the refund was granted', takenBackBy: 'an approved reversal of the note'),
            new EventRow(...$ofTheOrder, code: 'credit_note.cancellation', domain: Domain::Returns, source: 'orders', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: 'An order that was invoiced and then cancelled: what its invoice still holds after earlier notes. An order cancelled before it was invoiced has no invoice and needs none.',
                dates: 'the day of the cancellation', takenBackBy: 'a new sale, never the old invoice opened again'),
            new EventRow(...$ofTheOrder, code: 'credit_note.official_number', domain: Domain::Returns, source: 'legal_entity_credit_notes', decision: Decision::TiesToADocument, odooModel: 'account.move',
                why: 'The number of the note the shop itself issues for one refund (`source_type`, `source_id`). It is the reference of the one credit note of that refund.',
                dates: '`allocated_at`', takenBackBy: 'a number is never taken back'),
            new EventRow(...$ofTheOrder, code: 'return.exchange', domain: Domain::Returns, source: 'refund_requests', decision: Decision::MatchedOnly, odooModel: null,
                why: 'Another article in the place of the money (`exchange_order_id`): the second order costs nothing. Goods move and belong to the stock; no amount does.',
                dates: 'the day it was agreed', takenBackBy: 'the refund the shop gives instead'),
            new EventRow(...$ofTheOrder, code: 'till.sale', domain: Domain::Invoicing, source: 'orders', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: 'A counter sale (`order_type = POS`). The scope tells it either ticket by ticket or once for a day that is over, with every ticket tied to that one document. A ticket told with its day is never an invoice of its own.',
                dates: 'the day of the sale, by the clock of the company', takenBackBy: 'a credit note for the ticket'),
            new EventRow(code: 'till.unsent_sale_written_off', domain: Domain::Invoicing, source: 'pos_sale_idempotency_keys', decision: Decision::HeldWithAReason, odooModel: null,
                why: 'A sale a phone took money for and never sent. The server never had it, so what it says is not proof. It waits for a person who has the cash or knows where it went.',
                company: 'the company of the shop of the till', currency: 'as the phone wrote it', dates: 'the day it was written off', takenBackBy: 'the sale entered by hand'),
            new EventRow(code: 'till.difference_at_closing', domain: Domain::Payments, source: 'orders', decision: Decision::HeldWithAReason, odooModel: 'account.move',
                why: 'Counted cash less what the tickets say. The tills of the shop count no drawer and nothing records the figure today; it is there only once somebody closes a day here and types it. It is shown and never balanced by itself.',
                company: 'the company of the session', currency: 'the currency of the session', dates: 'the day that was closed', takenBackBy: 'an approved entry'),
        ];
    }

    /** @return list<EventRow> */
    private function payments(): array
    {
        $ofThePayment = ['company' => self::COMPANY_OF_THE_PAYMENT, 'currency' => self::CURRENCY_OF_THE_PAYMENT];
        $ofTheOrder = ['company' => self::COMPANY_OF_THE_ORDER, 'currency' => self::CURRENCY_OF_THE_ORDER];

        return [
            new EventRow(...$ofThePayment, code: 'payment.authorised', domain: Domain::Payments, source: 'bnpl_payment_attempts', decision: Decision::MatchedOnly, odooModel: null,
                why: 'A promise or a hold on a card. No money has moved, so nothing is booked; it is shown until it is captured or let go.',
                dates: '`authorised_at`, `expires_at`', takenBackBy: 'release or expiry'),
            new EventRow(...$ofThePayment, code: 'payment.captured', domain: Domain::Payments, source: 'order_payment_shares', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: 'Money a gateway took: one payment in the clearing journal of the gateway, however many orders it covered and however often the gateway told it. The bank is not touched until the transfer arrives, which is `channel.payout_received`.',
                dates: 'the day it was taken', takenBackBy: '`refund.through_the_gateway`'),
            new EventRow(...$ofThePayment, code: 'payment.pay_later_captured', domain: Domain::Payments, source: 'bnpl_attempt_operations', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: 'A capture of a purchase in instalments. The provider owes the whole amount to the shop and the customer owes the provider: the instalments are no events of the shop.',
                dates: '`settled_at`', takenBackBy: 'the operation `refund` of the same attempt'),
            new EventRow(...$ofTheOrder, code: 'payment.cash_on_delivery', domain: Domain::Payments, source: 'orders', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: 'Cash taken at the door when the order was delivered. It pays the invoice in the journal of whoever holds the cash. That the courier hands it over later is a transfer between journals and no second payment.',
                dates: 'the day of delivery', takenBackBy: 'a refund, or a correction of the delivery'),
            new EventRow(...$ofTheOrder, code: 'payment.offline_transfer', domain: Domain::Payments, source: 'offline_payments', decision: Decision::HeldWithAReason, odooModel: 'account.payment',
                why: 'What the customer says they sent is a claim. Even when a person marked the order paid, the bank line is the proof: the payment is tied to `account.bank.statement.line`, and is registered without one only by an approval.',
                dates: 'the day the order was marked paid', takenBackBy: 'the approval withdrawn before posting, a reversal after'),
            new EventRow(...$ofTheOrder, code: 'payment.due_of_an_edit', domain: Domain::Payments, source: 'order_edit_histories', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: 'The amount an edit left to pay, once it is paid. It has a row of its own in `order_payment_shares` when a gateway or the wallet paid it, and is then read from there and not from the edit.',
                dates: 'the day it was paid', takenBackBy: 'a refund'),
            new EventRow(...$ofTheOrder, code: 'payment.at_the_till', domain: Domain::Payments, source: 'orders', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: 'Cash or card at the counter, for the ticket or once for the session as `till.sale` is told. The amount is the sale, not `paid_amount`, which includes the change that was given back.',
                dates: 'the day of the sale', takenBackBy: 'a refund'),
            new EventRow(...$ofThePayment, part: 'payments', code: 'payment.without_an_order', domain: Domain::Payments, source: 'payment_follow_ups', decision: Decision::HeldWithAReason, odooModel: 'account.payment',
                why: 'Money a gateway took and no order stands against, or a second payment of one order: two attempts that both took money, or one accepted after the order was cancelled. It is the money of the customer and no revenue. It waits until an order stands against it or a person gives it back.',
                dates: 'the day it was taken', takenBackBy: 'the order, or the money given back'),
        ];
    }

    /** @return list<EventRow> */
    private function refunds(): array
    {
        $ofTheOrder = ['company' => self::COMPANY_OF_THE_ORDER, 'currency' => 'the money of the payment it goes back to: `order_payment_returns.currency`'];

        return [
            new EventRow(...$ofTheOrder, code: 'refund.by_the_desk', domain: Domain::Returns, source: 'refund_requests', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: 'Money the desk gave in cash or by hand. Marked `digitally_paid` it is the same money as the refund of the gateway and is told once, as that one.',
                dates: 'the day it was marked paid', takenBackBy: 'an approved reversal'),
            new EventRow(...$ofTheOrder, code: 'refund.through_the_gateway', domain: Domain::Returns, source: 'myfatoorah_refunds', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: 'Money the gateway confirmed to have sent back (also `bnpl_attempt_operations` with `refund`, and `payment_attempt_refunds`). Requested is not sent. One that names no request of the desk is told as money that left and corrects no invoice; beside a refund by hand of the same amount the two are one, and beside one of another amount it waits for a person. Nothing read from Odoo ever asks a gateway for it.',
                dates: '`executed_at`, `heard_at`', takenBackBy: 'the gateway saying it came back'),
            new EventRow(company: self::COMPANY_OF_THE_WALLET, currency: self::CURRENCY_OF_THE_WALLET, code: 'refund.into_the_wallet', domain: Domain::Returns, source: 'wallet_transactions', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: '`order_refund`: the shop owes the customer the amount in their wallet and no cash leaves. It settles the credit note in the journal of the wallet.',
                dates: 'the day of the wallet entry', takenBackBy: 'spending it, or an approved correction'),
            new EventRow(...$ofTheOrder, code: 'refund.of_an_edit', domain: Domain::Returns, source: 'order_edit_histories', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: 'What an edit left to give back, once it was given. In the wallet it is `return_order_amount_by_admin`, by hand it is `manually`; one of the two rows is told, by the way that was used.',
                dates: 'the day it was given', takenBackBy: 'the next edit'),
            new EventRow(...$ofTheOrder, code: 'refund.after_a_cancellation', domain: Domain::Returns, source: 'cancellation_returns', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: 'Money of a cancelled order that a person gave back outside the shop and wrote down. A cancellation that paid the wallet has a wallet entry instead, and the two exclude each other.',
                dates: 'the day it was written down', takenBackBy: 'an approved reversal'),
            new EventRow(...$ofTheOrder, part: 'payments', code: 'refund.disputed_by_the_bank', domain: Domain::Returns, source: 'myfatoorah_webhook_events', decision: Decision::HeldWithAReason, odooModel: 'account.payment',
                why: 'A chargeback. The shop keeps no record of one beyond what a gateway tells or a statement lists. It waits for the statement (`channel.statement_line`) and for a person.',
                dates: 'the day of the statement', takenBackBy: 'the dispute won'),
        ];
    }

    /** @return list<EventRow> */
    private function balances(): array
    {
        $ofTheWallet = ['company' => self::COMPANY_OF_THE_WALLET, 'currency' => self::CURRENCY_OF_THE_WALLET];
        $ofThePoints = ['company' => 'the company of the points entry; none stated waits', 'currency' => 'points have none; their worth is of the scope'];

        return [
            new EventRow(...$ofTheWallet, code: 'wallet.top_up', domain: Domain::Payments, source: 'wallet_top_ups', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: 'Money in, and the same amount owed to the customer. Odoo lets a payment stand only against what a partner owes, so it is two: one into the journal of the gateway and one out of it into the journal of wallets, set against each other. It is no sale. The sale is the order the wallet pays later, so the amount is earned once.',
                dates: 'the day it was credited', takenBackBy: 'an approved correction'),
            new EventRow(...$ofTheWallet, code: 'wallet.top_up_bonus', domain: Domain::Payments, source: 'wallet_transactions', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: '`admin_bonus`: money nobody paid. The owner chooses `gifts`: a cost of marketing, or a discount. One entry from that account to the wallets, when it is given. Until it is chosen none is made.',
                dates: 'the day it was credited', takenBackBy: 'an approved correction'),
            new EventRow(...$ofTheWallet, code: 'wallet.credit_by_hand', domain: Domain::Payments, source: 'wallet_transactions', decision: Decision::HeldWithAReason, odooModel: 'account.move',
                why: '`add_fund_by_admin`: a gift, an amends, cash received or a correction, and the entry does not say which. A person names it. A referral reward has the same word and is told apart by `referral_reward_grants`.',
                dates: 'the day it was credited', takenBackBy: 'an approved correction'),
            new EventRow(...$ofTheWallet, code: 'wallet.spent', domain: Domain::Payments, source: 'wallet_transactions', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: '`order_place` and `due_payment_for_order`: what the shop owed the customer pays the invoice. No cash moves and nothing is earned beside the invoice. The share in `order_payment_shares` names the same debit and is not sent beside it.',
                dates: 'the day of the wallet entry', takenBackBy: '`refund.into_the_wallet`'),
            new EventRow(...$ofTheWallet, code: 'balance.money_held_until_delivery', domain: Domain::Payments, source: 'order_transactions', decision: Decision::MatchedOnly, odooModel: null,
                why: '`admin_wallets.pending_amount`: the shop\'s own view of paid orders that are not delivered. The payment and the invoice say it already.',
                dates: 'from checkout to delivery', takenBackBy: 'delivery or cancellation'),
            new EventRow(...$ofThePoints, code: 'points.earned', domain: Domain::Payments, source: 'loyalty_point_transactions', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: '`order_place` in the book of points. The owner chooses `points`: `when_earned` makes one entry at the worth of a point that was chosen; `when_used` tells nothing here, and the discount is given when they are turned into money. Until it is chosen none is made.',
                dates: 'the day they were credited', takenBackBy: '`points.taken_back`'),
            new EventRow(...$ofThePoints, code: 'points.taken_back', domain: Domain::Payments, source: 'loyalty_point_transactions', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: '`refund_order`: points of goods that came back. The opposite entry of `points.earned`, where that one is made.',
                dates: 'the day of the refund', takenBackBy: 'nothing'),
            new EventRow(...$ofTheWallet, code: 'points.turned_into_money', domain: Domain::Payments, source: 'wallet_transactions', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: '`loyalty_point` in the wallet and `point_to_wallet` in the points are the two sides of one event: the wallet entry is the source. One entry to the wallets, from what was put aside for points or from the discounts, by the choice of `points.earned`.',
                dates: 'the day it was credited', takenBackBy: 'an approved correction'),
            new EventRow(...$ofTheWallet, code: 'promotion.referral_reward', domain: Domain::Payments, source: 'referral_reward_grants', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: 'A wallet credit for bringing a customer, once for each pair. It follows the choice of `wallet.top_up_bonus`.',
                dates: 'the day of the grant', takenBackBy: 'an approved correction'),
            new EventRow(company: self::COMPANY_OF_THE_ORDER, currency: self::CURRENCY_OF_THE_ORDER, code: 'promotion.referral_discount', domain: Domain::Invoicing, source: 'orders', decision: Decision::MatchedOnly, odooModel: null,
                why: '`refer_and_earn_discount` has lowered the invoice already. The row `referral_discount` in `transactions` says who bore it and is no second cost.',
                dates: 'the day of the order', takenBackBy: 'the refund of the order'),
        ];
    }

    /** @return list<EventRow> */
    private function sellers(): array
    {
        $ofTheLedger = ['company' => self::COMPANY_OF_THE_LEDGER, 'currency' => self::CURRENCY_OF_THE_LEDGER, 'source' => 'vendor_ledger_entries', 'domain' => Domain::Commissions];
        $day = 'the day of the entry; `available_at` when it may be paid';

        return [
            new EventRow(...$ofTheLedger, code: 'seller.earning', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: '`order_earning`: owed to the seller for goods that were theirs. Told with `seller.refund` and `seller.discount_share` as one bill of an approved settlement, before the commission, which has a paper of its own. Where the company sells, it is the purchase of the goods; where the seller does, it empties what was taken for them. Until `seller_sales` is chosen none is made.',
                dates: $day, takenBackBy: '`seller.refund`'),
            new EventRow(...$ofTheLedger, code: 'seller.commission', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: '`commission_charge`, less `return_adjustment`: what the platform earned. Told as the commission invoice of an approved settlement (`legal_entity_commission_invoices`). Where none was issued nothing is told. It is the figure of the ledger and is never worked out again from the order.',
                dates: 'the day the settlement was approved', takenBackBy: 'a credit note of the same series'),
            new EventRow(...$ofTheLedger, code: 'seller.refund', decision: Decision::TiesToADocument, odooModel: 'account.move',
                why: '`refund`: the seller gives the earning of returned goods back. It lowers the bill of its settlement (`seller.earning`), and turns it into a refund where more went back than was sold.',
                dates: $day, takenBackBy: 'nothing'),
            new EventRow(...$ofTheLedger, code: 'seller.commission_given_back', decision: Decision::TiesToADocument, odooModel: 'account.move',
                why: '`return_adjustment`: commission that went back with returned goods. It lowers the commission of its settlement and is no document of its own.',
                dates: $day, takenBackBy: 'nothing'),
            new EventRow(...$ofTheLedger, code: 'seller.discount_share', decision: Decision::TiesToADocument, odooModel: 'account.move',
                why: '`discount_share`: what the platform pays the seller of a coupon or a set. The invoice of the customer carries the lower price already, so this is owed to the seller beside it and is in the bill of `seller.earning`.',
                dates: $day, takenBackBy: 'the same type with the other sign'),
            new EventRow(code: 'seller.free_delivery_share', domain: Domain::Commissions, source: 'transactions', decision: Decision::HeldWithAReason, odooModel: 'account.move',
                why: '`free_shipping_over_order_amount`: who bore the delivery the customer did not pay. It moves the wallets and has no entry in the ledger, so the ledger does not hold all that is owed. It waits for the owner to say which of the two books decides.',
                company: self::COMPANY_OF_THE_ORDER, currency: self::CURRENCY_OF_THE_ORDER, dates: 'the day of delivery', takenBackBy: 'nothing records it'),
            new EventRow(...$ofTheLedger, code: 'seller.fee_or_adjustment', decision: Decision::HeldWithAReason, odooModel: 'account.move',
                why: '`shipping_fee`, `penalty`, `bonus` and `manual_adjustment`. The first three have a name and no writer today. An adjustment that only lets a payout go again (`payout_release`, `payout_failed`) is not told at all, any other waits for a person who names it.',
                dates: $day, takenBackBy: 'an entry with the other sign'),
            new EventRow(...$ofTheLedger, code: 'seller.settlement', decision: Decision::TiesToADocument, odooModel: 'account.move',
                why: 'An approved `vendor_settlements` is the day its commission invoice is told, and that invoice is the document (`seller.commission`). The earnings in it are the bill of `seller.earning`. An entry belongs to one settlement, so it is told once. What nobody settled yet is shown as open.',
                dates: '`approved_at`, for the period it names', takenBackBy: 'a reversal; an approved settlement is frozen'),
            new EventRow(...$ofTheLedger, code: 'seller.payout', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: '`payout` with status `paid`: money that has left. A payout, a settlement marked paid and an old withdrawal are three doors to one ledger, and the ledger entry is the one that is told. A reserved entry is no payment.',
                dates: 'the day it was marked paid', takenBackBy: 'a failed transfer'),
            new EventRow(code: 'seller.cash_kept_by_the_shop', domain: Domain::Commissions, source: 'seller_wallets', decision: Decision::HeldWithAReason, odooModel: 'account.move',
                why: '`collected_cash`: a seller that delivers itself holds the cash, commission of the platform in it. Only a running total is kept, with no entry for each order, so nothing can be tied to it safely.',
                company: 'not recorded', currency: 'the money of the store', dates: 'not recorded', takenBackBy: 'not recorded'),
        ];
    }

    /** @return list<EventRow> */
    private function people(): array
    {
        $ofTheLedger = ['company' => self::COMPANY_OF_A_PERSON, 'currency' => '`profile_ledger_entries.currency`', 'source' => 'profile_ledger_entries', 'domain' => Domain::Commissions, 'odooModel' => 'account.move'];

        return [
            new EventRow(...$ofTheLedger, code: 'creator.commission', decision: Decision::CreatesADocument,
                why: '`commission`: owed to a person for a sale they brought. Told from the statement a second person approved, once. The figure is the one of `CommissionLedger`; a line that waits or is on trial is owed to nobody. It is a cost beside the sale and no share of a seller.',
                dates: 'the day the statement was approved', takenBackBy: '`creator.reversal`'),
            new EventRow(...$ofTheLedger, code: 'creator.reversal', decision: Decision::TiesToADocument,
                why: '`reversal`: goods came back. It lowers the next statement and is no document of its own.',
                dates: 'the day of the entry', takenBackBy: 'nothing'),
            new EventRow(...$ofTheLedger, code: 'creator.fee_or_correction', decision: Decision::TiesToADocument,
                why: '`campaign_fee`, `bonus` and `correction`, entered by hand and agreed by a second person. They are lines of the statement they fall into. Their company is not named, so the statement waits until it is.',
                dates: 'the day it was agreed', takenBackBy: 'a correction with the other sign'),
            new EventRow(code: 'creator.paid', domain: Domain::Commissions, source: 'profile_ledger_entries', decision: Decision::CreatesADocument, odooModel: 'account.payment',
                why: '`paid`: a person was paid outside the shop and a second person agreed. The shop pays nobody. The payment is written down in Odoo once that is so, tied to the entry, posted only by an approval and set against the bill of its statement.',
                company: self::COMPANY_OF_A_PERSON, currency: '`profile_ledger_entries.currency`', dates: '`profile_statements.paid_on`', takenBackBy: 'a correction'),
        ];
    }

    /** @return list<EventRow> */
    private function riders(): array
    {
        $ofTheRider = ['company' => 'not recorded; the rider works for the platform or for one shop', 'currency' => '`delivery_man_transactions.currency_code`; none stated is the money of the store', 'source' => 'delivery_man_transactions', 'domain' => Domain::Payments];

        return [
            new EventRow(...$ofTheRider, code: 'rider.charge_earned', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: '`deliveryman_charge`: owed to a rider of the platform for a delivery. The owner chooses `riders`: as a service bought, one entry from its cost to what riders are owed; as a wage nothing is told here, for the wages hold it. Until it is chosen none is made.',
                dates: 'the day of delivery', takenBackBy: 'nothing records it'),
            new EventRow(...$ofTheRider, code: 'rider.cash_in_hand', decision: Decision::MatchedOnly, odooModel: null,
                why: 'Cash of `payment.cash_on_delivery` that a rider still holds. The payment stands in the journal of that rider already.',
                dates: 'the day of delivery', takenBackBy: '`rider.cash_handed_over`'),
            new EventRow(...$ofTheRider, code: 'rider.cash_handed_over', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: '`cash_in_hand` in the book of the rider: the cash reached the shop. One entry from the account of the riders to the cash box and never a second payment of an order. A seller that collects from its own rider is not told.',
                dates: 'the day it was collected', takenBackBy: 'an approved correction'),
            new EventRow(company: 'not recorded', currency: '`withdraw_requests.currency_code`', code: 'rider.payout', domain: Domain::Payments, source: 'withdraw_requests', decision: Decision::CreatesADocument, odooModel: 'account.move',
                why: 'A withdrawal of a rider that was approved. It pays what `rider.charge_earned` left open, and follows its choice.',
                dates: 'the day it was approved', takenBackBy: 'nothing records it'),
        ];
    }

    /** @return list<EventRow> */
    private function auctions(): array
    {
        $ofTheAuction = ['company' => 'the storefront the payment was started in', 'currency' => 'the money of the payment', 'dates' => 'the day it was paid', 'domain' => Domain::Payments, 'decision' => Decision::HeldWithAReason, 'odooModel' => 'account.payment'];
        $absent = ' The add-on is not in this repository, so its rules cannot be read and nothing is told.';

        return [
            new EventRow(...$ofTheAuction, code: 'auction.entry_fee', source: 'auction_transactions', why: 'What a bidder pays to take part. Whether it is earned or goes back to those who lose is not known here.' . $absent, takenBackBy: 'not known'),
            new EventRow(...$ofTheAuction, code: 'auction.claim', source: 'auction_transactions', why: 'What the winner pays for the article.' . $absent, takenBackBy: 'not known'),
            new EventRow(...$ofTheAuction, code: 'auction.commission', source: 'auction_commission_receipts', why: 'What the owner of the article pays the platform, once for each article. A second payment is kept as `paid_again` and is money to give back, not income.' . $absent, takenBackBy: 'the second payment given back'),
        ];
    }
}
