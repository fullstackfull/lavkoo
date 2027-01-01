<?php

namespace App\Services\Fulfillment\Readiness\Staging;

/**
 * What identifies a real person in a restored copy of the store, and what a staging copy keeps instead: placeholders that
 * keep the SHAPE the application and the providers validate (a Saudi mobile number is 05 and eight digits, an e-mail address
 * has an @) and stay unique per row, so unique indexes and the order flow keep working, while reaching nobody.
 *
 * Passwords are emptied, so no customer, vendor or admin can sign in with a production password; a staging administrator is
 * created by hand afterwards (see the staging guide). Columns the real schema lacks are skipped. Those it has, that look like
 * a person's or a secret and are neither here nor in {@see StagingChannels}, are answered for in {@see PersonalColumns}, and the
 * plan names the ones nobody has answered for.
 *
 * Balances and the ledgers' rows are never touched: a copy has to add up the way the shop does.
 */
final class PersonalDataScrub
{
    /** @return list<ScrubTable> */
    public static function tables(): array
    {
        $phone = static fn (SqlDialect $sql): string => $sql->concat("'05'", $sql->zeroPadded('id', 8));
        $email = static fn (string $prefix): \Closure => static fn (SqlDialect $sql): string => $sql->concat("'{$prefix}'", 'id', "'@staging.invalid'");
        $text = static fn (string $value): \Closure => static fn (): string => "'{$value}'";
        $numbered = static fn (string $label): \Closure => static fn (SqlDialect $sql): string => $sql->concat("'{$label} '", 'id');

        $person = static fn (string $label, string $mailPrefix): array => [
            'name' => $numbered($label),
            'f_name' => $text($label),
            'l_name' => static fn (SqlDialect $sql): string => $sql->concat("'#'", 'id'),
            'email' => $email($mailPrefix),
            'phone' => $phone,
            'password' => $text(''),
            'street_address' => $text(''),
            'zip' => $text(''),
            'house_no' => $text(''),
            'apartment_no' => $text(''),
            'temporary_token' => $text(''),
            'auth_token' => $text(''),
            'remember_token' => $text(''),
        ];

        $bankAccount = ['bank_name' => $text(''), 'branch' => $text(''), 'account_no' => $text(''), 'holder_name' => $text('')];
        $nothing = static fn (): string => 'NULL';
        // An empty object where the column holds JSON: a native `json` column refuses an empty text.
        $emptied = $text('{}');
        $emptyList = $text('[]');

        $address = static fn (): array => [
            'contact_person_name' => $text('Recipient'),
            'email' => $email('recipient'),
            'phone' => $phone,
            'address' => $text(''),
            'zip' => $text(''),
            'latitude' => $text(''),
            'longitude' => $text(''),
            'district' => $text(''),
            'national_address' => $text(''),
        ];

        $addressJson = static fn (string $column): \Closure => static fn (SqlDialect $sql): string => $sql->jsonReplace($column, [
            '$.contact_person_name' => "'Recipient'",
            '$.phone' => $sql->concat("'05'", $sql->zeroPadded('id', 8)),
            '$.email' => $sql->concat("'recipient'", 'id', "'@staging.invalid'"),
            '$.address' => "''",
            '$.zip' => "''",
            '$.district' => "''",
            '$.national_address' => "''",
            '$.latitude' => "''",
            '$.longitude' => "''",
        ]);

        return [
            new ScrubTable('users', $person('Customer', 'customer') + [
                'canonical_phone' => $nothing, 'canonical_email' => $nothing, 'social_id' => $nothing,
                'payment_card_last_four' => $text(''), 'payment_card_brand' => $text(''), 'payment_card_fawry_token' => $text(''),
            ]),
            new ScrubTable('sellers', $person('Vendor', 'vendor') + $bankAccount),
            new ScrubTable('admins', $person('Admin', 'admin') + ['identify_number' => $text(''), 'identify_image' => $text('')]),
            new ScrubTable('delivery_men', $person('Courier', 'courier') + $bankAccount + ['full_phone' => $phone, 'identity_number' => $text(''), 'identity_image' => $text(''), 'address' => $text('')]),
            new ScrubTable('seller_staff', $person('Employee', 'employee')),
            new ScrubTable('suppliers', ['contact_name' => $text('Supplier'), 'email' => $email('supplier'), 'phone' => $phone, 'address' => $text(''), 'tax_number' => $text(''), 'notes' => $text('')]),
            new ScrubTable('supply_agreements', ['note' => $nothing]),
            new ScrubTable('supply_sources', ['note' => $nothing]),
            new ScrubTable('supplier_money', ['note' => $nothing]),
            new ScrubTable('direct_orders', ['called_off_why' => $nothing]),
            new ScrubTable('emergency_contacts', ['name' => $text('Contact'), 'phone' => $phone]),
            new ScrubTable('shops', ['contact' => $phone, 'address' => $text(''), 'tax_identification_number' => $text(''), 'tin_certificate' => $text('')]),
            new ScrubTable('shipping_addresses', $address()),
            new ScrubTable('billing_addresses', $address()),
            new ScrubTable('orders', ['shipping_address_data' => $addressJson('shipping_address_data'), 'billing_address_data' => $addressJson('billing_address_data'), 'order_note' => $text(''), 'payment_note' => $text('')]),
            new ScrubTable('contacts', ['name' => $text('Visitor'), 'email' => $email('visitor'), 'mobile_number' => $phone, 'message' => $text(''), 'reply' => $text('')]),
            new ScrubTable('subscriptions', ['email' => $email('subscriber')]),
            new ScrubTable('abandoned_cart_reminders', ['email' => $email('cart')]),
            new ScrubTable('guest_users', ['ip_address' => $text('')]),
            new ScrubTable('chattings', ['message' => $text('')]),
            new ScrubTable('support_tickets', ['subject' => $text(''), 'description' => $text(''), 'reply' => $text(''), 'attachment' => $emptyList]),
            new ScrubTable('support_ticket_convs', ['customer_message' => $text(''), 'admin_message' => $text(''), 'attachment' => $emptyList]),
            new ScrubTable('reviews', ['comment' => $text(''), 'attachment' => $emptyList]),
            new ScrubTable('review_replies', ['reply_text' => $text('')]),
            new ScrubTable('product_questions', ['question' => $text(''), 'answer' => $text('')]),
            new ScrubTable('product_card_requests', ['reason' => $nothing]),
            // What a person wrote about themselves and what they were told about it; and no link into a page works in a copy.
            new ScrubTable('profile_change_requests', ['content' => $emptyList, 'reason' => $nothing]),
            new ScrubTable('profile_applications', ['f_name' => $text('Person'), 'l_name' => $text('Asking'), 'email' => $email('asking'), 'networks' => $nothing, 'says' => $nothing]),
            new ScrubTable('profile_setting_files', ['before' => $nothing, 'after' => $nothing]),
            new ScrubTable('profile_commission_rules', ['note' => $nothing]),
            new ScrubTable('profile_commission_movements', ['reason' => $nothing]),
            new ScrubTable('profile_ledger_entries', ['note' => $nothing]),
            new ScrubTable('profile_statements', ['paid_note' => $nothing]),
            new ScrubTable('profile_members', ['invitation' => $nothing, 'invited_until' => $nothing]),
            new ScrubTable('refund_requests', ['refund_reason' => $text(''), 'approved_note' => $text(''), 'rejected_note' => $text(''), 'payment_info' => $text('')]),
            new ScrubTable('refund_statuses', ['message' => $text('')]),
            new ScrubTable('refund_objections', ['message' => $text(''), 'shop_answer' => $nothing]),
            new ScrubTable('cancellation_returns', ['note' => $nothing]),
            new ScrubTable('return_shipments', ['reason' => $text(''), 'note' => $text('')]),
            new ScrubTable('order_edit_histories', ['edited_user_name' => $text(''), 'order_due_payment_info' => $emptied, 'order_due_payment_note' => $text(''), 'order_return_payment_info' => $emptied, 'order_return_payment_note' => $text('')]),
            new ScrubTable('delivery_histories', ['latitude' => $text('0'), 'longitude' => $text('0'), 'location' => $text('')]),
            new ScrubTable('delivery_syria_parcels', ['note' => $text('')]),
            new ScrubTable('entrusted_parcels', ['courier_note' => $nothing]),
            new ScrubTable('offline_payments', ['payment_info' => $emptied]),
            new ScrubTable('payment_requests', ['payer_information' => $emptied, 'receiver_information' => $emptied, 'additional_data' => $emptied]),
            new ScrubTable('payment_follow_ups', ['note' => $text('')]),
            new ScrubTable('payment_attempts', ['ended_because' => $text('')]),
            new ScrubTable('payment_attempt_refunds', ['reason' => $text('')]),
            new ScrubTable('payment_attempt_decisions', ['evidence' => $text('')]),
            new ScrubTable('money_not_handed_over', ['reason' => $text('')]),
            new ScrubTable('payment_seller_appointments', ['note' => $text('')]),
            new ScrubTable('payment_collection_mandates', ['note' => $text('')]),
            new ScrubTable('payment_gateway_stops', ['reason' => $text('')]),
            new ScrubTable('payment_settings_versions', ['note' => $text('')]),
            new ScrubTable('order_staff_notes', ['note' => $text('')]),
            new ScrubTable('product_work_lines', ['reason' => $text('')]),
            new ScrubTable('product_changes', ['reason' => $nothing]),
            new ScrubTable('mtn_cash_transactions', ['phone' => $phone, 'mtn_response' => $emptied]),
            new ScrubTable('myfatoorah_payment_attempts', ['last_response_summary' => $emptied, 'last_error_message' => $text('')]),
            new ScrubTable('myfatoorah_refunds', ['comment' => $text(''), 'last_error_message' => $text('')]),
            new ScrubTable('withdraw_requests', ['transaction_note' => $text(''), 'withdrawal_method_fields' => $emptied]),
            new ScrubTable('vendor_payout_requests', ['method_details' => $emptied, 'review_note' => $text('')]),
            new ScrubTable('wholesale_groups', ['note' => $nothing]),
            new ScrubTable('wholesale_members', ['business_name' => $numbered('Business'), 'business_number' => $nothing]),
            new ScrubTable('wholesale_requests', ['business_name' => $numbered('Business'), 'business_number' => $numbered('No.'), 'note' => $nothing, 'answer' => $nothing]),
            new ScrubTable('courier_cash_statements', ['note' => $nothing]),
            new ScrubTable('courier_cash_lines', ['note' => $nothing]),
            new ScrubTable('carrier_goods_sent', ['note' => $nothing]),
            new ScrubTable('carrier_accounts', ['credentials' => $nothing]),
            new ScrubTable('carrier_parcel_steps', ['note' => $nothing]),
            new ScrubTable('carrier_returned_units', ['note' => $nothing]),
            new ScrubTable('odoo_matching_cases', ['note' => $nothing]),
            new ScrubTable('odoo_matching_steps', ['note' => $nothing, 'before' => $nothing, 'after' => $nothing]),
            // Whom the company paid may be a person, and what was written about it names them as well.
            new ScrubTable('shop_expenses', ['party_name' => $numbered('Payee'), 'document_number' => $nothing, 'note' => $nothing]),
            new ScrubTable('shop_expense_contracts', ['party_name' => $numbered('Payee')]),
            new ScrubTable('shop_expense_decisions', ['reason' => $nothing]),
            new ScrubTable('payment_settlement_differences', ['note' => $nothing]),
            new ScrubTable('payment_settlement_shares', ['bank_reference' => $nothing]),
            new ScrubTable('channel_bank_lines', ['description' => $nothing, 'reference' => $nothing]),
            new ScrubTable('legal_entity_commission_invoices', ['recipient' => $emptied]),
            new ScrubTable('vendor_withdraw_method_infos', ['method_info' => $emptied]),
            new ScrubTable('vendor_bank_change_logs', ['previous' => $emptied, 'current' => $emptied, 'ip_address' => $text('')]),
            new ScrubTable('seller_verification_documents', ['document_number' => $text(''), 'file_path' => $text(''), 'rejection_reason' => $text(''), 'notes' => $text('')]),
            new ScrubTable('brand_claim_documents', ['file_path' => $text(''), 'original_name' => $text(''), 'reference' => $text('')]),
            new ScrubTable('external_order_mappings', ['snapshot' => $emptied]),
            new ScrubTable('sales_channel_events', ['payload' => $emptied]),
            new ScrubTable('provider_fulfillment_events', ['payload' => $emptied]),
            new ScrubTable('provider_api_logs', ['response_summary' => $text(''), 'error_message' => $text('')]),
            new ScrubTable('oto_accounts', ['credentials' => $nothing, 'last_error_message' => $nothing]),
            new ScrubTable('sales_channel_api_logs', ['response_summary' => $text(''), 'error_message' => $text('')]),
            new ScrubTable('product_moderation_events', ['moderator_name' => $text('Employee')]),
            new ScrubTable('product_price_changes', ['actor_name' => $text('Employee')]),
            new ScrubTable('shipping_rule_drafts', ['copied_by_name' => $text('Employee'), 'published_by_name' => $text('Employee')]),
            new ScrubTable('discount_agreements', ['decided_by_name' => $text('Employee')]),
            new ScrubTable('seller_webhook_deliveries', ['payload' => $emptied, 'response_body' => $text('')]),
            new ScrubTable('approval_requests', ['payload' => $emptied, 'request_note' => $text(''), 'decision_note' => $text('')]),
            new ScrubTable('approval_decisions', ['actor_name' => $text(''), 'note' => $text('')]),
            new ScrubTable('long_sheets', ['address' => $text(''), 'address_hash' => $text(''), 'asked_with' => $emptied]),
            new ScrubTable('audit_logs', ['actor_name' => $text(''), 'before' => $emptied, 'after' => $emptied, 'context' => $emptied, 'ip_address' => $text(''), 'user_agent' => $text('')]),
        ];
    }

    /**
     * Tables whose every row is made of what a person is called or was found by, and is nothing without it.
     *
     * @return list<string>
     */
    public static function emptiedTables(): array
    {
        return ['customer_registration_claims', 'recent_searches'];
    }
}
