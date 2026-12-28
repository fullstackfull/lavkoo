{{-- What the visits bought for: one amount where everything was sold in one currency, else each currency by itself. --}}
@php
    $revenue = $totals['revenue'];
    $sums = $revenue['by_currency'] ?? ($revenue['value'] ? [['currency_code' => $revenue['currency_code'] ?? null, 'revenue' => $revenue['value']]] : []);
@endphp
<section class="k-pane k-taken" data-k-metric="revenue">
    <header class="k-pane__head">
        <h2 class="k-title">{{ translate('what_the_visits_bought_for') }}</h2>
        <a class="k-round k-round--small k-pane__more" href="{{ route('admin.analytics.section', ['section' => 'revenue', ...$window->asked()]) }}" aria-label="{{ translate('revenue') }}"><x-k.icon name="arrow-out" :size="16" :directional="true" /></a>
    </header>
    @if ($sums)
        <ul>
            @foreach ($sums as $taken)
                @php($market = \App\Services\Analytics\Reporting\WordsOfTheVisits::marketOf($taken['currency_code']))
                <li>
                    @if ($market)<x-k.flag :market="$market" :size="22" />@else<x-k.icon name="coins" :size="20" />@endif
                    <strong dir="ltr">{{ amountWithCode(amount: $taken['revenue'], currencyCode: $taken['currency_code']) }}</strong>
                </li>
            @endforeach
        </ul>
        @if (count($sums) > 1)<p class="k-note">{{ translate('totals_of_different_currencies_are_not_added') }}</p>@endif
    @else
        <p class="k-taken__none">{{ translate('no_visit_bought_anything_in_this_period') }}</p>
    @endif
</section>
