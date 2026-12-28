@extends('layouts.seller.app')

@section('title', translate('nav_seller_home'))

@php
    use App\Services\Marketplace\OpenDoors;
    use App\Services\SellerCenter\Revenue;
    use App\Services\SellerCenter\Shell;

    $doors = app(OpenDoors::class);
    $mayReadTheMoney = $doors->may('finance.view');
    $periodUrl = fn (string $key) => request()->fullUrlWithQuery(['period' => $key]);
    $compareUrl = request()->fullUrlWithQuery(['compare' => $compare ? '0' : '1']);

    /* What was sold, one currency at a time: the columns of the days, the same days before them, and what they add up to. */
    $days = $trend === null ? 0 : max(count($trend['current'] ?? []), count($trend['by_currency'][0]['current'] ?? []));
    $dayAt = fn (int $index, int $back) => now()->subDays($days - 1 - $index + $back);
    $written = fn (string $format, int $back = 0): array => array_map(fn (int $index): string => dateForItsReaders($dayAt($index, $back), $format), $days > 0 ? range(0, $days - 1) : []);
    $sold = collect($trend === null ? [] : (($trend['by_currency'] ?? []) ?: [['currency_code' => $trend['currency_code'] ?? $currency, 'current' => $trend['current'], 'previous' => $trend['previous']]]))
        ->map(function (array $line) {
            $sum = array_sum($line['current']);
            $change = Revenue::change($sum, array_sum($line['previous']));

            return $line + ['sum' => $sum, 'isEmpty' => $sum <= 0 && array_sum($line['previous']) <= 0,
                'delta' => $change === null ? null : ($change > 0 ? '+' : '') . $change . '%', 'improving' => $change === null ? null : $change >= 0];
        })->sortByDesc('sum')->values();
    $drawn = [
        'words' => ['sold' => translate('sales'), 'day' => translate('Day'), 'before' => translate('the_days_before'), 'nothing' => translate('no_sales_in_this_period')],
        'period' => translate($period),
        'labels' => $written($days > 31 ? 'j/n' : ($days > 7 ? 'j' : 'D')), 'marks' => $written('j M'), 'long' => $written('l j F'),
        'beforeLabels' => $written($days > 31 ? 'j/n' : ($days > 7 ? 'j' : 'D'), $days), 'beforeMarks' => $written('j M', $days), 'beforeLong' => $written('l j F', $days),
        'each' => $sold->map(fn (array $line): array => [
            'text' => amountWithCode(0, $line['currency_code']), 'decimals' => strlen(explode('.', amountWithoutCode(0, $line['currency_code']))[1] ?? ''),
            'values' => $line['current'], 'before' => $compare ? $line['previous'] : [],
        ])->all(),
    ];

    /* The figures that have no currency; the money of the period stands over the columns. */
    $counted = collect($kpis ?? [])->reject(fn (array $kpi): bool => $kpi['key'] === 'sales' || (($kpi['money'] ?? false) && ($kpi['value'] === null || !$mayReadTheMoney)));

    $waiting = $briefing['waiting'] ?? [];
    $needs = $briefing === null ? [] : [
        ['count' => $briefing['issues']['critical'] ?? 0, 'text' => translate('cannot_wait_any_longer'), 'tone' => 'warning', 'leads' => true, 'scene' => 'hourglass', 'href' => Shell::route('seller.issues.index', ['tab' => 'critical'])],
        ['count' => $waiting['sla_at_risk'] ?? 0, 'text' => translate('close_to_the_promised_hour'), 'href' => Shell::route('seller.orders.index', ['view' => 'sla_risk'])],
        ['count' => $waiting['awaiting_shipment'] ?? 0, 'text' => translate('wait_to_be_packed_and_sent'), 'href' => Shell::route('seller.orders.index', ['view' => 'ship_today'])],
        ['count' => $waiting['returns_to_answer'] ?? 0, 'text' => translate('returns_wait_for_your_answer'), 'href' => Shell::route('seller.returns.index') ?? Shell::page('vendor/refund/index/pending')],
    ];

    $needs = array_values(array_filter($needs, static fn (array $need): bool => $need['href'] !== null));

    /* How near each rate stands to the limit of the marketplace, not a score out of nowhere. */
    $thresholds = app(\App\Services\Marketplace\SlaService::class)->thresholds();
    $limits = $health === null ? [] : [
        ['label' => translate('cancellation'), 'value' => $health['cancellation_rate'] ?? 0, 'limit' => $thresholds['cancellation_rate'] ?? null],
        ['label' => translate('return_rate'), 'value' => $health['return_rate'] ?? 0, 'limit' => $thresholds['return_rate'] ?? null],
        ['label' => translate('refund_rate'), 'value' => $health['refund_rate'] ?? 0, 'limit' => $thresholds['refund_rate'] ?? null],
    ];
    $share = fn (mixed $rate): string => number_format((float) $rate * 100, 1) . '%';
    $isRanked = $topProducts !== null && !$topProducts['refused_because'];
    $shelf = $isRanked ? $topProducts['rows'] : ($mostSold ?? []);
    $rankedBy = $isRanked ? 'revenue' : 'units';
    $tallest = max(1, (float) collect($shelf)->max($rankedBy));
