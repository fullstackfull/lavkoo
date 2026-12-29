{{-- The best sellers stand in their niches, the tallest where most was sold. --}}
@php
    $sold = collect($topSell ?? [])->filter(static fn (mixed $product): bool => isset($product['id']))->values();
    $most = max(1, (int) $sold->max('total_qty_sold'));
@endphp
<section class="k-pane k-bestsellers">
    <header class="k-pane__head">
        <h2 class="k-title">{{ translate('Top_Selling_Products') }}</h2>
        @if ($sold->isNotEmpty())<a class="k-round k-pane__more" href="{{ route('vendor.products.list', ['type' => 'all', 'filter_sort_by' => 'best-selling']) }}" aria-label="{{ translate('View_All') }}" data-k-tip="{{ translate('View_All') }}"><x-k.icon name="arrow-out" :size="17" :directional="true" /></a>@endif
    </header>
    @if ($sold->isEmpty())
        <x-k.empty scene="shelf" :title="translate('No_Product_Available')" :text="translate('what_sells_best_will_stand_here')" />
    @else
        <ol class="k-niches" style="--k-niches: {{ $sold->count() }}">
            @foreach ($sold as $product)
                <li>
                    <a class="k-niche" href="{{ route('vendor.products.view', [$product['id']]) }}" style="--k-share: {{ round(($product->total_qty_sold ?? 0) / $most, 3) }}">
                        <span class="k-niche__value">{{ translate('sold') }}: <span class="sold-count k-num">{{ $product->total_qty_sold ?? 0 }}</span></span>
                        <span class="k-niche__arch"><img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy"></span>
                        <span class="k-niche__name"><bdi>{{ $product->nameForItsReader() }}</bdi></span>
                        @if (app(\App\Services\Marketplace\OpenDoors::class)->may('finance.view'))<span class="k-niche__money k-num" data-k-tip="{{ translate('Total_Sold_Price') }}">{{ productMoney(product: $product, amount: $product->totalSoldAmount) }}</span>@endif
                    </a>
                </li>
            @endforeach
        </ol>
    @endif
</section>
