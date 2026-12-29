@extends('layouts.vendor.app')

@section('title', translate('point_of_sale'))
@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}" />
@endpush
@section('content')
    {{-- The counter of one shop. It is the till of the platform in another house (partials/till): the same shelf, slot and receipt, with the shop's own name at the head of
         the paper, only the shelves it has goods on, and how its day at the counter stands. --}}
    @php
        use Illuminate\Support\Arr;
        use Illuminate\Support\Str;

        $userId = Str::contains(session('current_user'), 'saved-customer') ? explode('-', session('current_user'))[2] : 0;
        $isFiltered = collect(['filter_sort_by', 'product_status', 'filter_shop_ids', 'filter_brand_ids', 'filter_category_ids'])
            ->contains(static fn (string $asked): bool => !empty(request($asked)));
        $kind = $productType == 'digital' ? 'digital' : 'physical';
        $openCategories = array_map('intval', Arr::flatten(Arr::wrap(request('filter_category_ids'))));
        $openCategory = count($openCategories) === 1 ? $openCategories[0] : null;
        $shelfOf = static fn (array $asked = []): string => route('vendor.pos.index', ['product_type' => $kind, ...$asked]);
    @endphp
    <x-k.area name="till" script />
    <div class="content container-fluid">
        <div class="k-till k-till--counter" data-k-till>
            <header class="k-till__top">
                <div class="k-till__name">
                    <h1>{{ translate('point_of_sale') }}</h1>
                    @if ($soldToday['many'] > 0)
                        <p class="k-till__today"><span>{{ translate('sales_today') }}: <b class="k-num">{{ $soldToday['many'] }}</b></span><span>@foreach ($soldToday['sums'] as $sum)<b class="k-num">{{ $sum }}</b>@endforeach</span></p>
                    @endif
                </div>
                <div class="k-till__rail" data-k-rail data-k-resume="{{ translate('resume') }}" data-k-many="{{ (int) $totalHoldOrder }}"></div>
                <div class="k-till__acts">
                    <button type="button" class="k-btn k-btn--secondary action-view-all-hold-orders" title="{{ translate('please_resume_the_order_from_here') }}">
                        <x-k.icon name="pause" :size="18" /> <span>{{ translate('held_sales') }}</span> <b class="total_hold_orders k-num">{{ $totalHoldOrder }}</b>
                    </button>
                    <button type="button" class="k-btn k-btn--secondary action-new-order" title="{{ translate('new_sale') }}"><x-k.icon name="plus" :size="18" /> <span>{{ translate('new_sale') }}</span></button>
                    <button type="button" class="k-round" data-toggle="modal" data-target="#short-cut-keys" title="{{ translate('short_cut_keys') }}" aria-label="{{ translate('short_cut_keys') }}"><x-k.icon name="help" :size="18" /></button>
                </div>
            </header>

            <section class="k-till__shelf" aria-label="{{ translate('products') }}">
                <div class="k-till__find">
                    <form class="k-scan" action="{{ route('vendor.pos.index') }}" method="get" role="search">
                        @if ($productType == 'digital')<input type="hidden" name="product_type" value="digital">@endif
                        <x-k.icon name="scan" :size="22" />
                        <input id="search" autocomplete="off" type="text" enterkeyhint="search" value="{{ $searchValue }}" name="searchValue" class="search-bar-input" autofocus
                               placeholder="{{ translate('scan_or_type_a_name_or_a_code') }}" aria-label="{{ translate('scan_or_type_a_name_or_a_code') }}" aria-controls="pos-search-box">
                        <a href="{{ $shelfOf() }}" class="k-round k-round--small search-cross @if (!$searchValue) d-none @endif" aria-label="{{ translate('clear_the_search') }}"><x-k.icon name="close" :size="14" /></a>
                        <button type="submit" class="k-round k-round--lamp" aria-label="{{ translate('search') }}"><x-k.icon name="search" :size="18" /></button>
                        <div class="k-scan__found pos-search-card"><div id="pos-search-box" class="search-result-box d-none"></div></div>
                    </form>
                    <nav class="k-segments" data-k-segments aria-label="{{ translate('product_type') }}">
                        <a href="{{ url()->current() }}?product_type=physical" @if ($kind === 'physical') aria-current="page" @endif>{{ translate('Physical_Products') }}</a>
                        <a href="{{ url()->current() }}?product_type=digital" @if ($kind === 'digital') aria-current="page" @endif>{{ translate('Digital_Products') }}</a>
                    </nav>
                    <button type="button" class="k-round {{ $isFiltered ? 'k-round--lamp' : '' }}" data-toggle="offcanvas" data-target="#offcanvasPosFilter" title="{{ translate('Filter') }}" aria-label="{{ translate('Filter') }}">
                        <x-k.icon name="sliders" :size="18" />
                    </button>
                </div>

                <nav class="k-arches" data-k-arches aria-label="{{ translate('categories') }}">
                    <a class="k-arches__one is-all" href="{{ $shelfOf() }}" @if (!$isFiltered && !$searchValue) aria-current="page" @endif><i><x-k.icon name="shapes" :size="22" /></i><span>{{ translate('all') }}</span></a>
                    @foreach ($shelves as $category)
                        <a class="k-arches__one" href="{{ $shelfOf(['filter_category_ids' => [$category['id']]]) }}" @if ($openCategory === $category['id']) aria-current="page" @endif>
                            <i><img src="{{ getStorageImages(path: $category->icon_full_url, type: 'backend-category') }}" alt="" width="52" height="60" loading="lazy"></i><span>{{ $category['defaultname'] }}</span>
                        </a>
                    @endforeach
                </nav>

                <div class="k-till__goods" id="items">
                    @if (count($products) > 0)
                        <div class="k-ledges">
                            @foreach ($products as $product)
                                @include('vendor-views.pos.partials._single-product', ['product' => $product])
                            @endforeach
                        </div>
                    @else
                        <x-k.empty scene="shelf" :title="translate('No_Product_Found')" :text="match (true) { (bool) $searchValue => translate('nothing_on_the_shelf_answers_this'), (bool) $isFiltered => translate('this_shelf_is_empty_look_at_another'), default => translate('there_is_nothing_to_sell_here_yet') }">
                            @if ($searchValue || $isFiltered)<x-slot:action><a class="k-btn k-btn--secondary" href="{{ $shelfOf() }}">{{ translate('show_all_goods') }}</a></x-slot:action> @endif
                        </x-k.empty>
                    @endif
                </div>
                @if ($products->hasPages())<div class="k-till__pages">{!! $products->withQueryString()->onEachSide(1)->links() !!}</div>@endif
            </section>

            <aside class="k-till__bill k-night" aria-label="{{ translate('receipt_of_the_sale') }}" data-k-bill>
                <button type="button" class="k-till__edge" data-k-pull aria-expanded="false" aria-controls="k-till-receipt">
                    <span>{{ translate('products') }}: <b class="k-num" data-k-edge-many>{{ $cartItems['countItem'] ?? 0 }}</b></span>
                    <strong class="k-num" data-k-edge-sum>{{ cartMoney(cart: $cartItems, amount: $cartItems['saleTotal']) }}</strong>
                    <x-k.icon name="chevron-up" :size="20" />
                </button>
                <div class="k-till__roll" id="k-till-receipt">
                    <div class="k-till__slot" aria-hidden="true"></div>
                    <div class="k-bill__house"><img src="{{ getStorageImages(path: $shop?->image_full_url, type: 'shop') }}" alt="" width="26" height="30"><b dir="auto">{{ $shop?->name ?? getWebConfig(name: 'company_name') }}</b></div>
                    <div class="k-bill__who">
                        <div class="vendor-pos-customer-info">@include('vendor-views.pos.partials._vendor-pos-customer-info')</div>
                        <div class="k-whom custom_dropdown_wrapper">
                            <button type="button" class="k-round custom_dropdown_toggle" title="{{ translate('change_the_customer') }}" aria-label="{{ translate('change_the_customer') }}" aria-haspopup="true">
                                <x-k.icon name="search" :size="18" />
                                <span class="selected_text visually-hidden">{{ $userId == 0 ? translate('Walk-In-Customer') : trim(($summaryData['currentCustomerData']->f_name ?? '') . ' ' . ($summaryData['currentCustomerData']->l_name ?? '')) }}</span>
                            </button>
                            <div class="k-whom__menu custom_dropdown_menu">
                                <label class="k-whom__find">
                                    <x-k.icon name="search" :size="16" />
                                    <input type="search" class="custom_dropdown_search" placeholder="{{ translate('Search_name_or_phone_number') }}" aria-label="{{ translate('Search_name_or_phone_number') }}">
                                </label>
                                <div class="custom_dropdown_list">
                                    <button type="button" class="custom_dropdown_item action-customer-change" data-id="0">{{ translate('Walk-In-Customer') }}</button>
                                    @foreach ($customers as $customer)
                                        <button type="button" class="custom_dropdown_item action-customer-change" data-id="{{ $customer->id }}"><bdi>{{ $customer->f_name }} {{ $customer->l_name }}</bdi> (<bdi dir="ltr">{{ config('app.mode') != 'demo' ? $customer->phone : '+88017' . rand(111, 999) . 'XXXXX' }}</bdi>)</button>
                                    @endforeach
                                </div>
                                <p class="custom_dropdown_empty">{{ translate('No_customer_found') }}</p>
                                <button type="button" class="k-btn k-btn--secondary" id="add_new_customer" data-toggle="offcanvas" data-target="#offcanvasAddNewCustomer" aria-controls="offcanvasAddNewCustomer"><x-k.icon name="user-plus" :size="18" /> {{ translate('add_New_Customer') }}</button>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="customer_id" id="customer_id" value="{{ $userId }}">
                    @include('vendor-views.pos.partials._cart-summary')
                </div>
            </aside>
        </div>
    </div>

