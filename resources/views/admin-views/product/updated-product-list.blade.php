@extends('layouts.admin.app')

@section('title', translate('updated_product_list'))

@section('content')
    @php($asked = array_filter(request()->except(['page', '_token']), static fn ($value) => !in_array($value, [null, '', []], true)))

    <x-k.area name="shelf" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('shipping_cost_the_shops_ask_for')" />

        <x-k.data-view class="k-shelf-list" :title="translate('Products')" :count="number_format($products->total())"
                       searchName="searchValue" :searchValue="$searchValue" :searchPlaceholder="translate('search_Product_Name')">
            <x-slot:actions>
                @php($updatedFilterActive = !empty(request('filter_sort_by')) || !empty(request('filter_product_types')) || !empty(request('product_status')) || !empty(request('filter_shop_ids')) || !empty(request('filter_brand_ids')) || !empty(request('filter_category_ids')))
                <x-k.button :variant="$updatedFilterActive ? 'primary' : 'secondary'" icon="filter" data-bs-toggle="offcanvas" data-bs-target="#offcanvasProductFilter">{{ translate('Filter') }}</x-k.button>
            </x-slot:actions>

            <ul class="k-shifts">
                @foreach($products as $product)
                    @php($more = $product['temp_shipping_cost'] - $product['shipping_cost'])
                    <li class="k-shift">
                        <span class="k-ware">
                            <img class="k-ware__niche" src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="56" height="68" loading="lazy">
                            <span class="k-ware__said">
                                <a class="k-table__key" dir="auto" href="{{ route('admin.products.view', ['addedBy' => ($product['added_by'] == 'seller' ? 'vendor' : 'in-house'), 'id' => $product['id']]) }}">{{ $product['name'] }}</a>
                                @if ($product->seller?->shop)<span class="k-table__under"><bdi>{{ $product->seller->shop->name }}</bdi></span>@endif
                            </span>
                        </span>

                        <dl class="k-shift__what">
                            <div><dt>{{ translate('previous_shipping_cost') }}</dt><dd class="k-num">{{ productMoney(product: $product, amount: $product['shipping_cost']) }}</dd></div>
                            <div class="is-new"><dt>{{ translate('new_shipping_cost') }}</dt><dd class="k-num">{{ productMoney(product: $product, amount: $product['temp_shipping_cost']) }}</dd></div>
                            @if ($more != 0)<div><dt>{{ translate('difference') }}</dt><dd @class(['k-num', 'is-more' => $more > 0, 'is-less' => $more < 0])><bdi>{{ $more > 0 ? '+' : '−' }}{{ productMoney(product: $product, amount: abs($more)) }}</bdi></dd></div>@endif
                        </dl>

                        <div class="k-shift__do">
                            <button type="button" class="k-btn k-btn--secondary update-status" data-id="{{ $product['id'] }}"
                                    data-message="{{ translate('want_to_deny_this_update_request') . (Session::get('direction') === 'rtl' ? '؟' : '?') }}" data-status="2">{{ translate('deny') }}</button>
                            <button type="button" class="k-btn k-btn--primary update-status" data-id="{{ $product['id'] }}"
                                    data-message="{{ translate('want_to_approve_this_update_request') . (Session::get('direction') === 'rtl' ? '؟' : '?') }}" data-status="1">{{ translate('Approve') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>

            @if(count($products)==0)
                @php($narrowed = $searchValue || $updatedFilterActive)
                <x-k.empty :scene="$narrowed ? 'search_none' : 'parcel'" :title="$narrowed ? translate('no_product_found') : translate('no_change_waits_for_an_answer')">
                    @if ($narrowed)
                        <x-slot:action><x-k.button variant="secondary" :href="route('admin.products.updated-product-list', ['type' => $type])">{{ translate('clear_all') }}</x-k.button></x-slot:action>
                    @endif
                </x-k.empty>
            @endif

            @if ($products->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $products->firstItem() }}–{{ $products->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ number_format($products->total()) }}</span></span>
                    <div>{!! $products->appends($asked)->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
    <span id="get-update-status-route" data-action="{{ route('admin.products.updated-shipping') }}"></span>
    @include('admin-views.product.partials.offcanvas._filter-offcanvas')
@endsection
