@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
{{-- Warns that some sales have no cost recorded at all: their profit is only their revenue, which a margin would show as a perfect one. Expects $report (App\Services\OperationalCosts\Reports\ProfitReport). --}}
@php $uncosted = $report->uncostedSales(); @endphp
@if ($uncosted > 0)
    <p class="k-cost-word is-warning" role="alert"><x-k.icon name="eye-off" :size="17" /><span><strong>{{ CostLabels::filled(translate('sales_have_no_cost_recorded_at_all'), ['count' => $uncosted]) }}</strong>
        {{ translate('their_profit_is_only_their_revenue_until_their_costs_are_recorded') }}</span></p>
@endif
