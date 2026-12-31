{{-- What the vendors sold for as water: it flows together from the orders, the shipping and the tax, gives its branches away, and what reaches the end is theirs. --}}
@php
    use App\Services\Reports\HowARiverDivides;

    $sources = ['earn_from_order' => 'orders', 'earn_from_shipping' => 'shipping', 'tax_collected' => 'tax'];
    $branches = ['commission_given' => 'commission', 'discount_given' => 'discount', 'refund_given' => 'refund', 'deliveryman_incentive' => 'deliveryman_incentive'];
@endphp
<section class="k-pane k-night k-stage k-river-stage" data-k-cut="top-end">
    <a class="k-round k-round--lamp k-round--large k-cut__button" href="{{ route('admin.report.vendor-earning-excel-export', ['date_type'=>$date_type, 'from'=>$from, 'to'=>$to]) }}" aria-label="{{ translate('export') }}" data-k-tip="{{ translate('export') }}"><x-k.icon name="download" :size="20" /></a>
    @foreach ($total_earning_blocks as $block)
        @php
            $rows = $rowsOf($block);
            $summed = static fn (array $names): array => collect($names)->map(static fn (string $words, string $name): float => (float) $rows->sum($name))->all();
            [$comes, $goes] = [$summed($sources), $summed($branches)];
            $river = HowARiverDivides::drawn(sources: $comes, branches: $goes);
        @endphp
        <div class="k-river-stage__one" {{ $money->marks($block) }}>
            <div class="k-lead">
                <h2 class="k-lead__name">{{ translate('total_Earning') }}</h2>
                <b class="k-lead__value" data-k-earned data-k-count="{{ $block['statistics']['total_earning'] }}">{{ orderMoney(order: $block, amount: $block['statistics']['total_earning']) }}</b>
                <span class="k-lead__facts"><span>{{ translate('vendors') }}: <b class="k-num">{{ number_format($data['total_seller']) }}</b></span></span>
            </div>
            @if ($river['stream'])
                <div @class(['k-river', 'is-tight' => mb_strlen(orderMoney(order: $block, amount: $block['statistics']['total_earning'])) > 14]) role="group" aria-label="{{ translate('how_it_came_to_this') }}">
                    <ul class="k-river__comes">
                        @foreach ($sources as $name => $words)
                            <li @class(['is-dry' => !$river['sources'][$name]['path']])><span>{{ translate($words) }}</span><b dir="ltr">{{ orderMoney(order: $block, amount: $comes[$name]) }}</b></li>
                        @endforeach
                    </ul>
                    <svg class="k-river__water" viewBox="0 0 1000 300" preserveAspectRatio="none" aria-hidden="true">
                        @foreach ($river['sources'] as $name => $arm)
                            @if ($arm['path'])<path class="k-river__arm" style="--k-turn: {{ $loop->index }}" d="{{ $arm['path'] }}" />@endif
                        @endforeach
                        <path class="k-river__stream" d="{{ $river['stream'] }}" />
                        @foreach ($river['branches'] as $name => $arm)
                            @if ($arm['path'])<path @class(['k-river__branch', 'is-ours' => $name === 'commission_given']) style="--k-turn: {{ $loop->index }}" d="{{ $arm['path'] }}" />@endif
                        @endforeach
                    </svg>
                    <p class="k-river__stays" style="--k-at: {{ $river['end'] }}"><span>{{ translate('what_stays') }}</span><b class="k-num">{{ percentInFigures(figure: $river['left']) }}</b></p>
                    <ul class="k-river__goes">
                        @foreach ($branches as $name => $words)
                            <li @class(['is-dry' => !$river['branches'][$name]['path'], 'is-ours' => $name === 'commission_given']) style="--k-at: {{ $river['branches'][$name]['at'] }}"><span>{{ translate($words) }}</span><b dir="ltr">{{ orderMoney(order: $block, amount: $goes[$name]) }}</b></li>
                        @endforeach
                    </ul>
                </div>
            @else
                <x-k.empty scene="shelf" :title="translate('nothing_was_earned_in_this_period')" :text="translate('choose_a_longer_period_to_see_more')" />
            @endif
        </div>
    @endforeach
</section>