@endphp

@section('content')
    <x-k.area name="shop-day" />
    <div class="k-course">
        <x-k.page-header :title="translate('nav_seller_home')">
            <x-slot:actions>
                <div class="k-segments" data-k-segments role="group" aria-label="{{ translate('period') }}">
                    @foreach ($periods as $key)
                        <a href="{{ $periodUrl($key) }}" @if ($key === $period) aria-current="true" @endif>{{ translate($key) }}</a>
                    @endforeach
                </div>
                <a class="k-course__beside {{ $compare ? 'is-on' : '' }}" href="{{ $compareUrl }}" role="switch" aria-checked="{{ $compare ? 'true' : 'false' }}"><i aria-hidden="true"></i>{{ translate('with_the_days_before') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        <div class="k-course__first">
            @if ($mayReadTheMoney)
                <section class="k-pane k-earned k-course__sold" aria-labelledby="what-was-sold" @if ($sold->isNotEmpty()) data-k-course="{{ json_encode($drawn, JSON_UNESCAPED_UNICODE) }}" @endif>
                    <header class="k-pane__head">
                        <h2 class="k-title" id="what-was-sold">{{ translate('what_was_sold') }}</h2>
                        @if ($sold->count() > 1)
                            <div class="k-segments k-earned__money" data-k-segments role="group" aria-label="{{ translate('currency') }}">
                                @foreach ($sold as $line)<button type="button" value="{{ $loop->index }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $line['currency_code'] }}</button>@endforeach
                            </div>
                        @endif
                        @if ($sold->isNotEmpty())<button type="button" class="k-round k-earned__turn" aria-pressed="false" data-k-as-table aria-label="{{ translate('show_as_a_table') }}" data-k-tip="{{ translate('show_as_a_table') }}"><x-k.icon name="table" :size="17" /></button>@endif
                    </header>
                    @if ($trend === null)
                        @include('seller-views.partials._not-answered')
                    @else
                        @foreach ($sold as $line)
                            <p class="k-course__sum" data-k-sum="{{ $loop->index }}" @if (!$loop->first) hidden @endif>
                                <b class="k-num">{{ amountWithCode($line['sum'], $line['currency_code']) }}</b>
                                @if ($compare) @include('seller-views.partials._change', ['delta' => $line['delta'], 'improving' => $line['improving']]) @endif
                            </p>
                        @endforeach
                        <div class="k-earned__sky" role="group" aria-label="{{ translate('what_was_sold') }}"></div>
                        <div class="k-earned__table" tabindex="0" hidden></div>
                        <ul class="k-legend">
                            <li><i class="k-key" style="--p-key: var(--p-sand)"></i>{{ translate('this_period') }}</li>
                            @if ($compare)<li><i class="k-key" style="--p-key: var(--p-before)"></i>{{ translate('the_days_before') }}</li>@endif
                            <li class="k-course__counts">{{ translate('delivered_orders_count_as_sold') }}</li>
                        </ul>
                    @endif
                </section>
            @endif

            <div class="k-course__needs">
                <h2>{{ translate('what_needs_you_today') }}</h2>
                @if ($briefing === null)
                    @include('seller-views.partials._not-answered')
                @else
                    <x-k.attention :items="$needs" />
                    <p>{{ translate('open_now') }}: <b class="k-num">{{ $briefing['issues']['total'] ?? 0 }}</b> {{ translate('due_today') }}: <b class="k-num">{{ $briefing['issues']['due_today'] ?? 0 }}</b>
                        @if ($towerUrl = Shell::route('seller.control-tower'))<a href="{{ $towerUrl }}">{{ translate('nav_control_tower') }}</a>@endif</p>
                @endif
            </div>
        </div>

        @if ($kpis === null)
            @include('seller-views.partials._not-answered')
        @else
            <dl class="k-course__figures">
                @foreach ($counted as $kpi)
                    <div>
                        <dt>{{ translate($kpi['key']) }}</dt>
                        <dd class="k-num">{{ $kpi['value'] === null ? translate('no_orders_yet') : (($kpi['rate'] ?? false) ? number_format($kpi['value'], 1) . '%' : (($kpi['money'] ?? false) ? amountWithCode($kpi['value'], $kpi['currency_code'] ?? $currency) : number_format($kpi['value']))) }}</dd>
                        @if ($compare)<dd>@include('seller-views.partials._change', ['delta' => $kpi['delta'], 'improving' => $kpi['improving']])</dd>@endif
                    </div>
                @endforeach
            </dl>
        @endif

        @if ($doors->may('products.view'))
            <section class="k-pane k-bestsellers">
                <header class="k-pane__head">
                    <h2 class="k-title">{{ translate('top_products') }}</h2>
                    @if ($mayReadTheMoney && $topProducts !== null && $topProducts['refused_because'])<span class="k-note">{{ translate('by_pieces_because_the_money_is_of_more_than_one_currency') }}</span><span class="visually-hidden">{{ translate($topProducts['refused_because']) }}</span>@endif
                    @if ($goodsUrl = Shell::route('seller.products.index'))<a class="k-round k-pane__more" href="{{ $goodsUrl }}" aria-label="{{ translate('nav_products') }}" data-k-tip="{{ translate('nav_products') }}"><x-k.icon name="arrow-out" :size="17" :directional="true" /></a>@endif
                </header>
                @if ($topProducts === null)
                    @include('seller-views.partials._not-answered')
                @elseif ($shelf === [] && $isRanked)
                    <x-k.empty scene="shelf" :title="translate('no_sales_in_this_period')" :text="translate('the_products_that_sell_appear_here_ranked_by_revenue')" />
                @else
                    <ol class="k-niches" style="--k-niches: {{ max(1, count($shelf)) }}">
                        @foreach ($shelf as $product)
                            <li>
                                <a class="k-niche" href="{{ url('vendor/products/view/' . $product['id']) }}" style="--k-share: {{ round($product[$rankedBy] / $tallest, 3) }}">
                                    <span class="k-niche__value">{{ translate('sold') }}: <span class="k-num">{{ number_format($product['units']) }}</span></span>
                                    <span class="k-niche__arch"><img src="{{ getStorageImages(path: ($pictures ?? [])[$product['id']] ?? '', type: 'backend-product') }}" alt="" loading="lazy"></span>
                                    <span class="k-niche__name" data-k-tip="{{ translate('SKU') }} {{ $product['sku'] }}"><bdi>{{ $product['name'] }}</bdi></span>
                                    <span class="k-niche__money">
                                        @if ($isRanked)<span class="k-num">{{ amountWithCode($product['revenue'], $topProducts['currency_code'] ?? $currency) }}</span>@endif
                                        <small class="{{ $product['stock'] <= 0 ? 'is-out' : '' }}">{{ $product['stock'] <= 0 ? translate('out_of_stock') : translate('in_stock') . ': ' . number_format($product['stock']) }}</small>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        @endif

        <div class="k-course__last">
            @if ($mayReadTheMoney)
                <section class="k-pane k-purse k-course__purse" aria-label="{{ translate('payout') }}">
                    @if ($balances === null)
                        @include('seller-views.partials._not-answered', ['words' => translate('the_balance_service_did_not_answer')])
                    @else
                        @foreach ($balances ?: [$currency => []] as $code => $held)
                            @php
                                $held += ['pending' => 0.0, 'available' => 0.0, 'reserved' => 0.0, 'paid' => 0.0, 'withdrawable' => 0.0, 'balance' => 0.0];
                                $rows = \App\Services\Marketplace\VendorLedger::rowsOf(held: $held);
                            @endphp
                            <div class="k-purse__one">
                                @include('vendor-views.dashboard.partials._jar', ['key' => $code, 'free' => $rows['available'] + min(0, $held['reserved']), 'held' => $held['pending'], 'away' => abs($held['reserved'])])
                                <div class="k-purse__said">
                                    <h2>{{ translate('vendor_Wallet') }} ({{ $code }})</h2>
                                    <p class="k-purse__lead"><b class="k-num">{{ accountMoney($code, abs($held['withdrawable'])) }}</b> <span>{{ $held['withdrawable'] < 0 ? translate('it_will_be_taken_from_what_you_earn_next') : translate('withdrawable_now') }}</span></p>
                                    <dl>
                                        <div class="is-free"><dt>{{ translate('the_return_period_is_over') }}</dt><dd class="k-num">{{ accountMoney($code, $rows['available']) }}</dd></div>
                                        @if ($rows['settling'] > 0)
                                            <div class="is-within"><dt>{{ translate('in_a_settlement_being_prepared') }}</dt><dd class="k-num">{{ accountMoney($code, $rows['settling']) }}</dd></div>
                                        @endif
                                        <div class="is-held"><dt>{{ translate('pending_in_return_window') }}</dt><dd class="k-num">{{ accountMoney($code, $held['pending']) }}</dd></div>
                                        <div class="is-away"><dt>{{ translate('reserved_for_payouts') }}</dt><dd class="k-num">{{ accountMoney($code, abs($held['reserved'])) }}</dd></div>
                                        <div class="is-paid"><dt>{{ translate('paid_out') }}</dt><dd class="k-num">{{ accountMoney($code, abs($held['paid'])) }}</dd></div>
                                    </dl>
                                </div>
                            </div>
                        @endforeach
                        @if ($payoutUrl = Shell::route('seller.finance.index'))
                            <footer class="k-purse__end"><a class="k-btn k-btn--primary" href="{{ $payoutUrl }}">{{ translate('request_payout') }}</a></footer>
                        @endif
                    @endif
                </section>
            @endif

            @if ($health !== null)
                @php $tier = $health['tier'] ?? null; @endphp
                <section class="k-pane k-course__health">
                    <header class="k-pane__head">
                        <h2 class="k-title">{{ translate('account_health') }}</h2>
                        <x-k.badge :tone="match ($tier) { 'at_risk' => 'danger', 'watch' => 'warning', 'good' => 'success', default => 'neutral' }">{{ translate(match ($tier) { 'at_risk' => 'at_risk', 'watch' => 'watch', 'good' => 'healthy', default => 'not_measured_yet' }) }}</x-k.badge>
                    </header>
                    <p>{{ translate('how_near_you_stand_to_the_limits_of_the_marketplace') }}</p>
                    <ul>
                        @foreach ($limits as $row)
                            @php $part = $row['limit'] > 0 ? min(100, (float) $row['value'] / (float) $row['limit'] * 100) : null; @endphp
                            <li class="k-meter {{ $part === null ? 'is-empty' : ($part >= 100 ? 'is-over' : ($part >= 75 ? 'is-near' : '')) }}">
                                <span class="k-meter__said"><span>{{ $row['label'] }}</span><b class="k-num">{{ $share($row['value']) }}</b>@if ($row['limit'] !== null)<span>{{ translate('of') }} <span class="k-num">{{ $share($row['limit']) }}</span></span>@endif</span>
                                @if ($part !== null)<i class="k-meter__bar" style="--k-part:{{ round($part, 1) }}" aria-hidden="true"></i>@endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($performanceUrl = Shell::route('seller.performance.index'))<a class="k-btn k-btn--secondary" href="{{ $performanceUrl }}">{{ translate('nav_seller_performance') }}</a>@endif
                </section>
            @endif
        </div>
    </div>
@endsection
