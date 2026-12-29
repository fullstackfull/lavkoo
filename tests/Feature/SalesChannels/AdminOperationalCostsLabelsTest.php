<?php

namespace Tests\Feature\SalesChannels;

use App\Http\Controllers\Admin\OperationalCosts\CostLabels;
use App\Http\Controllers\Admin\OperationalCosts\RefusalInWords;
use App\Services\OperationalCosts\Exceptions\InvalidContractChange;
use App\Services\OperationalCosts\Profit\ProfitRow;
use App\Services\OperationalCosts\Reports\ProfitLine;
use App\Services\OperationalCosts\Returns\InvalidReturnDecision;
use App\Services\OperationalCosts\Returns\ReturnDecisionService;
use App\Services\OperationalCosts\Sales\SaleCostService;
use App\Services\OperationalCosts\Support\Money;
use RuntimeException;

/** The words of the cost screens that come from a stored value: every value has them, and a value nobody wrote words for is shown as it is. */
class AdminOperationalCostsLabelsTest extends AdminPagesTestCase
{
    public function test_every_key_is_lower_case_snake_case_and_listed_once(): void
    {
        $keys = CostLabels::TRANSLATION_KEYS;

        $this->assertSame(array_values(array_unique($keys)), $keys, 'A key is listed once.');
        foreach ($keys as $key) {
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9]*(_[a-z0-9]+)+$/', $key);
        }
    }

    public function test_a_known_value_is_translated_and_an_unknown_one_is_shown_as_it_is_without_becoming_a_key(): void
    {
        $this->assertSame(translate('missing_reason_no_contract'), CostLabels::of('missing_reason', 'no_contract'));
        $this->assertSame('a_reason_a_newer_version_writes', CostLabels::of('missing_reason', 'a_reason_a_newer_version_writes'));
        $this->assertSame('—', CostLabels::of('missing_reason', null));
        $this->assertSame('—', CostLabels::of('missing_reason', ''));
        $this->assertSame('party_type_made_up', CostLabels::of('party_type', 'party_type_made_up'), 'Nothing outside the list is ever looked up in the language files.');
    }

    public function test_the_values_of_a_family_are_the_ones_it_lists_in_order(): void
    {
        $this->assertSame(['all', 'shipment', 'storage', 'marketplace', 'payment', 'missing'], CostLabels::values('entries_view'));
        $this->assertSame(['accept', 'dispute', 'write_off'], CostLabels::values('reconciliation_resolution'));
        $this->assertSame(['none', 'units', 'volume_m3'], CostLabels::values('multiply_by'));
        $this->assertSame(['flat', 'per_unit'], CostLabels::values('tier_mode'));
        $this->assertSame([], CostLabels::values('no_such_family'));
    }

    public function test_every_stored_state_the_services_write_has_words(): void
    {
        foreach ([
            'entry_source' => ['rule', 'invoice', 'layer', 'provider_field', 'manual', 'channel_api'],
            'allocation_status' => ['not_applicable', 'pending', 'allocated', 'unallocated'],
            'invoice_status' => ['draft', 'under_review', 'approved', 'disputed', 'void'],
            'invoice_kind' => ['service', 'purchase', 'marketplace_statement'],
            'invoice_item_match' => ['unmatched', 'matched', 'partial', 'disputed', 'ignored'],
            'reconciliation_status' => ['matched', 'variance', 'unmatched_invoice', 'unmatched_estimate', 'disputed', 'resolved'],
            'party_type' => ['fulfillment_provider', 'carrier', 'marketplace', 'payment_gateway', 'supplier', 'other'],
            'layer_status' => ['open', 'depleted', 'void'],
            'sale_state' => ['open', 'shipped', 'delivered', 'cancelled', 'returned'],
        ] as $family => $values) {
            $this->assertSame($values, array_values(array_intersect($values, CostLabels::values($family))), $family);
        }
    }

    public function test_a_figure_is_called_complete_only_when_nothing_is_missing_and_nothing_was_left_out(): void
    {
        $this->assertSame(translate('complete'), CostLabels::completeness(0, 0));
        $this->assertSame(translate('incomplete'), CostLabels::completeness(0, 0, hasGaps: true), 'An amount left out for want of an exchange rate, in a figure that counts no sales (a product).');
        $this->assertSame(translate('incomplete') . ', ' . translate('missing') . ': 2', CostLabels::completeness(0, 2), 'A cost nobody determined, in a figure that counts no sales.');
        $this->assertSame(translate('incomplete') . ', ' . translate('sales') . ': 3, ' . translate('missing') . ': 1', CostLabels::completeness(3, 1));
        $this->assertSame(translate('incomplete') . ', ' . translate('pending') . ': 1', CostLabels::completeness(1, 0, pendingCosts: 1), 'One sale names its own gap.');
        $this->assertSame(translate('complete'), CostLabels::completeness(0, 0, pendingCosts: 0));
    }

    public function test_every_refusal_a_return_decision_can_give_has_words(): void
    {
        foreach (InvalidReturnDecision::reasons() as $reason) {
            $this->assertSame(translate('return_refused_' . $reason), CostLabels::of('return_refused', $reason), $reason);
            $this->assertNotSame($reason, CostLabels::of('return_refused', $reason), "{$reason} has no words.");
        }
    }

    public function test_a_channel_is_named_by_its_label_and_a_channel_this_version_does_not_know_by_itself(): void
    {
        $this->assertSame(translate('sales_channel_trendyol'), CostLabels::channel('trendyol'));
        $this->assertSame('myspace', CostLabels::channel('myspace'));
        $this->assertSame('—', CostLabels::channel(null));
    }

    public function test_a_provider_is_named_by_the_fulfillment_settings_and_none_has_its_own_word(): void
    {
        $this->assertSame('Torod Point', CostLabels::provider('torod_point'));
        $this->assertSame('a-new-courier', CostLabels::provider('a-new-courier'));
        $this->assertSame(translate('no_provider'), CostLabels::provider('none'));
        $this->assertSame('—', CostLabels::provider(null));
    }

    public function test_completeness_names_the_gap_and_never_calls_a_figure_with_a_gap_complete(): void
    {
        $this->assertSame(translate('complete'), CostLabels::completeness(0, 0));
        $this->assertSame(translate('incomplete') . ', ' . translate('sales') . ': 3', CostLabels::completeness(3, 0));
        $this->assertSame(translate('incomplete') . ', ' . translate('sales') . ': 3, ' . translate('missing') . ': 5', CostLabels::completeness(3, 5));
        $this->assertSame(translate('incomplete') . ', ' . translate('missing') . ': 2, ' . translate('pending') . ': 1', CostLabels::completeness(1, 2, 1), 'For one sale the costs that are the gap are named.');
        $this->assertSame(translate('incomplete') . ', ' . translate('pending') . ': 1', CostLabels::completeness(1, 0, 1));
        $this->assertSame(translate('incomplete'), CostLabels::completeness(1, 0, 0), 'Incomplete for another reason (its revenue is not certain).');
    }

    public function test_a_line_is_judged_by_the_figure_it_is_asked_about(): void
    {
        $sale = new ProfitLine(source: $this->row(), key: 'order:1', label: 'ORD-1', orders: 1, units: null, missing: 0, pending: 2, incompleteEstimated: 0, incompleteActual: 1);

        $this->assertSame(translate('complete'), CostLabels::lineCompleteness($sale, settled: false), 'Waiting for the real charge does not make an estimate incomplete.');
        $this->assertSame(translate('incomplete') . ', ' . translate('pending') . ': 2', CostLabels::lineCompleteness($sale, settled: true));
    }

    private function row(): ProfitRow
    {
        $row = new ProfitRow('x', 'x');
        $row->revenue = Money::of('1');

        return $row;
    }

    public function test_a_figure_a_line_and_a_number_are_named_and_an_unknown_sentence_stays(): void
    {
        $this->assertStringContainsString((string) translate('rule_amount'), RefusalInWords::of(new InvalidContractChange("'amount' cannot be negative.")));
        $this->assertStringContainsString(' 3: ', RefusalInWords::of(new InvalidContractChange('Line 3: the amount must be a number.')));
        $this->assertStringEndsWith(': #12', RefusalInWords::of(new InvalidContractChange('The dates overlap contract #12 of the same company: end it, or make this a new version of it.')));
        $this->assertSame('Something new.', RefusalInWords::of(new RuntimeException('Something new.')));
    }

    public function test_a_note_the_ledger_wrote_itself_is_told_in_the_readers_words_and_a_persons_own_stays(): void
    {
        $this->assertSame('The units went back to stock, Claim C-7', CostLabels::noteSaid(SaleCostService::NOTE_RESTOCKED . ReturnDecisionService::CLAIM_PREFIX . 'C-7'));
        $this->assertSame('The units went back to stock', CostLabels::noteSaid(SaleCostService::NOTE_RESTOCKED . ReturnDecisionService::MANUAL_PREFIX . '2'));
        $this->assertSame(
            'The units went back to stock, then the sale was cancelled, Claim C-7',
            CostLabels::noteSaid(SaleCostService::NOTE_RESTOCK_CANCELLED . ReturnDecisionService::CLAIM_PREFIX . 'C-7'),
        );
        $this->assertSame('We never asked for this', CostLabels::noteSaid('We never asked for this'));
    }
}
