{{-- What each source or campaign brought in, with a column for each currency, so what stands under each other can be compared and nothing has to be added. $breakdown, $earned (WhatEachWayEarned), $codes, $dimension, $title, $label --}}
@php
    use App\Services\Analytics\Reporting\WhatEachWayEarned;
    use App\Services\Analytics\Reporting\WordsOfTheVisits;

    $ofNobody = $earned[WhatEachWayEarned::NOT_MEASURED] ?? [];
    $earned = array_diff_key($earned, [WhatEachWayEarned::NOT_MEASURED => true]);
    $isAnAmount = ($breakdown['currency_code'] ?? null) !== null;
    $columns = $isAnAmount ? [$breakdown['currency_code']] : array_slice($codes, 0, 9);
    $lines = collect($breakdown['rows'] ?? [])->where('orders', '>', 0)->sortByDesc('orders')->values();
    $tops = $isAnAmount ? [$breakdown['currency_code'] => $lines->max('revenue')]
        : collect($columns)->mapWithKeys(static fn (string $code): array => [$code => collect($earned)->max(static fn (array $way): float => $way[$code]['revenue'] ?? 0.0)])->all();
@endphp
<section class="k-pane k-from" data-k-few aria-label="{{ $title }}">
    <header class="k-pane__head">
        <h2 class="k-title">{{ $title }}</h2>
        @if ($lines->isNotEmpty())<a class="k-round k-round--small k-pane__more" href="{{ route('admin.analytics.export', ['dimension' => $dimension, ...$window->asked()]) }}" aria-label="{{ translate('export_csv') }}: {{ $title }}" data-k-tip="{{ translate('export_csv') }}"><x-k.icon name="download" :size="16" /></a>@endif
    </header>
    @if ($lines->isEmpty() && !$ofNobody)
        <p class="k-note">{{ translate('no_visit_bought_anything_in_this_period') }}</p>
    @else
        <div class="k-from__scroll">
            <table>
                <thead><tr><th scope="col">{{ $label }}</th><th scope="col">{{ translate('orders') }}</th>
                    @foreach ($columns as $code)
                        @php($market = WordsOfTheVisits::marketOf($code))
                        <th scope="col" class="is-money"><span>@if ($market)<x-k.flag :market="$market" :size="18" />@endif<bdi>{{ $code }}</bdi></span></th>
                    @endforeach
                </tr></thead>
                <tbody>
                @foreach ($lines as $line)
                    <tr @if ($loop->index >= 8) hidden @endif>
                        <th scope="row"><bdi>{{ WordsOfTheVisits::of(dimension: $dimension, key: (string) $line['key']) }}</bdi></th>
                        <td>{{ number_format($line['orders']) }}</td>
                        @foreach ($columns as $code)
                            @php($took = $isAnAmount ? $line['revenue'] : ($earned[$line['key']][$code]['revenue'] ?? 0))
                            <td @class(['is-money', 'is-none' => !$took, 'is-top' => $took > 0 && $took >= $tops[$code]])>@if ($took)<bdi dir="ltr">{{ amountWithoutCode(amount: $took, currencyCode: $code) }}</bdi>@else—@endif</td>
                        @endforeach
                    </tr>
                @endforeach
                @if ($ofNobody)
                    <tr>
                        <th scope="row"><span tabindex="0" data-k-tip="{{ translate('sold_to_visitors_who_did_not_agree_to_be_measured') }}">{{ translate('not_measured') }}</span></th>
                        <td>{{ number_format(array_sum(array_column($ofNobody, 'orders'))) }}</td>
                        @foreach ($columns as $code)
                            @php($took = $ofNobody[$code]['revenue'] ?? 0)
                            <td @class(['is-money', 'is-none' => !$took])>@if ($took)<bdi dir="ltr">{{ amountWithoutCode(amount: $took, currencyCode: $code) }}</bdi>@else—@endif</td>
                        @endforeach
                    </tr>
                @endif
                </tbody>
            </table>
        </div>
        @if ($lines->count() > 8)<button type="button" class="k-btn k-btn--ghost" data-k-few-more>{{ translate('show_all') }}: {{ $lines->count() }}</button>@endif
    @endif
</section>
