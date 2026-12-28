@extends('layouts.admin.app')

@section('title', $seller?->shop->name ?? translate("shop_name_not_found"))

@section('content')
    @php($unit = app(\App\Services\Catalogue\ProductMoneyUnit::class))
    @php($searched = request()->has('searchValue') && requestString('searchValue') !== '')
    <x-k.area name="shops" script />

    <div class="content container-fluid">
        @include('admin-views.vendor.partials._shopline', ['part' => 'clearance_sale'])

        @if(!$clearanceConfig)
            <x-k.empty scene="ticket" :title="translate('No_Clearance_Sale_available_now')" :text="translate('the_shop_opens_its_clearance_itself')" />
        @else
            @include('admin-views.vendor.partials._clearance')

            @if(count($stockClearanceProduct) < 1 && !$searched)
                <x-k.empty scene="shelf" :title="translate('no_products_Are_added')" :text="translate('its_reduced_products_stand_here')" />
            @else
                <x-k.data-view :title="translate('what_is_reduced')" :count="$stockClearanceProduct->total()" searchName="searchValue" :searchValue="requestString('searchValue')" :searchPlaceholder="translate('search_by_product_name')">
                    <table class="k-table k-table--folds k-reduced">
                        <thead>
                        <tr>
                            <th class="k-cell--grows">{{ translate('product') }}</th>
                            <th class="k-table__num">{{ translate('unit_price') }} {{ $unit->inTheHeadOver(products: $stockClearanceProduct->pluck('product')) }}</th>
                            <th class="k-table__num">{{ translate('discount') }}</th>
                            <th class="k-table__num">{{ translate('discount_price') }} {{ $unit->inTheHeadOver(products: $stockClearanceProduct->pluck('product')) }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($stockClearanceProduct as $clearanceProduct)
                            @php($product = $clearanceProduct?->product)
                            <tr>
                                <td class="k-cell--grows">
                                    <span class="k-reduced__what">
                                        <img src="{{ getStorageImages(path:$clearanceProduct?->product?->thumbnail_full_url , type: 'backend-product') }}" alt="" width="52" height="64" loading="lazy">
                                        <span>
                                            @if ($product)<a class="k-table__key" dir="auto" href="{{ route('admin.products.view', ['addedBy' => ($product['added_by'] == 'seller' ? 'vendor' : 'in-house'), 'id' => $product['id']]) }}">{{ $product->name }}</a>@else{{ translate('Product_has_been_deleted') }}@endif
                                            <span class="k-table__under">
                                                <bdi>{{ $clearanceProduct?->product?->category->default_name ?? translate('not_found') }}</bdi>
                                                @if($clearanceProduct?->product?->product_type !== 'digital')
                                                    <bdi>{{ $clearanceProduct?->product?->brand?->default_name ?? translate('not_found') }}</bdi>
                                                    <span>{{ translate('stock') }}: <span class="k-num">{{ $clearanceProduct?->product?->current_stock }}</span></span>
                                                @endif
                                            </span>
                                        </span>
                                    </span>
                                </td>
                                <td class="k-table__num"><del class="k-num">{{productMoney(product: $clearanceProduct?->product, amount: $clearanceProduct?->product?->unit_price) }}</del></td>
                                <td class="k-table__num"><span class="k-reduced__by k-num">
                                    @if($clearanceConfig?->discount_type != 'flat' && $clearanceProduct?->discount_type == 'flat')
                                        {{ productMoney(product: $clearanceProduct->product, amount: $clearanceProduct->discount_amount) }}
                                    @else
                                        {{ $clearanceProduct->discount_amount. ' %' }}
                                    @endif
                                </span></td>
                                <td class="k-table__num"><b class="k-num">
                                    @if($clearanceConfig?->discount_type == 'flat')
                                        {{productMoney(product: $clearanceProduct?->product, amount: $clearanceProduct?->product?->unit_price - ($clearanceProduct?->product?->unit_price * $clearanceProduct->discount_amount) / 100) }}
                                    @else
                                        @php($discountAmount = $clearanceProduct->discount_type === 'percentage'? ($clearanceProduct?->product?->unit_price - ($clearanceProduct?->product?->unit_price * $clearanceProduct->discount_amount) / 100): ($clearanceProduct?->product?->unit_price - $clearanceProduct->discount_amount))
                                        {{productMoney(product: $clearanceProduct?->product, amount: $discountAmount) }}
                                    @endif
                                </b></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    @if (count($stockClearanceProduct) == 0)
                        <x-k.empty scene="search_none" :title="translate('no_product_found')">
                            <x-slot:action><x-k.button variant="secondary" :href="url()->current()">{{ translate('clear_all') }}</x-k.button></x-slot:action>
                        </x-k.empty>
                    @endif
                    @if ($stockClearanceProduct->hasPages())
                        <x-slot:pager>{!! $stockClearanceProduct->appends(request()->except('page'))->links() !!}</x-slot:pager>
                    @endif
                </x-k.data-view>
            @endif
        @endif
    </div>
@endsection
