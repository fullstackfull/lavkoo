<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Enums\SalesChannels\SalesChannel;

/** What a code of the engine is called on a page. One that is not known here is shown as it is: `translate()` would write it into the language files. */
class Words
{
    /** Null for a code nobody gave words to. */
    public static function reason(?string $code): ?string
    {
        return match ($code) {
            'engine_off', 'transport_global_off', 'transport_account_off' => translate('why_odoo_the_shop_side_is_off'),
            'shop_address_changed' => translate('why_odoo_the_shop_moved'),
            'scope_closed', 'scope_unknown' => translate('why_odoo_the_stream_is_closed'),
            'stopped_everything', 'stopped_account', 'stopped_company', 'stopped_scope', 'stopped_country', 'stopped_domain', 'stopped_direction', 'stopped_while_reading' => translate('why_odoo_somebody_stopped_it'),
            'connection_unknown', 'connection_address_changed', 'odoo_transport_not_discovered', 'transport_not_discovered' => translate('why_odoo_look_at_the_connection_first'),
            'another_database' => translate('why_odoo_another_database_answers'),
            'connection_rests', 'odoo_asks_for_a_pause' => translate('why_odoo_the_server_rests'),
            'odoo_could_not_be_reached', 'odoo_version_could_not_be_read' => translate('why_odoo_it_is_not_reached'),
            'odoo_answer_was_lost', 'odoo_answer_could_not_be_read', 'odoo_read_was_incomplete' => translate('why_odoo_the_answer_was_lost'),
            'odoo_refused_the_key', 'odoo_refused_the_credentials', 'odoo_connection_has_no_api_key', 'transport_auth_needed' => translate('why_odoo_the_key_is_refused'),
            'odoo_connection_has_no_database', 'odoo_connection_has_no_login' => translate('why_odoo_the_database_and_the_login_are_missing'),
            'odoo_refused_the_right' => translate('why_odoo_the_user_may_not'),
            'odoo_has_no_such_model', 'odoo_has_no_such_field' => translate('why_odoo_it_has_no_such_thing'),
            'odoo_refused_the_values', 'odoo_refused' => translate('why_odoo_it_refused_the_values'),
            'odoo_asks_back' => translate('why_odoo_it_asks_back'),
            'host_does_not_write', 'transport_writes_off_environment' => translate('why_odoo_the_host_does_not_write'),
            'connection_not_approved', 'connection_does_not_write', 'transport_not_approved', 'transport_writes_off_account' => translate('why_odoo_the_connection_does_not_write'),
            'connection_rehearses', 'rehearsal' => translate('why_odoo_the_connection_rehearses'),
            'policy_does_not_write', 'policy_leaves_nothing', 'operation_closed' => translate('why_odoo_the_policy_does_not_write'),
            'needs_approval' => translate('why_odoo_it_waits_for_an_approval'),
            'approval_refused' => translate('why_odoo_the_approval_was_refused'),
            'approval_overtaken' => translate('why_odoo_it_changed_after_the_approval'),
            'another_company', 'target_not_in_company', 'company_not_found_there', 'not_of_this_scope' => translate('why_odoo_it_belongs_to_another_company'),
            'found_more_than_one', 'more_than_one_scope' => translate('why_odoo_more_than_one_was_found'),
            'settlement_tax_is_not_what_was_charged' => translate('why_odoo_the_tax_is_not_what_was_charged'),
            'stream_names_no_company' => translate('why_odoo_the_stream_names_no_company'),
            'told_in_another_stream' => translate('why_odoo_it_is_told_in_another_stream'),
            'found_something_else' => translate('why_odoo_something_else_carries_the_reference'),
            'already_tied' => translate('why_odoo_one_of_the_two_is_tied_already'),
            'not_found_in_odoo' => translate('why_odoo_it_was_not_found_there'),
            'employee_lost_the_right' => translate('why_odoo_the_employee_lost_the_right'),
            'part_failed', 'operation_not_declared', 'field_not_allowed', 'nobody_tells_it', 'same_version_other_values', 'proof_not_named' => translate('why_odoo_the_program_failed'),
            'another_run_sends_it' => translate('why_odoo_another_run_does_it'),
            'never_read', 'never_written' => translate('why_odoo_it_was_never_tried'),
            'scope_exists' => translate('why_odoo_the_stream_is_there_already'),
            default => null,
        };
    }

