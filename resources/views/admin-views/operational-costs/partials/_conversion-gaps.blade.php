{{-- What a figure left out because its currency has no recorded exchange rate, naming the currencies, or nothing when nothing was left out. Expects $gaps (App\Services\OperationalCosts\Profit\ConversionGaps). --}}
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@if (! $gaps->isEmpty())
    <span class="k-cost-figure__state is-open">{{ translate('incomplete') }}: {{ CostLabels::noExchangeRate($gaps) }}</span>
@endif
