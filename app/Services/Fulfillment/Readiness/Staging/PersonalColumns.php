<?php

namespace App\Services\Fulfillment\Readiness\Staging;

/**
 * Which columns of the database look like a person's or like a secret, and what is said about each (`m:29`, `m:491`).
 *
 * A column whose name matches is either emptied by the plan ({@see PersonalDataScrub}, {@see StagingChannels}) or named here with the reason
 * it stays as it is. The plan puts the question to the database it is pointed at and prints the columns nobody has answered for, because most
 * of the platform's tables come from its installer and the repository does not know all their columns.
 */
final class PersonalColumns
{
    private const LOOKS_LIKE_ONE = '/phone|mobile_n|mail|address|contact|latitude|longitude|^location$|(^|_)ip($|_)|user_agent|social_id|birth|passport'
        . '|identity|identify|document_number|tax_number|tax_identification|^[fl]_name$|person|payer|receiver|recipient|holder|user_name|_by_name|actor_name|party_name|moderator_name|supplier_name|original_name'
        . '|bank|iban|account_no|card|branch$|password|token|secret|private_key|api_key|credentials|fcm|firebase|device|verification_code'
        . '|message|note|comment|reason|reply|_info$|_information$|_details$|_fields$|payload|snapshot|response|_data$|^raw$|^before$|^after$|^context$|^previous$|^current$/';

