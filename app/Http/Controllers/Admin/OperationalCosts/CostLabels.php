<?php

namespace App\Http\Controllers\Admin\OperationalCosts;

use App\Enums\OperationalCosts\CostClass;
use App\Enums\OperationalCosts\CostComponent;
use App\Enums\SalesChannels\SalesChannel;
use App\Services\OperationalCosts\Profit\ConversionGaps;
use App\Services\OperationalCosts\Reports\CostFalls;
use App\Services\OperationalCosts\Reports\ProfitFilters;
use App\Services\OperationalCosts\Reports\ProfitLine;
use App\Services\OperationalCosts\Returns\ReturnDecisionService;
use App\Services\OperationalCosts\Sales\SaleCostService;
use Illuminate\Support\Facades\Session;

/**
 * The words of the cost screens that come from a stored value (why a cost is missing, what kind of company a contract is with, where an entry came from).
 *
 * Every key such a value can turn into is listed in TRANSLATION_KEYS, so the translations can be written from this list. A value that is not in it
 * (a reason a newer version of the services starts to write) is shown as it is: it never becomes a translation key of its own, so a stored value can not
 * add a key to the language files.
 *
 * Enum labels do not belong here: they come from the enum's own labelKey().
 */
final class CostLabels
{
    public const TRANSLATION_KEYS = [
        // The kind of company a contract or an invoice is with.
        'party_type_fulfillment_provider', 'party_type_carrier', 'party_type_marketplace', 'party_type_payment_gateway', 'party_type_supplier', 'party_type_other',

        // Why a cost is missing.
        'missing_reason_no_contract', 'missing_reason_supplier_not_asked_yet', 'missing_reason_rate_unknown', 'missing_reason_not_in_contract', 'missing_reason_no_matching_rule', 'missing_reason_outside_price_list', 'missing_reason_unknown_calc_method',
        'missing_reason_city_unknown', 'missing_reason_country_unknown', 'missing_reason_payment_method_unknown', 'missing_reason_sales_channel_unknown',
        'missing_reason_service_level_unknown', 'missing_reason_weight_unknown', 'missing_reason_value_unknown', 'missing_reason_volume_unknown',
        'missing_reason_destination_unknown', 'missing_reason_stock_unknown', 'missing_reason_awaiting_channel_statement', 'missing_reason_product_cost_unknown',
        'missing_reason_inventory_location_unknown', 'missing_reason_cost_layers_short', 'missing_reason_supplier_cost_unknown', 'missing_reason_fx_unavailable',
        'missing_reason_product_not_linked', 'missing_reason_vendor_owned_goods', 'missing_reason_settlement_tariff_missing',

        // Where a cost entry came from, what it is about, and whether it has been split.
        'entry_source_rule', 'entry_source_supplier_bill', 'entry_source_invoice', 'entry_source_layer', 'entry_source_provider_field', 'entry_source_manual', 'entry_source_channel_api', 'entry_source_payment_settlement',
        'entry_subject_shipment', 'entry_subject_external_shipment', 'entry_subject_channel_order', 'entry_subject_invoice_item', 'entry_subject_order',
        'entry_subject_order_line', 'entry_subject_channel_order_line', 'entry_subject_location_period', 'entry_subject_channel_account',
        'allocation_status_not_applicable', 'allocation_status_pending', 'allocation_status_allocated', 'allocation_status_unallocated',

        // The figures a cost was worked out from, and how a cost of several things was split between them.
        'calc_input_method', 'calc_input_basis', 'calc_input_rule_id', 'calc_input_contract_id', 'calc_input_invoice_id', 'calc_input_invoice_number',
        'calc_input_line', 'calc_input_unit_amount', 'calc_input_unit_cost', 'calc_input_landed_unit_cost', 'calc_input_estimate_unit_cost',
        'calc_input_estimate_basis', 'calc_input_percent', 'calc_input_fixed', 'calc_input_base_value', 'calc_input_clamped', 'calc_input_count',
        'calc_input_units', 'calc_input_quantity', 'calc_input_days', 'calc_input_multiplied_by', 'calc_input_factor', 'calc_input_weight_kg',
        'calc_input_volume_m3', 'calc_input_step_limit', 'calc_input_extra_steps', 'calc_input_extra_unit', 'calc_input_outside_price_list', 'calc_input_zone',
        'calc_input_city', 'calc_input_country', 'calc_input_tier_from', 'calc_input_tier_to', 'calc_input_mode', 'calc_input_value', 'calc_input_pieces',
        'calc_input_layer_id', 'calc_input_covered', 'calc_input_shortfall', 'calc_input_provider_item_id', 'calc_input_reverses', 'calc_input_outside_layers',
        'calc_basis_zone', 'calc_basis_weight_kg', 'calc_basis_volume_m3', 'calc_basis_open_layers_average', 'calc_basis_consumed_layers_average',
        'calc_basis_product_purchase_price', 'calc_basis_last_purchase_order', 'calc_clamped_min', 'calc_clamped_max', 'allocation_basis_quantity',
        'allocation_basis_weight', 'allocation_basis_value', 'allocation_basis_equal',

        'allocation_target_product', 'allocation_target_order_line', 'allocation_target_channel_order_line', 'allocation_target_shipment_item',

        // The tabs of the cost entries page.
        'entries_view_all', 'entries_view_shipment', 'entries_view_storage', 'entries_view_marketplace', 'entries_view_payment', 'entries_view_missing',

        // Invoices, their lines and their reconciliation.
        'invoice_kind_service', 'invoice_kind_purchase', 'invoice_kind_marketplace_statement', 'invoice_kind_direct_purchase', 'invoice_kind_direct_credit_note',
        'invoice_status_draft', 'invoice_status_under_review', 'invoice_status_approved', 'invoice_status_disputed', 'invoice_status_void',
        'invoice_item_match_unmatched', 'invoice_item_match_matched', 'invoice_item_match_partial', 'invoice_item_match_disputed', 'invoice_item_match_ignored',
        'invoice_warning_same_invoice_number', 'invoice_warning_same_file', 'invoice_warning_items_do_not_add_up', 'invoice_warning_looks_like_invoice',
        'reconciliation_status_matched', 'reconciliation_status_variance', 'reconciliation_status_unmatched_invoice', 'reconciliation_status_unmatched_estimate',
        'reconciliation_status_disputed', 'reconciliation_status_resolved',
        'reconciliation_resolution_accept', 'reconciliation_resolution_dispute', 'reconciliation_resolution_write_off',
        'line_error_too_few_columns', 'line_error_too_many_columns', 'line_error_invalid_date', 'line_error_unknown_component', 'line_error_invalid_amount',
        'line_error_invalid_currency', 'line_error_invalid_quantity', 'line_error_too_many_lines',

        // Stock cost layers.
        'layer_source_purchase_invoice', 'layer_source_purchase_order', 'layer_source_manual', 'layer_source_opening_balance', 'layer_source_transfer', 'layer_source_transfer_in',
        'layer_source_return', 'layer_source_adjustment',
        'layer_status_open', 'layer_status_depleted', 'layer_status_void',
        'consumer_type_order_line', 'consumer_type_channel_order_line', 'consumer_type_transfer', 'consumer_type_write_off',

        // Contracts: what happened to one, how a rule is calculated, and the figures and conditions it holds.
        'contract_revision_created', 'contract_revision_updated', 'contract_revision_rule_added', 'contract_revision_rule_changed', 'contract_revision_rule_removed',
        'contract_revision_activated', 'contract_revision_superseded', 'contract_revision_archived',
        'calc_method_help_fixed', 'calc_method_help_percent', 'calc_method_help_percent_plus_fixed', 'calc_method_help_per_unit', 'calc_method_help_per_shipment',
        'calc_method_help_per_order', 'calc_method_help_per_day', 'calc_method_help_by_weight', 'calc_method_help_by_volume', 'calc_method_help_by_zone',
        'calc_method_help_tiered_quantity', 'calc_method_help_tiered_value',
        'multiply_by_none', 'multiply_by_units', 'multiply_by_volume_m3',
        'tier_mode_flat', 'tier_mode_per_unit',
        'condition_cities', 'condition_countries', 'condition_payment_methods', 'condition_sales_channels', 'condition_service_levels',
        'condition_min_weight_kg', 'condition_max_weight_kg', 'condition_min_value', 'condition_max_value',
        'paid_by_cash_on_delivery', 'paid_by_cod', 'paid_by_prepaid', 'paid_by_digital_payment', 'paid_by_wallet',

        // Profitability.
        'profit_dimension_product', 'profit_dimension_order', 'profit_dimension_channel', 'profit_dimension_provider',
        'sale_state_open', 'sale_state_shipped', 'sale_state_delivered', 'sale_state_cancelled', 'sale_state_returned',
        'profit_note_revenue_not_convertible', 'profit_note_channel_amounts_missing', 'profit_note_amount_not_convertible', 'profit_note_total_does_not_add_up', 'profit_note_tax_not_separated',
        'profit_note_cost_not_convertible',

        // Why a return decision was refused.
        'return_refused_nothing_to_decide', 'return_refused_unknown_return_event', 'return_refused_claim_units_must_all_be_decided', 'return_refused_use_the_claim',
        'return_refused_stale_form', 'return_refused_more_than_sold', 'return_refused_not_linked', 'return_refused_no_location', 'return_refused_location_unknown', 'return_refused_no_cost_recognised',
        'return_refused_more_than_taken_from_stock',

        // The exports.
        'report_title_entries', 'report_title_missing', 'report_title_profit', 'report_title_invoices',
        'report_help_entries', 'report_help_missing', 'report_help_profit', 'report_help_invoices',
    ];

