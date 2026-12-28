{{-- One unit on one line: what was paid for it (solid), what bringing it in cost (paler), and the rest of its price. Expects $beside (CostBesidePrice) and $currency. --}}
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@php $shares = $beside->shares(); @endphp
<span @class(['k-unit-line', 'is-under' => $beside->isUnderItsCost(), 'is-alone' => $beside->price === null]) aria-hidden="true"
      style="--k-paid:{{ $shares['paid'] }};--k-way-in:{{ $shares['way_in'] }};--k-asked:{{ $shares['asked'] }}"><i></i><i></i></span>
<span class="k-unit-said">
    <span><small>{{ translate('unit_cost') }}</small><b class="k-num">{{ CostFormat::amount($beside->cost, $currency) }}</b></span>
    @if ($beside->landed->isPositive())<span class="is-way-in"><small>{{ translate('landed') }}</small><b class="k-num">{{ CostFormat::amount($beside->landed, $currency) }}</b></span>@endif
    @if ($beside->price === null)
        <span class="is-far is-quiet"><small>{{ translate('no_price_in_this_currency') }}</small></span>
    @elseif ($beside->isUnderItsCost())
        <span class="is-far is-lacking"><small>{{ translate('sells_under_its_cost_by') }}</small><b class="k-num">{{ CostFormat::amount($beside->between()->abs(), $currency) }}</b></span>
        <span><small>{{ translate('selling_price') }}</small><b class="k-num">{{ CostFormat::amount($beside->price, $currency) }}</b></span>
    @else
        <span class="is-far"><small>{{ translate('left_between_cost_and_price') }}</small><b class="k-num">{{ CostFormat::amount($beside->between(), $currency) }}</b></span>
        <span><small>{{ translate('selling_price') }}</small><b class="k-num">{{ CostFormat::amount($beside->price, $currency) }}</b></span>
    @endif
</span>
