<?php

namespace App\Services\Odoo\Documents;

use RuntimeException;

/** A document that cannot be told yet, with a stable reason. It is no failure: nothing was sent, and it is told once the reason is settled. */
final class DocumentWaits extends RuntimeException
{
    public const NO_JOURNAL = 'no_journal';
    public const NO_ISSUER = 'no_issuer';
    public const CURRENCY_NOT_THERE = 'currency_not_there';
    public const CURRENCY_NOT_FROZEN = 'currency_not_frozen';
    public const CUSTOMER_NOT_TIED = 'customer_not_tied';
    public const PRODUCT_NOT_TIED = 'product_not_tied';
    /** The sale is tied to Odoo and this line of it is not: an invoice beside it would leave the sale to be invoiced once more. */
    public const SALE_LINE_NOT_TIED = 'sale_line_not_tied';
    public const SHIPPING_PRODUCT_NOT_SET = 'shipping_product_not_set';
    public const TAX_NOT_DECIDED = 'tax_not_decided';
    public const TAX_IS_NOT_WHAT_WAS_CHARGED = 'tax_is_not_what_was_charged';
    public const DOES_NOT_ADD_UP = 'does_not_add_up';
    public const SELLER_POLICY_NOT_SET = 'seller_policy_not_set';
    public const MORE_THAN_ONE_THERE = 'more_than_one_there';
    public const DIFFERS_THERE = 'differs_there';
    public const BEFORE_THE_START = 'before_the_start';
    public const INVOICE_NOT_POSTED = 'invoice_not_posted';
    public const MORE_THAN_IS_LEFT = 'more_than_is_left';
    public const EDITED_AFTER_THE_INVOICE = 'edited_after_the_invoice';
    public const AUTHORISED_NOT_CAPTURED = 'authorised_not_captured';
    public const THE_BANK_PROVES_IT = 'the_bank_proves_it';
    public const PAYMENT_NOT_RECORDED = 'payment_not_recorded';
    public const PAID_IN_ANOTHER_CURRENCY = 'paid_in_another_currency';
    public const SHARE_IS_ANOTHER = 'share_is_another';
    public const NO_OPEN_LINE_THERE = 'no_open_line_there';
    public const REFUND_NOT_CARRIED_OUT = 'refund_not_carried_out';
    public const WAY_NOT_KNOWN = 'way_not_known';
    public const COMPANY_IS_ANOTHER = 'company_is_another';
    public const COMPANY_NOT_NAMED = 'company_not_named';
    public const SELLER_NOT_TIED = 'seller_not_tied';
    public const CREATOR_NOT_TIED = 'creator_not_tied';
    public const SERVICE_PRODUCT_NOT_SET = 'service_product_not_set';
    public const TAKEN_BACK_HERE = 'taken_back_here';
    /** The owner has not chosen yet how this is booked. */
    public const CHOICE_NOT_MADE = 'choice_not_made';
    public const ACCOUNT_NOT_SET = 'account_not_set';
    /** A ticket of a seller who sells through the company cannot stand on the one invoice of the day. */
    public const TICKET_OF_A_SELLER = 'ticket_of_a_seller';
    public const MARKET_NOT_KNOWN = 'market_not_known';
    /** The gateway sent money back and nothing says for which order, or for which of its refunds. */
    public const REFUND_NOT_NAMED = 'refund_not_named';

    public function __construct(public readonly string $reason, public readonly string $about = '')
    {
        parent::__construct($about === '' ? $reason : "{$reason}:{$about}");
    }
}
