<?php

namespace App\Services\Fulfillment\Support;

/**
 * A refusal written by a service for its log and its command line, said to the person at the screen in the language of the panel. A text that
 * is not here (a provider's own answer, a file's own words) is returned as it came.
 */
final class RefusalInWords
{
    private const FILLED_IN = ':value';

    /** @var array<string, string> what the service wrote, and the key of its translation */
    private const KNOWN = [
        'This hold is released by fixing its cause, not by an operator.' => 'this_hold_is_released_by_fixing_its_cause_not_by_an_operator',
        'Only a held, dry-run or failed fulfillment can be released.' => 'only_a_held_dry_run_or_failed_fulfillment_can_be_released',
        'Only a fulfillment still awaiting reconciliation, with no provider reference, can be confirmed as not created.' => 'only_a_fulfillment_still_awaiting_reconciliation_with_no_provider_reference_can_be_confirmed_as_not_created',
        'A provider reference is required.' => 'a_provider_reference_is_required',
        'Another shipment already carries this provider reference.' => 'another_shipment_already_carries_this_provider_reference',
        'This fulfillment already has an outcome.' => 'this_fulfillment_already_has_an_outcome',
        'Only a cancelled fulfillment can be re-dispatched as a new generation.' => 'only_a_cancelled_fulfillment_can_be_re_dispatched_as_a_new_generation',
        'Only a fulfillment the provider holds, and that is not finished, can be closed by hand.' => 'only_a_fulfillment_the_provider_holds_and_that_is_not_finished_can_be_closed_by_hand',
        'Choose Amazon or Trendyol.' => 'choose_amazon_or_trendyol',
        'The account needs a name.' => 'the_account_needs_a_name',
        'The environment is production or sandbox.' => 'the_environment_is_production_or_sandbox',
        'Run a successful connection test first.' => 'run_a_successful_connection_test_first',
        'The last successful connection test is too old: test the connection again before approving a write.' => 'the_last_successful_connection_test_is_too_old_test_the_connection_again_before_approving_a_write',
        'An approval needs a reason: it is kept in the audit trail.' => 'an_approval_needs_a_reason_it_is_kept_in_the_audit_trail',
        'The account is missing permissions at the channel: :value.' => 'the_account_is_missing_permissions_at_the_channel',
        'The dispatch mode must be manual or auto.' => 'the_dispatch_mode_must_be_manual_or_auto',
        'The Amazon region must be one of: :value.' => 'the_amazon_region_must_be_one_of',
        'The noon country must be one of: :value.' => 'the_noon_country_must_be_one_of',
        'The integration name is letters and digits only, 30 at most (Trendyol puts it in the User-Agent).' => 'the_integration_name_is_letters_and_digits_only_30_at_most_trendyol_puts_it_in_the_user_agent',
        'The response language must be ar, en or tr.' => 'the_response_language_must_be_ar_en_or_tr',
        'The storefront country must be one of: :value, or empty.' => 'the_storefront_country_must_be_one_of_or_empty',
        'The webhook address must be an https URL.' => 'the_webhook_address_must_be_an_https_url',
        'Only an actual cost can be approved: an estimate or a missing cost has nothing to approve.' => 'only_an_actual_cost_can_be_approved_an_estimate_or_a_missing_cost_has_nothing_to_approve',
        'Only an actual cost can be reconciled with an invoice.' => 'only_an_actual_cost_can_be_reconciled_with_an_invoice',
        'Only a charge (an actual or reconciled cost) can be disputed: an estimate or a missing cost is not a charge.' => 'only_a_charge_an_actual_or_reconciled_cost_can_be_disputed_an_estimate_or_a_missing_cost_is_not_a_charge',
        'Only a disputed cost can be resolved.' => 'only_a_disputed_cost_can_be_resolved',
        'The provider item id is required.' => 'the_provider_item_id_is_required',
        'Only an admin-owned physical product can be mapped to a provider.' => 'only_an_admin_owned_physical_product_can_be_mapped_to_a_provider',
        'This product is owned by another provider and cannot be mapped here.' => 'this_product_is_owned_by_another_provider_and_cannot_be_mapped_here',
        'This provider item is already mapped to another store product.' => 'this_provider_item_is_already_mapped_to_another_store_product',
        'Move the product off this provider before retiring its mapping.' => 'move_the_product_off_this_provider_before_retiring_its_mapping',
        'The file does not exist or cannot be read.' => 'the_file_does_not_exist_or_cannot_be_read',
        'The file holds no city.' => 'the_file_holds_no_city',
        'The file holds no item code.' => 'the_file_holds_no_item_code',
        'The statement is empty.' => 'the_statement_is_empty',
        'The header row lacks: :value.' => 'the_header_row_lacks',
    ];

    public static function of(string $refusal): string
    {
        if (isset(self::KNOWN[$refusal])) {
            return translate(self::KNOWN[$refusal]);
        }

        foreach (self::KNOWN as $written => $key) {
            [$before, $after] = explode(self::FILLED_IN, $written) + [1 => null];
            if ($after !== null && str_starts_with($refusal, $before) && str_ends_with($refusal, $after)) {
                return str_replace(self::FILLED_IN, substr($refusal, strlen($before), strlen($refusal) - strlen($before) - strlen($after)), translate($key));
            }
        }

        return $refusal;
    }
}
