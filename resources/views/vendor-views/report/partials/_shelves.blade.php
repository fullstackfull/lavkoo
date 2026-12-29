{{-- The goods on their shelves. A bottle is full at three times the least the shop wants to have, so the line it should not fall under stands at a third. --}}
<x-k.data-view class="k-report-list k-shelf-list" :title="translate('total_Products')" :count="number_format($products->total())" searchName="search" :searchValue="$search" :searchPlaceholder="translate('search_Product_Name')">
    <x-slot:actions>
        <a class="k-btn k-btn--secondary" href="{{ route('vendor.report.product-stock-export', ['sort' => request('sort'), 'category_id' => request('category_id'), 'search' => request('search')]) }}"><x-k.icon name="download" :size="15" /> {{ translate('export') }}</a>
    </x-slot:actions>

    @if (count($products))
        <ul class="k-shelves">
            @foreach ($products as $product)
                @php([$state, $words] = match (true) { $product->current_stock <= 0 => ['out', translate('out_of_Stock')], $product->current_stock < $stockLimit => ['soon', translate('soon_Stock_Out')], default => ['in', translate('in_stock')] })
                <li class="is-{{ $state }}" style="--k-level: {{ round(min(1, max(0, $product->current_stock) / max(1, $stockLimit * 3)), 3) }}">
                    <a @if (app(\App\Services\Marketplace\OpenDoors::class)->may('products.view')) href="{{ route('vendor.products.view', [$product['id']]) }}" @endif title="{{ $product->nameForItsReader() }}">
                        <span class="k-shelves__place">
                            <i class="k-vial" aria-hidden="true"></i>
                            <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                        </span>
                        <b class="k-num">{{ number_format($product->current_stock) }}</b>
                        <small class="k-shelves__state">{{ $words }}</small>
                        <span class="k-shelves__name" dir="auto">{{ $product->nameForItsReader() }}</span>
                        <time datetime="{{ $product->updated_at?->toIso8601String() }}" data-k-tip="{{ translate('last_Updated_Stock') }}">{{ $product->updated_at ? dateForItsReaders($product->updated_at, 'j F Y') : '' }}</time>
                    </a>
                </li>
            @endforeach
        </ul>
    @else
        <x-k.empty scene="shelf" :title="translate('no_product_found')" :text="$search ? translate('no_product_matches_your_search') : null" />
    @endif

    @if ($products->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $products->firstItem() }}–{{ $products->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $products->total() }}</span></span>
            <div>{!! $products->appends(request()->except('page'))->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