    /** The text for a stored value, or the value itself when this version has no words for it. A missing value is a dash. */
    public static function of(string $family, ?string $value): string
    {
        if ($value === null || $value === '') {
            return CostFormat::DASH;
        }
        $key = $family . '_' . $value;

        return in_array($key, self::TRANSLATION_KEYS, true) ? (string) translate($key) : $value;
    }

    /**
     * The kinds of cost between what was sold and what stays, in words.
     *
     * @return array<string, string>
     */
    public static function kindsOfCost(): array
    {
        $kinds = [];
        foreach (CostClass::cases() as $kind) {
            $kinds[$kind->value] = (string) translate($kind->labelKey());
        }

        return $kinds + [CostFalls::RETURNS => (string) translate('returns'), CostFalls::TOGETHER => (string) translate('costs')];
    }

    /** A translated sentence with its :placeholders filled in, so that a translator can set each number where the sentence needs it. */
    public static function filled(?string $sentence, array $values): string
    {
        return strtr((string) $sentence, array_combine(
            array_map(static fn (string $name): string => ':' . $name, array_keys($values)),
            array_map(strval(...), $values),
        ));
    }

    /** A sales channel by name; a channel this version does not know is shown as it is. */
    public static function channel(?string $channel): string
    {
        $case = SalesChannel::tryFrom((string) $channel);
        if ($case !== null) {
            return (string) translate($case->labelKey());
        }

        return $channel === null || $channel === '' ? CostFormat::DASH : $channel;
    }

