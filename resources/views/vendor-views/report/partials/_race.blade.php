{{-- Every product of the period on a line of its own: its picture has run as far as its pieces, next to the one that sold most. --}}
<x-k.data-view class="k-report-list k-race-list" :order="$sorting" :names="['sold' => translate('total_Quantity_Sold'), 'stock' => translate('current_stock')]" :title="translate('total_Products')" :count="number_format($products->total())" searchName="search" :searchValue="$search" :searchPlaceholder="translate('search_product_name')">
    <x-slot:actions>
        <a class="k-btn k-btn--secondary" href="{{ route('vendor.report.all-product-excel', ['search' => request('search'), 'date_type' => request('date_type'), 'from' => request('from'), 'to' => request('to')] + $sorting->inTheAddress()) }}"><x-k.icon name="download" :size="15" /> {{ translate('export') }}</a>
    </x-slot:actions>

    @if (count($products))
        <table class="k-table k-table--folds k-race">
            <thead>
            <tr>
                <x-k.sort :order="$sorting" by="sold">{{ \App\Http\Controllers\Admin\OperationalCosts\CostLabels::listed([translate('product_Name'), translate('total_Quantity_Sold')]) }}</x-k.sort>
                <th class="k-table__num">{{ translate('total_Amount_Sold') }}</th>
                <th class="k-table__num">{{ translate('product_Unit_Price') }}</th>
                <x-k.sort :order="$sorting" by="stock" class="k-table__num">{{ translate('current_stock') }}</x-k.sort>
                <th>{{ translate('average_Ratings') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($products as $product)
                @php
                    $sums = $product->orderDetails[0] ?? null;
                    $pieces = (int) ($sums?->product_quantity ?? 0);
                    $soldFor = $sums?->total_sold_amount ?? 0;
                    $isDigital = $product->product_type == 'digital';
                    $stars = count($product->rating) > 0 ? sprintf('%.1f', $product->rating[0]->average) : 0;
                @endphp
                <tr @class(['is-still' => !$pieces]) style="--k-share: {{ round($pieces / max(1, $most_pieces) * 100, 1) }}">
                    <td class="k-race__run">
                        <a @if (app(\App\Services\Marketplace\OpenDoors::class)->may('products.view')) href="{{ route('vendor.products.view', [$product['id']]) }}" @endif title="{{ $product->nameForItsReader() }}">
                            <span class="k-race__name" dir="auto">{{ $product->nameForItsReader() }}</span>
                            <span class="k-race__track">
                                <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                                <b class="k-num">{{ number_format($pieces) }}</b>
                            </span>
                        </a>
                    </td>
                    <td class="k-table__num k-race__sum" @if (!(float) $soldFor) data-k-nothing @endif>{{ productMoney(product: $product, amount: $soldFor) }}</td>
                    <td class="k-table__num">{{ productMoney(product: $product, amount: $product->unit_price) }}
                        @if ($pieces)<small>{{ translate('average_Product_Value') }}: {{ productMoney(product: $product, amount: $soldFor / $pieces) }}</small>@endif</td>
                    <td class="k-table__num">@if ($isDigital){{ $product->status == 1 ? translate('available') : translate('not_available') }}@else<span @class(['k-num', 'k-is-out' => $product->current_stock <= 0])>{{ number_format($product->current_stock) }}</span>@endif</td>
                    <td class="k-cell--stars" @if (!(float) $stars) data-k-nothing @endif>@if ((float) $stars)<span class="k-num"><x-k.icon name="star" :size="13" /> {{ $stars }}</span> <small class="k-num">({{ $product->reviews->count() }})</small>@else{{ translate('not_rated_yet') }}@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @else
        <x-k.empty scene="search_none" :title="translate('no_product_found')" :text="$search ? translate('no_product_matches_your_search') : translate('choose_a_longer_period_to_see_more')" />
    @endif

    @if ($products->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $products->firstItem() }}–{{ $products->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $products->total() }}</span></span>
            <div>{!! $products->appends(request()->except('page'))->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
