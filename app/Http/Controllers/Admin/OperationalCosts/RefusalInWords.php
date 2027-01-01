<?php

namespace App\Http\Controllers\Admin\OperationalCosts;

use App\Services\DirectSupply\Support\SupplyRefusal;
use Throwable;

/**
 * Why a change to a contract, an invoice or a cost was refused, in the language of the reader. The services say it in English for the log and the tests; the sentences they can say
 * to a person who filled in a form are listed here. A sentence that is not in the list is shown as the service said it, and never becomes a translation key.
 */
class RefusalInWords
{
    private const SENTENCES = [
        '~^A contract without a single active price rule~' => 'refused_no_rule_yet',
        '~^A new version must start after~' => 'refused_starts_too_early',
        '~^A percentage cannot be more than 100~' => 'refused_percent_over_100',
        '~^A purchase invoice needs the location~' => 'refused_purchase_without_location',
        '~^A tier ends before it starts~' => 'refused_tier_ends_early',
        '~^A void invoice cannot be approved~' => 'refused_void_invoice',
        '~^A zone needs at least one city~' => 'refused_zone_without_place',
        '~^Activating a contract needs a reason~' => 'refused_activation_without_reason',
        '~^All prices of a contract are in~' => 'refused_other_currency',
        '~^An approved invoice is not edited~' => 'refused_approved_stays',
        '~^At least one step is required~' => 'refused_no_step',
        '~^At least one tier is required~' => 'refused_no_tier',
        '~^At least one zone is required~' => 'refused_no_zone',
        '~^Each value tier has either~' => 'refused_amount_or_percent',
        '~^Only a draft can be archived~' => 'refused_only_drafts_archived',
        '~^Steps must be in increasing order~' => 'refused_steps_in_order',
        '~^The company, its name and a currency~' => 'refused_company_missing',
        '~^The contract ends before it starts~' => 'refused_contract_ends_early',
        '~^The invoice period ends before~' => 'refused_period_ends_early',
        '~^The invoice total and dates~' => 'refused_invoice_total_or_dates',
        '~^The lines are linked to purchase orders of different~' => 'refused_different_suppliers',
        '~^The minimum charge is above~' => 'refused_minimum_over_maximum',
        '~^The reconciliation tolerance must~' => 'refused_tolerance_not_percent',
        '~^The figure \'(?<field>[^\']+)\' must be a number above zero~' => 'refused_term_not_above_zero',
        '~^The start and end dates must be dates~' => 'refused_dates_not_dates',
        '~^This contract already has a draft~' => 'refused_draft_exists',
        '~^This contract is in force~' => 'refused_contract_in_force',
        '~^This invoice has lines that may be goods~' => 'refused_goods_already_received',
        '~^This invoice is linked to purchase order lines~' => 'refused_purchase_orders_off',
        '~^Tiers must not overlap~' => 'refused_tiers_in_order',
        '~^The dates overlap contract (?<number>#\d+)~' => 'refused_dates_overlap',
        '~^This invoice looks like invoice (?<number>#\d+)~' => 'refused_looks_like_a_copy',
        '~^The figure \'(?<field>[^\']+)\' is required~' => 'refused_figure_missing',
        '~^\'(?<field>[^\']+)\' cannot be negative~' => 'refused_figure_negative',
        '~^\'(?<field>[^\']+)\' must be a number~' => 'refused_figure_not_a_number',
        '~^\'(?<field>[^\']+)\' must be more than zero~' => 'refused_figure_zero',
        '~^Line (?<line>\d+): purchase order line \d+ is not there any more~' => 'refused_line_order_gone',
        '~^Line (?<line>\d+): a line can be linked~' => 'refused_line_link_purchase_only',
        '~^Line (?<line>\d+): a line linked to a purchase order~' => 'refused_line_same_product',
        '~^Line (?<line>\d+): every line of an invoice~' => 'refused_line_currency',
        '~^Line (?<line>\d+): purchase order line .* does not exist~' => 'refused_line_order_unknown',
        '~^Line (?<line>\d+): the amount must be a number~' => 'refused_line_amount',
        '~purchase order line \d+ cannot be made into a cost layer~' => 'refused_line_no_layer',
        '~^No exchange rate between (?<number>[A-Z]{3}) and~' => 'refused_no_exchange_rate',
        '~^Only an actual cost can be approved~' => 'refused_approve_actual_only',
        '~^Only a charge~' => 'refused_dispute_charge_only',
        '~^Only a disputed cost can be resolved~' => 'refused_resolve_disputed_only',
        '~^A resolution needs a note~' => 'refused_decision_note',
    ];

    /** The figures of a price rule by the names the services use; a condition has its own words. */
    private const FIGURES = [
        'amount' => 'rule_amount',
        'percent' => 'rule_percentage',
        'min' => 'rule_minimum_charge',
        'max' => 'rule_maximum_charge',
        'from' => 'from',
        'to' => 'to',
        'up_to_kg' => 'rule_up_to_kg',
        'up_to_m3' => 'rule_up_to_m3',
        'extra_per_kg' => 'rule_extra_charge_per_step',
        'extra_per_m3' => 'rule_extra_charge_per_step',
        'extra_step_kg' => 'rule_extra_step_size',
        'extra_step_m3' => 'rule_extra_step_size',
    ];

    public static function of(Throwable $refusal): string
    {
        if ($refusal instanceof SupplyRefusal) {
            return $refusal->said();
        }
        foreach (self::SENTENCES as $pattern => $key) {
            if (preg_match($pattern, $refusal->getMessage(), $parts) === 1) {
                return self::said($key, $parts);
            }
        }

        return $refusal->getMessage();
    }

    /** @param array<int|string, string> $parts */
    private static function said(string $key, array $parts): string
    {
        $sentence = (string) translate($key);

        return match (true) {
            isset($parts['line']) => translate('line') . ' ' . $parts['line'] . ': ' . $sentence,
            isset($parts['number']) => $sentence . ': ' . $parts['number'],
            isset($parts['field']) => $sentence . ': ' . self::figure($parts['field']),
            default => $sentence,
        };
    }

    private static function figure(string $name): string
    {
        $key = self::FIGURES[$name] ?? null;

        return $key === null ? CostLabels::of('condition', $name) : (string) translate($key);
    }
}