    public static function trail(string $what): ?string
    {
        return match ($what) {
            'engine_on' => translate('odoo_trail_engine_on'),
            'engine_off' => translate('odoo_trail_engine_off'),
            'shop_settled' => translate('odoo_trail_shop_settled'),
            'stopped' => translate('odoo_trail_stopped'),
            'stop_lifted' => translate('odoo_trail_stop_lifted'),
            'connection_added' => translate('odoo_trail_connection_added'),
            'connection_changed' => translate('odoo_trail_connection_changed'),
            'connection_removed' => translate('odoo_trail_connection_removed'),
            'connection_may_write' => translate('odoo_trail_connection_may_write'),
            'connection_may_not_write' => translate('odoo_trail_connection_may_not_write'),
            'connection_looked_at' => translate('odoo_trail_connection_looked_at'),
            'another_database_accepted' => translate('odoo_trail_another_database_accepted'),
            'notices_opened' => translate('odoo_trail_notices_opened'),
            'notices_closed' => translate('odoo_trail_notices_closed'),
            'scope_added' => translate('odoo_trail_scope_added'),
            'scope_opened' => translate('odoo_trail_scope_opened'),
            'scope_closed' => translate('odoo_trail_scope_closed'),
            'scope_company_named' => translate('odoo_trail_scope_company_named'),
            'policy_changed' => translate('odoo_trail_policy_changed'),
            'preview_accepted' => translate('odoo_trail_preview_accepted'),
            'tied' => translate('odoo_trail_tied'),
            'untied' => translate('odoo_trail_untied'),
            'approval_given' => translate('odoo_trail_approval_given'),
            'approval_refused' => translate('odoo_trail_approval_refused'),
            'conflict_decided' => translate('odoo_trail_conflict_decided'),
            'unknown_write_decided' => translate('odoo_trail_unknown_write_decided'),
            'event_again' => translate('odoo_trail_event_again'),
            'event_left_out' => translate('odoo_trail_event_left_out'),
            'event_put_in_scope' => translate('odoo_trail_event_put_in_scope'),
            'heard_again' => translate('odoo_trail_heard_again'),
            default => null,
        };
    }

    public static function domain(OdooDomain|string $domain): string
    {
        $known = $domain instanceof OdooDomain ? $domain : OdooDomain::tryFrom($domain);

        return match ($known) {
            null => (string) $domain,
            OdooDomain::Catalogue => translate('odoo_domain_catalogue'),
            OdooDomain::Prices => translate('odoo_domain_prices'),
            OdooDomain::Partners => translate('odoo_domain_partners'),
            OdooDomain::Stock => translate('odoo_domain_stock'),
            OdooDomain::Sales => translate('odoo_domain_sales'),
            OdooDomain::Fulfilment => translate('odoo_domain_fulfilment'),
            OdooDomain::Purchasing => translate('odoo_domain_purchasing'),
            OdooDomain::Dropship => translate('odoo_domain_dropship'),
            OdooDomain::Invoicing => translate('odoo_domain_invoicing'),
            OdooDomain::Payments => translate('odoo_domain_payments'),
            OdooDomain::Returns => translate('odoo_domain_returns'),
            OdooDomain::Commissions => translate('odoo_domain_commissions'),
            OdooDomain::Settlements => translate('odoo_domain_settlements'),
            OdooDomain::Expenses => translate('odoo_domain_expenses'),
            OdooDomain::Taxes => translate('odoo_domain_taxes'),
        };
    }

    /** Where a stream sells. What no marketplace is named in is every one of them. */
    public static function channel(string $channel): string
    {
        $known = SalesChannel::tryFrom($channel);

        return match ($known) {
            null => translate('every_channel_of_the_shop'),
            SalesChannel::Storefront => translate('sales_channel_storefront'),
            SalesChannel::Amazon => translate('sales_channel_amazon'),
            SalesChannel::Trendyol => translate('sales_channel_trendyol'),
            SalesChannel::Noon => translate('sales_channel_noon'),
        };
    }
}
