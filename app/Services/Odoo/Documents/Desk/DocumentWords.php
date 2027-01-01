<?php

namespace App\Services\Odoo\Documents\Desk;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;

/** Words for what the documents say in codes. Written out one by one: handing an unknown code to translate() would write it into the language files. */
class DocumentWords
{
    public static function kind(DocumentKind $kind): string
    {
        return match ($kind->value) {
            'invoice' => translate('odoo_document_invoice'),
            'credit_note' => translate('odoo_document_credit_note'),
            'payment' => translate('odoo_document_payment'),
            'refund' => translate('odoo_document_refund'),
            'wallet_entry' => translate('odoo_document_wallet_entry'),
            'till_session' => translate('odoo_document_till_session'),
            'till_ticket' => translate('odoo_document_till_ticket'),
            'seller_settlement' => translate('odoo_document_seller_settlement'),
            'creator_statement' => translate('odoo_document_creator_statement'),
            'payout' => translate('odoo_document_payout'),
            'seller_earning' => translate('odoo_document_seller_earning'),
            'entry' => translate('odoo_document_entry'),
        };
    }

    public static function state(DocumentState $state): string
    {
        return match ($state->value) {
            'waiting' => translate('odoo_document_is_waiting'),
            'draft' => translate('odoo_document_is_draft'),
            'posted' => translate('odoo_document_is_posted'),
            'differs' => translate('odoo_document_is_differs'),
            'cancelled' => translate('odoo_document_is_cancelled'),
        };
    }

    /** A code nobody wrote a word for is shown as it is. */
    public static function reason(string $reason): string
    {
        return match ($reason) {
            'no_journal' => translate('odoo_waits_no_journal'),
            'no_issuer' => translate('odoo_waits_no_issuer'),
            'currency_not_there' => translate('odoo_waits_currency_not_there'),
            'currency_not_frozen' => translate('odoo_waits_currency_not_frozen'),
            'customer_not_tied' => translate('odoo_waits_customer_not_tied'),
            'product_not_tied' => translate('odoo_waits_product_not_tied'),
            'sale_line_not_tied' => translate('odoo_waits_sale_line_not_tied'),
            'shipping_product_not_set' => translate('odoo_waits_shipping_product_not_set'),
            'tax_not_decided' => translate('odoo_waits_tax_not_decided'),
            'tax_is_not_what_was_charged' => translate('odoo_waits_tax_is_not_what_was_charged'),
            'does_not_add_up' => translate('odoo_waits_does_not_add_up'),
            'seller_policy_not_set' => translate('odoo_waits_seller_policy_not_set'),
            'more_than_one_there' => translate('odoo_waits_more_than_one_there'),
            'differs_there' => translate('odoo_waits_differs_there'),
            'before_the_start' => translate('odoo_waits_before_the_start'),
            'invoice_not_posted' => translate('odoo_waits_invoice_not_posted'),
            'more_than_is_left' => translate('odoo_waits_more_than_is_left'),
            'edited_after_the_invoice' => translate('odoo_waits_edited_after_the_invoice'),
            'authorised_not_captured' => translate('odoo_waits_authorised_not_captured'),
            'the_bank_proves_it' => translate('odoo_waits_the_bank_proves_it'),
            'payment_not_recorded' => translate('odoo_waits_payment_not_recorded'),
            'paid_in_another_currency' => translate('odoo_waits_paid_in_another_currency'),
            'share_is_another' => translate('odoo_waits_share_is_another'),
            'no_open_line_there' => translate('odoo_waits_no_open_line_there'),
            'refund_not_carried_out' => translate('odoo_waits_refund_not_carried_out'),
            'way_not_known' => translate('odoo_waits_way_not_known'),
            'company_is_another' => translate('odoo_waits_company_is_another'),
            'company_not_named' => translate('odoo_waits_company_not_named'),
            'seller_not_tied' => translate('odoo_waits_seller_not_tied'),
            'creator_not_tied' => translate('odoo_waits_creator_not_tied'),
            'service_product_not_set' => translate('odoo_waits_service_product_not_set'),
            'taken_back_here' => translate('odoo_waits_taken_back_here'),
            'choice_not_made' => translate('odoo_waits_choice_not_made'),
            'account_not_set' => translate('odoo_waits_account_not_set'),
            'market_not_known' => translate('odoo_waits_market_not_known'),
            'ticket_of_a_seller' => translate('odoo_waits_ticket_of_a_seller'),
            'refund_not_named' => translate('odoo_waits_refund_not_named'),
            default => $reason,
        };
    }
}