<div class="modal fade k-dialog k-dialog--wide" id="quick-view" tabindex="-1" role="dialog" aria-label="{{ translate('product') }}">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content" id="quick-view-modal"></div>
    </div>
</div>

<button class="d-none" id="hold-orders-modal-btn" type="button" data-toggle="modal" data-target="#hold-orders-modal" aria-label="{{ translate('held_sales') }}"></button>

@if ($order)
    @include('vendor-views.pos.partials.offcanvas._print-invoice-offcanvas')
@endif

@include('vendor-views.pos.partials.modals._clear-cart-modal')
@include('vendor-views.pos.partials.modals._hold-order-modal')
@include('vendor-views.pos.partials.modals._hold-orders-modal')
@include('vendor-views.pos.partials.modals._add-coupon-discount')
@include('vendor-views.pos.partials.modals._add-discount')
@include('vendor-views.pos.partials.modals._short-cut-keys')

@include('vendor-views.pos.partials.offcanvas._filter-offcanvas')
@include('vendor-views.pos.partials.offcanvas._add-new-customer-offcanvas')

<span id="route-vendor-pos-new-cart-id" data-url="{{ route('vendor.pos.new-cart-id') }}"></span>
<span id="route-vendor-pos-clear-cart-ids" data-url="{{ route('vendor.pos.clear-cart-ids') }}"></span>
<span id="route-vendor-pos-view-hold-orders" data-url="{{ route('vendor.pos.view-hold-orders') }}"></span>
<span id="route-vendor-products-search-product" data-url="{{ route('vendor.pos.search-product') }}"></span>
<span id="route-vendor-pos-change-customer" data-url="{{ route('vendor.pos.change-customer') }}"></span>
@if($findsCustomersByNumber)
    <span id="route-vendor-pos-customer-by-number" data-url="{{ route('vendor.pos.customer-by-number') }}"></span>
