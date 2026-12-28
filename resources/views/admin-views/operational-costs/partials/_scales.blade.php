{{-- What is asked for and what was counted on the two pans of one pair of scales. Expects $beside (InvoiceBesideOurs), $currency (string), $total (what the whole invoice asks for) and $wait (?string: why nothing lies on them yet). --}}
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@php
    $weighed = $beside->compared > 0;
    $more = $beside->difference();
@endphp
<section @class(['k-scales', 'is-empty' => ! $weighed]) aria-label="{{ translate('what_the_company_asks_for') }} / {{ translate('what_we_counted') }}" @if ($weighed) style="--k-lean:{{ $beside->lean() }}deg" @endif>
    <div class="k-scales__beam" aria-hidden="true"></div>
    <div class="k-scales__pan is-asked"><i aria-hidden="true"></i>
        <div><span>{{ translate('what_the_company_asks_for') }}</span><strong class="k-num">{{ $weighed ? CostFormat::amount($beside->asked, $currency) : CostFormat::amount($total, $currency) }}</strong></div></div>
    <div class="k-scales__post">
        @if ($weighed)
            <b @class(['k-num', 'is-level' => $more->isZero()])>{{ $more->isPositive() ? '+' : '' }}{{ CostFormat::amount($more, $currency) }}</b>
            @if ($beside->percent() !== null && ! $more->isZero())<span class="k-num">{{ CostFormat::percent($beside->percent()) }}</span>@endif
            <span>{{ $more->isZero() ? translate('both_sides_are_equal') : ($more->isPositive() ? translate('asked_more_than_counted') : translate('asked_less_than_counted')) }}</span>
        @else
            {{ $wait }}
        @endif
    </div>
    <div class="k-scales__pan is-counted"><i aria-hidden="true"></i>
        <div><span>{{ translate('what_we_counted') }}</span><strong class="k-num">{{ $weighed ? CostFormat::amount($beside->counted, $currency) : translate('not_yet') }}</strong></div></div>
    @if ($beside->notFoundLines > 0)
        <p>{{ translate('not_on_the_scales_nothing_of_ours_beside_it') }}: <span class="k-num">{{ CostFormat::amount($beside->notFound, $currency) }}</span></p>
    @endif
</section>
