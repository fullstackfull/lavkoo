{{-- Every product with what is left of it, the bar beside it as long as its stock next to the most of the page. --}}
@php($most = max(1, (int) $products->max('current_stock')))
<x-k.data-view class="k-report-list" :order="$sorting" :names="['stock' => translate('current_Stock'), 'changed' => translate('last_Updated_Stock')]" :title="translate('total_Products')" :count="number_format($products->total())" searchName="search" :searchValue="$search" :searchPlaceholder="translate('search_Product_Name')">
    <x-slot:actions>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.stock.product-stock-export', ['sort' => request('sort'), 'category_id' => request('category_id'), 'seller_id' => request('seller_id'), 'search' => request('search')] + $sorting->inTheAddress()) }}"><x-k.icon name="download" :size="15" /> {{ translate('export') }}</a>
    </x-slot:actions>

    <table class="k-table k-table--folds k-lines-table k-stock-lines">
        <thead>
        <tr>
            <th>{{ translate('product_Name') }}</th>
            <th>{{ translate('status') }}</th>
            <x-k.sort :order="$sorting" by="changed">{{ translate('last_Updated_Stock') }}</x-k.sort>
            <x-k.sort :order="$sorting" by="stock" class="k-table__num">{{ translate('current_Stock') }}</x-k.sort>
        </tr>
        </thead>
        <tbody>
        @foreach($products as $data)
            @php([$words, $colour] = match (true) { $data['current_stock'] <= 0 => [translate('out_of_Stock'), 'var(--p-fall)'], $data['current_stock'] < $stock_limit => [translate('soon_Stock_Out'), 'var(--p-sand)'], default => [translate('in-Stock'), 'var(--p-em)'] })
            <tr style="--k-share: {{ round(max(0, $data['current_stock']) / $most * 100, 1) }}; --k-bar: {{ $colour }}">
                <td class="k-cell--place">
                    <a class="k-line-thing" href="{{route('admin.products.view',['addedBy'=>($data['added_by'] =='seller'?'vendor' : 'in-house'),'id'=>$data['id']])}}" title="{{ $data->nameForItsReader() }}">
                        <img src="{{ getStorageImages(path: $data->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                        <span dir="auto">{{ $data->nameForItsReader() }}</span>
                    </a>
                </td>
                <td><span class="k-line-mark"><i class="k-key" style="--p-key: {{ $colour }}"></i>{{ $words }}</span></td>
                <td><time class="k-quiet">{{ $data['updated_at'] ? dateForItsReaders($data['updated_at'], 'j F Y, g:i A') : '—' }}</time></td>
                <td class="k-table__num k-cell--sum"><span @class(['k-is-out' => $data['current_stock'] <= 0])>{{ number_format($data['current_stock']) }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if(count($products)==0)
        <x-k.empty scene="search_none" :title="translate('no_product_found')" :text="$search ? translate('no_product_matches_your_search') : null" />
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