    /** A kind of cost by name; one this version does not know is shown as it is. */
    public static function component(string $component): string
    {
        $case = CostComponent::tryFrom($component);

        return $case === null ? $component : (string) translate($case->labelKey());
    }

    /** A company that handles shipments, by the name the fulfillment settings give it. */
    public static function provider(?string $provider): string
    {
        if ($provider === null || $provider === '') {
            return CostFormat::DASH;
        }

        return $provider === ProfitFilters::NO_PROVIDER ? (string) translate('no_provider') : (string) config('fulfillment.providers.' . $provider . '.label', $provider);
    }

    /**
     * How complete a figure is, in words: what was missing in the sales it adds up, never a bare total.
     *
     * For a group of sales it counts the sales with a gap and the costs missing in them; for one sale (`$pendingCosts` given) it names the gap itself: the costs
     * that could not be determined and the ones still waiting for the real charge. A figure with a gap in its amounts (`$hasGaps`: no exchange rate) or a cost nobody
     * determined is never "Complete", even when no sale of it is counted (a product row adds up sale lines, not sales).
     */
    public static function completeness(int $incompleteSales, int $missingCosts, ?int $pendingCosts = null, bool $hasGaps = false): string
    {
        if ($incompleteSales === 0 && $missingCosts === 0 && !$hasGaps) {
            return (string) translate('complete');
        }
        $said = [(string) translate('incomplete')];
        if ($pendingCosts === null && $incompleteSales > 0) {
            $said[] = self::counted($incompleteSales, (string) translate('sales'));
        }
        if ($missingCosts > 0) {
            $said[] = self::counted($missingCosts, (string) translate('missing'));
        }
        if ($pendingCosts > 0) {
            $said[] = self::counted($pendingCosts, (string) translate('pending'));
        }

        return self::listed($said);
    }

