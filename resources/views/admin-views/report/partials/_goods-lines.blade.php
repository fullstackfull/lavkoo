{{-- Every product of the period with what it sold, the bar beside it as long as its pieces next to the best of the page. --}}
@php
    $most = max(1, (int) $products->max(static fn ($product) => $product->orderDetails[0]->product_quantity ?? 0));
@endphp
<x-k.data-view class="k-report-list" :order="$sorting" :names="['sold' => translate('pieces_delivered'), 'stock' => translate('current_stock')]" :title="translate('total_Products')" :count="number_format($products->total())" searchName="search" :searchValue="$search" :searchPlaceholder="translate('search_product_name')">
    <x-slot:actions>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.report.all-product-excel', ['seller_id' => request('seller_id'), 'search' => request('search'), 'date_type' => request('date_type'), 'from' => request('from'), 'to' => request('to')] + $sorting->inTheAddress()) }}">
            <x-k.icon name="download" :size="15" /> {{ translate('export') }}
        </a>
    </x-slot:actions>

    <table class="k-table k-table--folds k-lines-table k-goods-lines">
        <thead>
        <tr>
            <th>{{ translate('product_Name') }}</th>
            <th class="k-table__num">{{ translate('product_Unit_Price') }}</th>
            <th class="k-table__num">{{ translate('total_Amount_Sold') }}</th>
            <th class="k-table__num">{{ translate('average_Product_Value') }}</th>
            <x-k.sort :order="$sorting" by="stock" class="k-table__num">{{ translate('current_stock') }}</x-k.sort>
            <th>{{ translate('average_Ratings') }}</th>
            <x-k.sort :order="$sorting" by="sold" class="k-table__num">{{ translate('pieces_delivered') }}</x-k.sort>
        </tr>
        </thead>
        <tbody>
        @foreach($products as $product)
            @php
                $soldAmount = $product->orderDetails[0]->total_sold_amount ?? 0;
                $soldQuantity = $product->orderDetails[0]->product_quantity ?? 0;
                $isIn = $product->product_type == 'digital' ? $product->status == 1 : $product->current_stock > 0;
                $stars = count($product->rating) > 0 ? number_format($product->rating[0]->average, 2, '.', ' ') : 0;
            @endphp
            <tr style="--k-share: {{ round($soldQuantity / $most * 100, 1) }}">
                <td class="k-cell--place">
                    <a class="k-line-thing" href="{{route('admin.products.view',['addedBy'=>($product['added_by'] =='seller'?'vendor' : 'in-house'),'id'=>$product['id']])}}" title="{{ $product->nameForItsReader() }}">
                        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                        <span dir="auto">{{ $product->nameForItsReader() }}</span>
                    </a>
                </td>
                <td class="k-table__num">{{ productMoney($product, $product->unit_price) }}</td>
                <td class="k-table__num" @if (!(float) $soldAmount) data-k-nothing @endif>{{ productMoney($product, $soldAmount) }}</td>
                <td class="k-table__num" @if (!(float) $soldAmount) data-k-nothing @endif>{{ productMoney($product, $soldAmount / max(1, $soldQuantity)) }}</td>
                <td class="k-table__num">@if ($product->product_type == 'digital'){{ $product->status == 1 ? translate('available') : translate('not_available') }}@else<span @class(['k-is-out' => !$isIn])>{{ number_format($product->current_stock) }}</span>@endif</td>
                <td class="k-cell--stars" @if (!(float) $stars) data-k-nothing @endif><span class="k-num"><x-k.icon name="star" :size="13" /> {{ $stars }}</span> <small class="k-num">({{ $product->reviews->count() }})</small></td>
                <td class="k-table__num k-cell--sum">{{ number_format($soldQuantity) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if(count($products)==0)
        <x-k.empty scene="search_none" :title="translate('no_product_found')" :text="$search ? translate('no_product_matches_your_search') : translate('choose_a_longer_period_to_see_more')" />
    @endif

    @if ($products->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">
                {{ translate('showing') }}
                <span class="k-num">{{ $products->firstItem() }}–{{ $products->lastItem() }}</span>
                {{ translate('of') }} <span class="k-num">{{ $products->total() }}</span>
            </span>
            <div>{!! $products->appends(request()->except('page'))->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
