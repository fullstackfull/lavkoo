@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
{{-- Says that amounts were left out for want of an exchange rate, and in which currencies. Expects $gaps (App\Services\OperationalCosts\Profit\ConversionGaps). --}}
@if (! $gaps->isEmpty())
    <p class="k-cost-word is-warning" role="alert" data-profit-gap="exchange-rate"><x-k.icon name="coins" :size="17" /><span><strong>{{ translate('this_figure_is_less_than_certain') }}</strong>
        {{ CostLabels::filled(translate('profit_no_exchange_rate_note'), ['currencies' => CostLabels::listed($gaps->currencies())]) }}</span></p>
@endif
