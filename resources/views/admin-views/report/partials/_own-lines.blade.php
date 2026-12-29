{{-- Every product of our own shop with the pieces that arrived, the bar beside it as long as they are next to the best of the page. --}}
@php($most = max(1, (int) $products->max(static fn ($product) => $sold['ofProducts'][$product['id']] ?? 0)))
<x-k.data-view class="k-report-list" :order="$sorting" :names="['sold' => translate('total_Sale')]" :title="translate('inhouse_sale')" :count="number_format($products->total())">
    <table class="k-table k-table--folds k-lines-table k-own-lines">
        <thead>
        <tr>
            <th>{{ translate('product_Name') }}</th>
            <x-k.sort :order="$sorting" by="sold" class="k-table__num">{{ translate('total_Sale') }}</x-k.sort>
        </tr>
        </thead>
        <tbody>
        @foreach($products as $data)
            @php($pieces = $sold['ofProducts'][$data['id']] ?? 0)
            <tr style="--k-share: {{ round($pieces / $most * 100, 1) }}">
                <td class="k-cell--place">
                    <a class="k-line-thing" href="{{ route('admin.products.view', ['addedBy' => $data['added_by'] == 'seller' ? 'vendor' : 'in-house', 'id' => $data['id']]) }}" title="{{ $data->nameForItsReader() }}">
                        <img src="{{ getStorageImages(path: $data->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                        <span dir="auto">{{ $data->nameForItsReader() }}</span>
                    </a>
                </td>
                <td class="k-table__num k-cell--sum" @if (!$pieces) data-k-nothing @endif>{{ number_format($pieces) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if(count($products)==0)
        <x-k.empty scene="search_none" :title="translate('no_product_found')" />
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
