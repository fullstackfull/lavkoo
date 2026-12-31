{{-- Whether those who bought come back, in one currency at a time. Each month draws those who bought first in it as a bar, and the dark part of it is who bought again. --}}
@php
    use App\Services\Analytics\Reporting\WhatEachWayEarned;
    use App\Services\Analytics\Reporting\WordsOfTheVisits;
    use Illuminate\Support\Carbon;

    $buyers = $data['buyers'];
    $code = $data['money'];
    $of = $buyers[$code] ?? null;
    $most = max(1, (int) collect($of['months'] ?? [])->max('buyers'));
    $amount = static fn (float $sum): string => amountWithCode(amount: $sum, currencyCode: $code);
    $days = static fn (?float $between): string => $between === null ? '—' : translate('days') . ': ' . number_format($between, $between < 10 ? 1 : 0);
@endphp
@if ($of === null)
    <section class="k-pane"><x-k.empty scene="shelf" :title="translate('nobody_with_an_account_has_bought_yet')" :text="translate('the_first_order_of_a_customer_with_an_account_opens_this_page')" /></section>
@else
    @if (count($buyers) > 1)
        <div class="k-segments k-again__moneys" data-k-segments role="group" aria-label="{{ translate('currency') }}">
            @foreach (array_keys($buyers) as $each)
                <a href="{{ route('admin.analytics.section', ['section' => 'buyers', 'money' => $each]) }}" @if ($each === $code) aria-current="true" @endif><bdi>{{ $each }}</bdi></a>
            @endforeach
        </div>
    @endif
    <section class="k-pane k-wall k-again" aria-label="{{ translate('buyers') }}">
        <header class="k-wall__head">
            <b class="k-wall__answer k-num">{{ $of['total']['again_pct'] }}%</b>
            <p><strong>{{ translate('of_those_who_bought_came_back_and_bought_again') }}</strong>{{ translate('one_basket_is_one_purchase_and_an_order_that_was_cancelled_or_came_back_is_none') }}
                @if ($of['without_an_account']) {{ translate('purchases_without_an_account_which_nobody_can_recognise') }}: <b class="k-num">{{ number_format($of['without_an_account']) }}</b>@endif</p>
        </header>
        <dl class="k-again__facts">
            <div><dt>{{ translate('what_a_customer_is_worth_so_far') }}</dt><dd dir="ltr">{{ $amount($of['total']['worth']) }}</dd></div>
            <div><dt>{{ translate('customers_who_bought') }}</dt><dd>{{ number_format($of['total']['buyers']) }}</dd></div>
            <div><dt>{{ translate('purchases_for_each_customer') }}</dt><dd>{{ round($of['total']['purchases'] / $of['total']['buyers'], 2) }}</dd></div>
            <div><dt>{{ translate('days_between_two_purchases') }}</dt><dd>{{ $of['total']['days_between'] === null ? '—' : number_format($of['total']['days_between'], $of['total']['days_between'] < 10 ? 1 : 0) }}</dd></div>
        </dl>
    </section>
    <section class="k-pane k-again__months" data-k-few aria-label="{{ translate('by_the_month_of_the_first_purchase') }}">
        <header class="k-pane__head">
            <h2 class="k-title">{{ translate('by_the_month_of_the_first_purchase') }}</h2>
            <ul class="k-legend"><li><i class="is-again"></i>{{ translate('bought_again') }}</li><li><i></i>{{ translate('bought_once') }}</li></ul>
            @if ($data['may_export'])<a class="k-round k-round--small k-pane__more" href="{{ route('admin.analytics.buyers-export') }}" aria-label="{{ translate('export_csv') }}" data-k-tip="{{ translate('export_csv') }}"><x-k.icon name="download" :size="16" /></a>@endif
        </header>
        <ol>
            @foreach ($of['months'] as $month => $row)
                <li @if ($loop->index >= 12) hidden @endif>
                    <b>{{ dateForItsReaders(Carbon::createFromFormat('!Y-m', $month), 'F Y') }}</b>
                    <span class="k-again__bar" style="--k-wide: {{ round(100 * $row['buyers'] / $most, 1) }}%; --k-again: {{ $row['again_pct'] }}%; --k-turn: {{ min(12, $loop->index) }}" tabindex="0"
                        data-k-tip="{{ translate('bought_again') }}: {{ number_format($row['again']) }} / {{ number_format($row['buyers']) }}"><i></i></span>
                    <span class="k-again__share k-num"><strong>{{ $row['again_pct'] }}%</strong>{{ number_format($row['again']) }} / {{ number_format($row['buyers']) }}</span>
                    <span class="k-again__days">{{ $days($row['days_between']) }}</span>
                    <span class="k-again__worth"><small>{{ translate('for_each_customer') }}</small><bdi dir="ltr">{{ $amount($row['worth']) }}</bdi></span>
                </li>
            @endforeach
        </ol>
        @if (count($of['months']) > 12)<button type="button" class="k-btn k-btn--ghost" data-k-few-more>{{ translate('show_all') }}: {{ count($of['months']) }}</button>@endif
        <p class="k-note">{{ translate('whoever_bought_first_lately_has_had_less_time_to_come_back') }}</p>
    </section>
    <section class="k-pane k-from" data-k-few aria-label="{{ translate('by_the_source_of_the_first_purchase') }}">
        <header class="k-pane__head"><h2 class="k-title">{{ translate('by_the_source_of_the_first_purchase') }}</h2></header>
        <div class="k-from__scroll">
            <table>
                <thead><tr>@foreach (['source', 'customers_who_bought', 'bought_again', 'days_between_two_purchases', 'what_a_customer_is_worth_so_far'] as $heading)<th scope="col">{{ translate($heading) }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach ($of['sources'] as $source => $row)
                    <tr @if ($loop->index >= 8) hidden @endif>
                        <th scope="row">@if ($source === WhatEachWayEarned::NOT_MEASURED)<span tabindex="0" data-k-tip="{{ translate('their_visit_was_not_measured_or_is_no_longer_kept') }}">{{ translate('not_measured') }}</span>@else<bdi>{{ WordsOfTheVisits::of(dimension: 'source', key: (string) $source) }}</bdi>@endif</th>
                        <td>{{ number_format($row['buyers']) }}</td>
                        <td>{{ $row['again_pct'] }}%</td>
                        <td>{{ $row['days_between'] === null ? '—' : number_format($row['days_between'], $row['days_between'] < 10 ? 1 : 0) }}</td>
                        <td class="is-money"><bdi dir="ltr">{{ $amount($row['worth']) }}</bdi></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if (count($of['sources']) > 8)<button type="button" class="k-btn k-btn--ghost" data-k-few-more>{{ translate('show_all') }}: {{ count($of['sources']) }}</button>@endif
    </section>
@endif
