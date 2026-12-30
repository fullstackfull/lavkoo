{{-- The shops one under the other, to compare them. Expects `vendors`, `markets`. --}}
@php
    use App\Services\Vendor\MarketsOfTheShops;
    use App\Services\Vendor\ShopsByTheirDoor;

    $areMarketsTold = MarketsOfTheShops::areTold(markets: array_merge(...array_values($markets)));
    $mostProducts = max(1, $vendors->max('product_count'));
    $mostOrders = max(1, $vendors->max('shipped_orders_count'));
@endphp
<table class="k-table k-table--folds k-shops__table">
    <thead>
    <tr>
        <th class="k-cell--pick"><span class="visually-hidden">{{ translate('select') }}</span></th>
        <th class="k-cell--grows">{{ translate('shop_name') }}</th>
        <th class="k-cell--owner">{{ translate('vendor_name') }}</th>
        @if ($areMarketsTold)<th class="k-cell--lands">{{ translate('markets') }}</th>@endif
        <th class="k-cell--door">{{ translate('status') }}</th>
        <th class="k-table__num">{{ translate('products') }}</th>
        <th class="k-table__num">{{ translate('orders') }}</th>
        <th class="k-cell--do"><span class="visually-hidden">{{ translate('action') }}</span></th>
    </tr>
    </thead>
    <tbody>
    @foreach ($vendors as $seller)
        <tr data-k-row="{{ $seller->id }}">
            <td class="k-cell--pick"><input type="checkbox" data-k-row-select value="{{ $seller->id }}" aria-label="{{ translate('select_vendor') }} {{ $seller->id }}"></td>
            <td class="k-cell--grows">
                <a class="k-shops__name" href="{{ route('admin.vendors.view', ['id' => $seller->id]) }}">
                    <x-k.avatar class="k-arch" :name="$seller->shop?->name" :src="data_get($seller->shop?->image_full_url, 'status') == 200 ? getStorageImages(path: $seller->shop->image_full_url, type: 'backend-basic') : null" />
                    <b dir="auto">{{ $seller->shop?->name ?? translate('shop_not_found') }}</b>
                </a>
            </td>
            <td class="k-cell--owner">
                <a class="k-shops__owner" dir="auto" href="{{ route('admin.vendors.view', $seller->id) }}">{{ $seller->f_name }} {{ $seller->l_name }}</a>
                <span class="k-table__under"><a dir="ltr" href="mailto:{{ $seller->email }}" title="{{ $seller->email }}">{{ $seller->email }}</a>@if ($seller->phone)<a dir="ltr" href="tel:{{ $seller->phone }}">{{ $seller->phone }}</a>@endif</span>
            </td>
            @if ($areMarketsTold)<td class="k-cell--lands" data-k-name="{{ translate('markets') }}">@include('admin-views.vendor.partials._markets', ['sells' => $markets[$seller->id] ?? []])</td>@endif
            <td class="k-cell--door"><span class="k-door is-{{ ShopsByTheirDoor::of(seller: $seller) }}">@include('admin-views.vendor.partials._door')</span></td>
            <td class="k-table__num" data-k-name="{{ translate('products') }}"><a href="{{ route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'product']) }}" class="k-num">{{ number_format($seller->product_count) }}</a><i class="k-shops__much" style="--k-share: {{ round($seller->product_count / $mostProducts * 100) }}%" aria-hidden="true"></i></td>
            <td class="k-table__num" data-k-name="{{ translate('orders') }}"><a href="{{ route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'order']) }}" class="k-num">{{ number_format($seller->shipped_orders_count) }}</a><i class="k-shops__much is-orders" style="--k-share: {{ round($seller->shipped_orders_count / $mostOrders * 100) }}%" aria-hidden="true"></i></td>
            <td class="k-cell--do"><div class="k-table__actions">
                <a class="k-round k-round--small" href="{{ route('admin.vendors.view', $seller->id) }}" title="{{ translate('view') }}" aria-label="{{ translate('view') }} {{ $seller->shop?->name }}"><x-k.icon name="eye" :size="16" /></a>
                @include('admin-views.vendor.partials._away-with-it')
            </div></td>
        </tr>
    @endforeach
    </tbody>
</table>