@endif
<span id="route-vendor-pos-update-discount" data-url="{{ route('vendor.pos.update-discount') }}"></span>
<span id="route-vendor-pos-coupon-discount" data-url="{{ route('vendor.pos.coupon-discount') }}"></span>
<span id="route-vendor-pos-cancel-order" data-url="{{ route('vendor.pos.cancel-order') }}"></span>
<span id="route-vendor-pos-quick-view" data-url="{{ route('vendor.pos.quick-view') }}"></span>
<span id="route-vendor-pos-add-to-cart" data-url="{{ route('vendor.pos.add-to-cart') }}"></span>
<span id="route-vendor-pos-remove-cart" data-url="{{ route('vendor.pos.cart-remove') }}"></span>
<span id="route-vendor-pos-empty-cart" data-url="{{ route('vendor.pos.cart-empty') }}"></span>
<span id="route-vendor-pos-update-quantity" data-url="{{ route('vendor.pos.quantity-update') }}"></span>
<span id="route-vendor-pos-get-variant-price" data-url="{{ route('vendor.pos.get-variant-price') }}"></span>
<span id="route-vendor-pos-change-cart-editable" data-url="{{ route('vendor.pos.change-cart').'/?cart_id=:value' }}"></span>

@include('partials.till._words')

@endsection

@push('script_2')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/printThis/printThis.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/pos-script.js') }}"></script>
    <script>
        "use strict";
        $(function () {
            updateProductCounts(@json($productCounts ?? []));
            @if ($order)
            $('#print-invoice').addClass('active');
            @endif
        });
    </script>
@endpush
