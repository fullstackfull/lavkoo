{{-- One dimension told line by line, the longest first. It stands under the drawing of its page and holds the figures the drawing leaves out.
     $breakdown, $title, $label what a line is; $dimension its name in the file that can be taken along; $counts sessions | events | pageviews;
     $earned what each line took in each currency (WhatEachWayEarned), where one sum would be of several; $first how many lines stand open;
     showVisitors and showCarts add a figure, showEngagement, showOrders and showRevenue leave one out; $foot is a sentence under the lines. --}}
@php
    use App\Services\Analytics\Reporting\WordsOfTheVisits;

    $rows = $breakdown['rows'] ?? [];
    $counts ??= collect($rows)->every(static fn (array $row): bool => (int) $row['sessions'] === 0) ? 'events' : 'sessions';
    $counted ??= ['sessions' => translate('visits'), 'events' => translate('times'), 'pageviews' => translate('times_opened')][$counts];
    $rows = $counts === 'sessions' ? $rows : collect($rows)->sortByDesc($counts)->values()->all();
    $all = $breakdown['truncated'] ?? false ? 0 : array_sum(array_column($rows, $counts));
    $shareOf = static fn (array $row): ?float => $counts === 'sessions' ? $row['share'] : ($all > 0 ? round(100 * $row[$counts] / $all, 1) : null);
    $first ??= 8;
    $isAnAmount = ($breakdown['currency_code'] ?? null) !== null;
    $hasMoney = ($showRevenue ?? true) && ($isAnAmount || !empty($earned));
    $most = max(1, (int) collect($rows)->max($counts));
@endphp
<section class="k-pane k-lines-of" data-k-few="{{ $first }}" aria-label="{{ $title }}">
    <header class="k-pane__head">
        <h2 class="k-title">{{ $title }}</h2>
        @isset($note)<span class="k-note">{{ $note }}</span>@endisset
        @if ($rows !== [] && isset($dimension))
            <a class="k-round k-round--small" href="{{ route('admin.analytics.export', ['dimension' => $dimension, ...$window->asked()]) }}" aria-label="{{ translate('export_csv') }}: {{ $title }}" data-k-tip="{{ translate('export_csv') }}"><x-k.icon name="download" :size="16" /></a>
        @endif
    </header>
    @if ($rows === [])
        @if (in_array($breakdown['state'] ?? 'no_traffic', ['ok', 'no_traffic'], true))
            <p class="k-note">{{ translate('no_traffic_in_this_period') }}</p>
        @else
            @include('admin-views.analytics.sections._empty', ['state' => $breakdown['state']])
        @endif
    @else
        <table class="k-lines-of__table">
            <thead>
            <tr>
                <th scope="col">{{ $label ?? translate('key') }}</th>
                <th scope="col" class="is-figure">{{ $counted }}</th>
                @if ($showVisitors ?? false)<th scope="col" class="is-figure is-second">{{ translate('visitors') }}</th>@endif
                @if ($showCarts ?? false)<th scope="col" class="is-figure is-second">{{ translate('into_the_cart') }}</th>@endif
                @if ($showEngagement ?? true)<th scope="col" class="is-figure is-second">{{ translate('left_at_the_first_page') }}</th>@endif
                @if ($showOrders ?? true)<th scope="col" class="is-figure is-second">{{ translate('orders') }}</th>@endif
                @if ($hasMoney)<th scope="col" class="is-figure is-second is-money">{{ translate('revenue') }}</th>@endif
            </tr>
            </thead>
            <tbody>
            @foreach ($rows as $row)
                @php
                    $isGone = $row['deleted'] ?? false;
                    $name = $row['name'] ?? WordsOfTheVisits::of(dimension: $words ?? $dimension ?? '', key: (string) $row['key']);
                    $taken = $isAnAmount ? ($row['revenue'] > 0 ? [amountWithCode(amount: $row['revenue'], currencyCode: $breakdown['currency_code'])] : [])
                        : collect($earned[$row['key']] ?? [])->map(static fn (array $sum, string $code): string => amountWithCode(amount: $sum['revenue'], currencyCode: $code))->values()->all();
                @endphp
                <tr @if ($loop->index >= $first) hidden @endif>
                    <th scope="row" @class(['has-a-picture' => $row['picture'] ?? false])>
                        @if ($row['picture'] ?? false)<img src="{{ $row['picture'] }}" alt="" loading="lazy">@endif
                        @if ($isGone)
                            <span class="is-gone" data-k-tip="{{ translate('this_record_has_been_deleted_since') }}">#{{ $row['key'] }}{{ session('direction') === 'rtl' ? '،' : ',' }} {{ translate('deleted') }}</span>
                        @else
                            <span><bdi>{{ $name }}</bdi></span>
                            @if ($showsKey ?? false)@if ($name !== (string) $row['key'])<code dir="ltr">{{ $row['key'] }}</code>@endif @endif
                        @endif
                        <i class="k-lines-of__long" style="--k-share: {{ round(100 * $row[$counts] / $most, 2) }}%" aria-hidden="true"></i>
                    </th>
                    <td class="is-figure"><b class="k-num">{{ number_format($row[$counts]) }}</b><small>{{ $shareOf($row) === null ? '' : percentInFigures(figure: $shareOf($row)) }}</small></td>
                    @if ($showVisitors ?? false)<td class="is-figure is-second" data-label="{{ translate('visitors') }}">{{ $row['visitors'] === null ? '—' : number_format($row['visitors']) }}</td>@endif
                    @if ($showCarts ?? false)<td @class(['is-figure is-second', 'is-none' => !$row['cart_adds']]) data-label="{{ translate('into_the_cart') }}">{{ number_format($row['cart_adds']) }}</td>@endif
                    @if ($showEngagement ?? true)<td class="is-figure is-second" data-label="{{ translate('left_at_the_first_page') }}">{{ $row['bounce_rate'] !== null ? percentInFigures(figure: $row['bounce_rate']) : '—' }}</td>@endif
                    @if ($showOrders ?? true)<td @class(['is-figure is-second', 'is-none' => !$row['orders']]) data-label="{{ translate('orders') }}">{{ number_format($row['orders']) }}</td>@endif
                    @if ($hasMoney)
                        <td @class(['is-figure is-second is-money', 'is-none' => $taken === []]) data-label="{{ translate('revenue') }}">
                            @forelse (array_slice($taken, 0, 2) as $written)<span><bdi dir="ltr">{{ $written }}</bdi></span>@empty — @endforelse
                            @if (count($taken) > 2)<button type="button" class="k-lines-of__other" data-k-tip="{{ $name }}" data-k-tip-note="{{ implode("\n", $taken) }}">{{ translate('and_others') }}: {{ count($taken) - 2 }}</button>@endif
                        </td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
        @isset($foot)<p class="k-note">{{ $foot }}</p>@endisset
        @if (count($rows) > $first || ($breakdown['truncated'] ?? false))
            <footer class="k-lines-of__foot">
                @if (count($rows) > $first)<button type="button" class="k-btn k-btn--ghost" data-k-few-more>{{ translate('show_all') }}: {{ count($rows) }}</button>@endif
                @if ($breakdown['truncated'] ?? false)
                    <p class="k-note">{{ translate('the_rest_beyond_this_list') }}: {{ number_format($breakdown['other']) }}</p>
                @endif
            </footer>
        @endif
    @endif
</section>