    /** @var array<string, list<string>> why a column stays as it is => `table.column`, or `table.*` for a table that holds nobody */
    private const STAYS = [
        'the number of another row, a flag, a date or a kind, and not what a person is called' => [
            'admins.email_verified_at', 'admins.identify_type', 'amazon_feed_submissions.message_count', 'auction_commission_receipts.payer_id', 'billing_addresses.address_type',
            'channel_return_decisions.reason_id', 'chattings.notification_receiver', 'delivery_men.auth_token_used_at', 'delivery_men.identity_type', 'notification_send_attempts.recipient_type',
            'notification_template_mappings.recipient_field', 'oauth_clients.password_client', 'oauth_clients.personal_access_client', 'order_taxes.tax_payer', 'orders.billing_address',
            'orders.shipping_address', 'platform_admin_audit_logs.token_id', 'provider_api_logs.response_status', 'provider_city_mappings.address_city_id', 'refund_transactions.payer_id',
            'refund_transactions.payment_receiver_id', 'sales_channel_api_logs.response_status', 'seller_automation_rules.created_by_api_key_id', 'seller_bulk_jobs.created_by_api_key_id',
            'seller_webhook_deliveries.response_code', 'shipping_addresses.address_type', 'system_tax_setups.tax_payer', 'transactions.payer_id', 'transactions.payment_receiver_id',
            'seller_staff.auth_token_used_at', 'sellers.auth_token_used_at', 'users.email_verified_at', 'users.is_email_verified', 'users.is_phone_verified',
            'carrier_parcels.address_seal', 'carrier_statement_lines.identity', 'channel_bank_lines.bank_account_id', 'channel_bank_uses.bank_line_id',
            'channel_bank_uses.bank_fee', 'channel_statement_files.bank_account_id', 'channel_statement_sources.bank_account_id', 'channel_statement_sources.identity',
            'entrusted_parcels.place_identity', 'entrusted_places.identity', 'entrusted_places.parent_identity', 'odoo_databases.identity',
            'odoo_matching_closing_items.bank_state', 'odoo_matching_items.bank_state', 'oto_parcels.destination_identity', 'oto_places.identity',
            'payment_attempts.credentials_version', 'payment_gateway_accounts.credentials_version', 'product_card_offers.product_card_id',
        ],
        'a code or a sentence the program itself writes, about an order, a listing or a request and never about who asked' => [
            'amazon_feed_submissions.message_map', 'bnpl_attempt_operations.last_error_message', 'bnpl_attempt_operations.reason', 'bnpl_payment_attempts.last_error_message',
            'channel_order_dispatches.reason_code', 'channel_shipment_sends.reason_code', 'channel_stock_events.reason', 'external_order_mappings.review_reason', 'fulfillment_routing_decisions.reason',
            'fulfillment_routing_decisions.reason_code', 'inventory_reservations.release_reason', 'myfatoorah_webhook_events.process_note', 'operational_cost_entries.missing_reason', 'payment_follow_ups.reason',
            'product_moderation_events.reason_codes', 'refund_requests.reason_code', 'product_provider_changes.context', 'product_provider_changes.reason', 'provider_city_sync_runs.reason', 'provider_fulfillment_events.outcome_note',
            'provider_fulfillments.cancel_blocked_reason', 'provider_fulfillments.hold_reason', 'provider_fulfillments.last_error_message', 'sales_channel_accounts.connection_message',
            'sales_channel_events.outcome_note', 'seller_automation_actions.after', 'seller_automation_actions.before', 'seller_automation_actions.reason', 'seller_automation_runs.message',
            'seller_insights.resolution_message', 'customer_messages.reason',
            'carrier_parcels.reason', 'carrier_place_questions.reason', 'odoo_cursors.reason', 'odoo_documents.reason',
            'odoo_documents.reason_about', 'odoo_events.reason', 'odoo_heard.reason', 'odoo_matching_cases.reason',
            'odoo_matching_items.reason', 'odoo_matching_reads.reason', 'odoo_set_aside.reason', 'odoo_stock_holds.reason',
            'odoo_stops.reason', 'odoo_trade_price_rules.reason', 'odoo_trade_questions.reason', 'odoo_writes.reason',
            'payment_settlement_differences.reason', 'provider_city_mappings.held_reason', 'supplier_claims.reason', 'carrier_parcel_steps.reason',
        ],
        'a digest or a lease, from which nobody can be read and which opens nothing' => [
            'amazon_feed_submissions.claim_token', 'channel_order_dispatches.claim_token', 'customer_messages.recipient', 'channel_shipment_sends.claim_token', 'external_order_mappings.payload_hash',
            'myfatoorah_payment_attempts.hook_lease_token', 'myfatoorah_webhook_events.payload_digest', 'notification_send_attempts.recipient_digest', 'provider_catalog_items.payload_hash',
            'provider_fulfillments.claim_token', 'sales_channel_product_mappings.payload_hash', 'sales_channel_sync_states.lease_token',
        ],
        'about goods, places or prices' => [
            'markets.address_places', 'markets.phone',
            'address_cities.latitude', 'address_cities.longitude', 'blogs.draft_data', 'carts.shop_info', 'category_governance.restriction_note', 'channel_attention_reviews.note',
            'channel_listing_drafts.payload', 'channel_listing_drafts.published_payload', 'channel_listing_drafts.submitted_payload', 'channel_return_decisions.reason_name',
            'fulfillment_routing_decisions.rule_snapshot', 'fulfillment_routing_rules.note', 'order_details.order_details', 'order_details.product_details', 'order_details_rewards.reward_details',
            'order_fulfillments.note', 'product_batches.note', 'product_changes.after', 'product_changes.before', 'product_moderation_events.note', 'product_price_changes.reason', 'products.denied_note', 'provider_catalog_items.note',
            'provider_catalog_items.payload', 'provider_cities.raw', 'provider_city_mappings.notes', 'provider_fulfillment_items.snapshot', 'provider_product_mappings.notes', 'purchase_orders.notes',
            'redirects.note', 'sales_channel_product_mappings.snapshot', 'stock_movements.note', 'stock_movements.reason', 'theme_versions.change_note',
            'carrier_accounts.branch', 'entrusted_parcels.place_fields', 'geo_place_changes.before', 'geo_place_changes.after',
            'geo_place_changes.reason', 'geo_places.latitude', 'geo_places.longitude', 'geo_places.status_reason',
            'geo_sources.terms_note', 'payment_settlement_profiles.branch', 'shop_expenses.branch',
        ],
        'redacted before it is written (App\\Services\\Fulfillment\\Support\\PiiRedactor)' => [
            'external_order_lines.snapshot',
        ],
        'what the shop itself shows its customers or prints on its invoices' => [
            'addon_settings.additional_data', 'inventory_cost_layers.supplier_name', 'legal_entities.address', 'notification_messages.message', 'offline_payment_methods.method_fields',
            'shops.vacation_note', 'warehouses.address', 'withdrawal_methods.method_fields',
        ],
        'the platform\'s own costs and settlements with companies' => [
            'operational_cost_contract_revisions.after', 'operational_cost_contract_revisions.before', 'operational_cost_contract_revisions.reason', 'operational_cost_contracts.notes',
            'operational_cost_contracts.party_name', 'operational_cost_entries.note', 'operational_cost_invoice_items.raw', 'operational_cost_invoices.notes', 'operational_cost_invoices.party_name',
            'operational_cost_reconciliations.note', 'operational_cost_return_decisions.note', 'vendor_settlements.note',
        ],
        'the owner\'s own notes on a market, an alert or a task' => [
            'markets.retired_reason',
            'platform_alert_acknowledgements.note', 'platform_market_notes.note', 'platform_seller_task_approvals.note', 'platform_stock_reviews.note',
            'odoo_approvals.reason', 'odoo_matching_closing_items.reason', 'odoo_tax_answers.reason', 'odoo_tax_rules.reason',
            'odoo_tax_selling_companies.note', 'odoo_trail.before', 'odoo_trail.after', 'odoo_trail.reason',
            'shop_expense_choices.reason', 'shop_expenses.sending_reason', 'shop_expenses.likeness_reason', 'who_ships_versions.note',
        ],
        'a chained log that proves nobody changed a line of it, about the platform\'s own administrators; changing one breaks the proof' => [
            'platform_admin_audit_logs.context', 'platform_admin_audit_logs.ip', 'platform_admin_audit_logs.user_agent',
        ],
        'a secret that reaches nobody from a copy: what would send with it is switched off by the plan, or it answers for this application only' => [
            'meta_app_integrations.client_token', 'oauth_clients.secret', 'orders.verification_code', 'seller_webhooks.secret', 'zender_settings.device', 'zender_settings.message',
        ],
    ];

