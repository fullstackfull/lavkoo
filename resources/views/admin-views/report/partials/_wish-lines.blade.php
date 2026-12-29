{{-- Every product with how often it is wished for, the bar beside it as long as its wishes next to the most of the page. --}}
@php($most = max(1, (int) $products->max('wish_list_count')))
<x-k.data-view class="k-report-list" :order="$sorting" :names="['wishes' => translate('total_in_Wishlist'), 'added' => translate('added_date')]" :title="translate('total_Products')" :count="number_format($products->total())" searchName="search" :searchValue="$search" :searchPlaceholder="translate('search_Product_Name')">
    <x-slot:actions>
        <a class="k-btn k-btn--secondary" href="{{route('admin.stock.wishlist-product-export', ['seller_id'=>$seller_id, 'sort'=>$sort, 'search'=>$search] + $sorting->inTheAddress())}}"><x-k.icon name="download" :size="15" /> {{ translate('export') }}</a>
    </x-slot:actions>

    <table class="k-table k-table--folds k-lines-table k-wish-lines">
        <thead>
        <tr>
            <th>{{ translate('product_Name') }}</th>
            <x-k.sort :order="$sorting" by="added">{{ translate('added_date') }}</x-k.sort>
            <x-k.sort :order="$sorting" by="wishes" class="k-table__num">{{ translate('total_in_Wishlist') }}</x-k.sort>
        </tr>
        </thead>
        <tbody>
        @foreach($products as $data)
            <tr style="--k-share: {{ round($data->wish_list_count / $most * 100, 1) }}; --k-bar: var(--p-fall)">
                <td class="k-cell--place">
                    <a class="k-line-thing" href="{{route('admin.products.view',['addedBy'=>($data['added_by'] =='seller'?'vendor' : 'in-house'),'id'=>$data['id']])}}" title="{{ $data->nameForItsReader() }}">
                        <img src="{{ getStorageImages(path: $data->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                        <span dir="auto">{{ $data->nameForItsReader() }}</span>
                    </a>
                </td>
                <td><time class="k-quiet">{{ $data['created_at'] ? dateForItsReaders($data['created_at'], 'j F Y') : '—' }}</time></td>
                <td class="k-table__num k-cell--sum" @if (!$data->wish_list_count) data-k-nothing @endif>{{ number_format($data->wish_list_count) }}</td>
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
