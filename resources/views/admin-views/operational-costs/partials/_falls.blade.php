{{-- The falls: from what was sold, step by step down to what stays; every cost begins where the one before it ended. What is settled is solid, what is still an estimate is hatched.
     Expects $falls (CostFalls), $revenue (Money), $kinds (labels), $currency; optional $range (the period, for the way to the entries of a kind). --}}
@use('App\Enums\OperationalCosts\CostClass')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Services\OperationalCosts\Reports\CostFalls')
@php $drawn = $falls->drawnAgainst($revenue); @endphp
<ol @class(['k-costfalls', 'is-cut' => $drawn['cutAt'] !== null, 'is-loss' => $drawn['isLoss'], 'is-dry' => $revenue->isZero() && $falls->steps === []]) aria-label="{{ translate('from_what_was_sold_to_what_stays') }}">
    <li class="is-sold" style="--k-turn:0"><span class="k-costfalls__name">{{ translate('sold') }}</span><span class="k-costfalls__track" aria-hidden="true"><i class="k-costfalls__rest" style="--k-wide:{{ $drawn['sold'] }}"></i></span><b class="k-num">{{ CostFormat::amount($revenue) }}</b></li>
    @foreach ($drawn['steps'] as ['step' => $step, 'from' => $from, 'wide' => $wide])
        <li @class(['is-back' => $step->key === CostFalls::RETURNS, 'is-given-back' => $step->estimated->isNegative()]) style="--k-turn:{{ $loop->iteration }};--k-from:{{ $from }};--k-wide:{{ $wide }};--k-sure:{{ $step->settledShare() }}">
            <span class="k-costfalls__name">
                @if (isset($range) && CostClass::tryFrom($step->key))<a href="{{ route('admin.operational-costs.entries.index', ['class' => $step->key] + $range) }}">{{ $kinds[$step->key] }}</a>@else{{ $kinds[$step->key] }}@endif
                @if ($step->missing > 0)<small>{{ translate('missing') }}: {{ $step->missing }}</small>@endif
            </span>
            <span class="k-costfalls__track" aria-hidden="true"><i class="k-costfalls__rest"></i><i class="k-costfalls__cost"></i></span>
            <b class="k-num">{{ $step->estimated->isNegative() ? CostFormat::amount($step->estimated->abs()) : CostFormat::amount($step->estimated->negated()) }}</b>
        </li>
    @endforeach
    <li class="is-left" style="--k-turn:{{ count($drawn['steps']) + 1 }};--k-from:{{ $drawn['staysFrom'] }};--k-wide:{{ $drawn['stays'] }}"><span class="k-costfalls__name">{{ $drawn['isLoss'] ? translate('is_lost') : translate('stays') }}</span><span class="k-costfalls__track" aria-hidden="true"><i class="k-costfalls__stays"></i></span><b class="k-num">{{ CostFormat::amount($revenue->minus($falls->estimated)) }}</b></li>
</ol>
@if ($drawn['cutAt'] !== null)
    <p class="k-costfalls__cut">{{ translate('the_costs_are_small_beside_what_was_sold_so_the_drawing_begins_at') }} <b class="k-num">{{ CostFormat::amount($drawn['cutAt'], $currency) }}</b></p>
@endif