    /**
     * The columns of a table that look like a person's or a secret and that nobody has answered for.
     *
     * @param list<string> $columns
     * @return list<string>
     */
    public static function unanswered(string $table, array $columns): array
    {
        $answered = [...self::emptiedByThePlan()[$table] ?? [], ...self::staying()[$table] ?? []];
        if (in_array('*', $answered, true)) {
            return [];
        }

        return array_values(array_filter($columns, static fn (string $column): bool => preg_match(self::LOOKS_LIKE_ONE, $column) === 1 && !in_array($column, $answered, true)));
    }

    /** @return array<string, list<string>> table => columns, `*` for every column of it */
    public static function emptiedByThePlan(): array
    {
        $columns = array_fill_keys(PersonalDataScrub::emptiedTables(), ['*']);
        foreach (PersonalDataScrub::tables() as $scrub) {
            $columns[$scrub->table] = array_keys($scrub->columns);
        }
        foreach (StagingChannels::all() as $channel) {
            foreach ($channel->targets as $target) {
                $columns[$target->table] = [...$columns[$target->table] ?? [], ...($target->action === SinkTarget::EMPTY ? ['*'] : $target->columns)];
            }
        }

        return $columns;
    }

    /** @return array<string, list<string>> table => columns that stay, whatever the reason */
    public static function staying(): array
    {
        $columns = [];
        foreach (self::STAYS as $names) {
            foreach ($names as $name) {
                [$table, $column] = explode('.', $name);
                $columns[$table][] = $column;
            }
        }

        return $columns;
    }
}