    /** How many of a thing: its name, then the number, which reads the same in every language. */
    public static function counted(int $count, string $thing): string
    {
        return $thing . ': ' . $count;
    }

    /** Several things in one breath, with the comma of the language that is read. @param array<int, string> $parts */
    public static function listed(array $parts): string
    {
        return implode(Session::get('direction') === 'rtl' ? '، ' : ', ', $parts);
    }

    /** The kind of an invoice; one whose kind this version has no words for is an invoice like any other. */
    public static function invoiceKind(string $kind): string
    {
        return in_array('invoice_kind_' . $kind, self::TRANSLATION_KEYS, true) ? self::of('invoice_kind', $kind) : (string) translate('Invoice');
    }

    /** What a cost layer came in with: the number of a document as it is written, or the claim a return was decided for. */
    public static function layerReference(string $reference): string
    {
        return str_starts_with($reference, ReturnDecisionService::CLAIM_PREFIX)
            ? translate('claim') . ' ' . substr($reference, strlen(ReturnDecisionService::CLAIM_PREFIX))
            : $reference;
    }

    /** The note of a cost entry: the ones the ledger wrote itself in the language of the reader, a person's own as they are. */
    public static function noteSaid(string $note): string
    {
        foreach ([
            SaleCostService::NOTE_RESTOCKED => translate('the_units_went_back_to_stock'),
            SaleCostService::NOTE_RESTOCK_CANCELLED => translate('the_units_went_back_to_stock_and_then_the_sale_was_cancelled'),
        ] as $written => $said) {
            if (str_starts_with($note, $written)) {
                $reference = substr($note, strlen($written));

                return str_starts_with($reference, ReturnDecisionService::MANUAL_PREFIX) ? (string) $said : self::listed([(string) $said, self::layerReference($reference)]);
            }
        }

        return $note;
    }

    /** What a figure left out for want of an exchange rate, in words: "no exchange rate for EUR, USD". */
    public static function noExchangeRate(ConversionGaps $gaps): string
    {
        return self::filled(translate('no_exchange_rate_for_currencies'), ['currencies' => self::listed($gaps->currencies())]);
    }

    /** The completeness of one line of a profit report: of its estimated figures, or (`$settled`) of its actual ones. */
    public static function lineCompleteness(ProfitLine $line, bool $settled): string
    {
        return self::completeness(
            $settled ? $line->incompleteActual : $line->incompleteEstimated,
            $line->missing,
            $line->pending === null ? null : ($settled ? $line->pending : 0),
            hasGaps: !$line->gaps()->isEmpty(),
        );
    }

    /**
     * The values a family has words for, in the order they are listed.
     *
     * @return list<string>
     */
    public static function values(string $family): array
    {
        $prefix = $family . '_';

        return array_values(array_map(
            static fn (string $key): string => substr($key, strlen($prefix)),
            array_filter(self::TRANSLATION_KEYS, static fn (string $key): bool => str_starts_with($key, $prefix)),
        ));
    }
}
