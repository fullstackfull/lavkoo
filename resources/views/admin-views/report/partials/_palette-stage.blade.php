{{-- The palette of our own shop: a pan for each category, as large as its part of all the pieces that arrived. A pan opens its category in the list beneath. --}}
@php
    use App\Services\Reports\WhatOurOwnShopSold;

    $names = $categories->pluck('name', 'id');
    $powders = ['var(--p-sand)', 'var(--p-em)', 'var(--p-chart-6)', 'var(--p-info)'];
    $turn = 0;
@endphp
<section class="k-pane k-night k-stage k-palette-stage">
    <div class="k-lead">
        <h2 class="k-lead__name">{{ translate('pieces_delivered') }}</h2>
        <b class="k-lead__value" data-k-count="{{ $sold['pieces'] }}">{{ number_format($sold['pieces']) }}</b>
    </div>
    @if ($sold['pieces'] > 0)
        <div class="k-palette" role="group" aria-label="{{ translate('category') }}">
            @foreach (WhatOurOwnShopSold::asAPalette(ofCategories: $sold['ofCategories']) as $row)
                <div class="k-palette__row" style="--k-tall: {{ $row['tall'] }}">
                    @foreach ($row['pans'] as $category => $wide)
                        <a class="k-palette__pan" style="--k-wide: {{ $wide }}; --p-key: {{ $powders[$turn++ % count($powders)] }}" href="{{ route('admin.report.inhouse-product-sale', ['category_id' => $category]) }}" @if (request('category_id') == $category) aria-current="true" @endif
                           data-k-tip="{{ $names[$category] ?? translate('not_found') }}" data-k-tip-note="{{ translate('pieces_delivered') }}: {{ number_format($sold['ofCategories'][$category]) }}">
                            <span dir="auto">{{ $names[$category] ?? translate('not_found') }}</span>
                            <b class="k-num">{{ number_format($sold['ofCategories'][$category]) }}</b>
                        </a>
                    @endforeach
                </div>
            @endforeach
        </div>
    @else
        <x-k.empty scene="lipstick_chart" :title="translate('our_own_shop_has_not_delivered_anything_yet')" />
    @endif
</section>
