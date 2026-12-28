@extends('layouts.admin.app')

@section('title', translate('point_of_sale'))
@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}" />
@endpush
@section('content')
    {{-- The counter of the shop: the goods stand on their shelves on the wide side, and the receipt grows out of its slot on the narrow one. The answers of
         pos-script.js still replace the insides of `#cart-summary` and `.admin-pos-customer-info`; areas/till.js moves what they changed. --}}
    @php
        use Illuminate\Support\Arr;
        use Illuminate\Support\Str;

        $userId = Str::contains(session('current_user'), 'saved-customer') ? explode('-', session('current_user'))[2] : 0;
        $isFiltered = collect(['filter_sort_by', 'filter_product_types', 'product_status', 'filter_shop_ids', 'filter_brand_ids', 'filter_category_ids'])
            ->contains(static fn (string $asked): bool => !empty(request($asked)));
        $kind = $productType == 'digital' ? 'digital' : 'physical';
        $openCategories = array_map('intval', Arr::flatten(Arr::wrap(request('filter_category_ids'))));
        $openCategory = count($openCategories) === 1 ? $openCategories[0] : null;
        // The repository hands a customer over as "name (phone)"; the number is read from left to right, also inside Arabic.
        $nameAndPhoneOf = static fn (string $text): array => preg_match('/^(.*) \((\+?[\d\s-]+)\)$/u', $text, $parts) === 1 ? [$parts[1], $parts[2]] : [$text, null];
        $shelfOf = static fn (array $asked = []): string => route('admin.pos.index', ['product_type' => $kind, ...$asked]);
    @endphp
    <x-k.area name="till" script />
    <div class="content container-fluid">
        <div class="k-till k-till--counter" data-k-till>
            <header class="k-till__top">
                <h1>{{ translate('point_of_sale') }}</h1>
                <div class="k-till__rail" data-k-rail data-k-resume="{{ translate('resume') }}" data-k-many="{{ (int) $totalHoldOrder }}"></div>
                <div class="k-till__acts">
                    <button type="button" class="k-btn k-btn--secondary action-view-all-hold-orders" title="{{ translate('please_resume_the_order_from_here') }}">
                        <x-k.icon name="pause" :size="18" /> <span>{{ translate('held_sales') }}</span> <b class="total_hold_orders k-num">{{ $totalHoldOrder }}</b>
                    </button>
                    <button type="button" class="k-btn k-btn--secondary action-new-order" title="{{ translate('new_sale') }}"><x-k.icon name="plus" :size="18" /> <span>{{ translate('new_sale') }}</span></button>
                    <button type="button" class="k-round" data-bs-toggle="modal" data-bs-target="#short-cut-keys" title="{{ translate('short_cut_keys') }}" aria-label="{{ translate('short_cut_keys') }}"><x-k.icon name="help" :size="18" /></button>
                </div>
            </header>

            <section class="k-till__shelf" aria-label="{{ translate('products') }}">
                <div class="k-till__find">
                    <form class="k-scan" action="{{ route('admin.pos.index') }}" method="get" role="search">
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
                    <button type="button" class="k-round {{ $isFiltered ? 'k-round--lamp' : '' }}" data-bs-toggle="offcanvas" data-bs-target="#offcanvasPosFilter" title="{{ translate('Filter') }}" aria-label="{{ translate('Filter') }}">
                        <x-k.icon name="sliders" :size="18" />
                    </button>
                </div>

                <nav class="k-arches" data-k-arches aria-label="{{ translate('categories') }}">
                    <a class="k-arches__one is-all" href="{{ $shelfOf() }}" @if (!$isFiltered && !$searchValue) aria-current="page" @endif><i><x-k.icon name="shapes" :size="22" /></i><span>{{ translate('all') }}</span></a>
                    @foreach ($productCategories as $category)
                        <a class="k-arches__one" href="{{ $shelfOf(['filter_category_ids' => [$category['id']]]) }}" @if ($openCategory === $category['id']) aria-current="page" @endif>
                            <i><img src="{{ getStorageImages(path: $category->icon_full_url, type: 'backend-category') }}" alt="" width="52" height="60" loading="lazy"></i><span>{{ $category['defaultname'] }}</span>
                        </a>
                    @endforeach
                </nav>

                <div class="k-till__goods" id="items">
                    @if (count($products) > 0)
                        <div class="k-ledges">
                            @foreach ($products as $product)
                                @include('admin-views.pos.partials._single-product', ['product' => $product])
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
                    <div class="k-bill__who">
                        <div class="admin-pos-customer-info">@include('admin-views.pos.partials._admin-pos-customer-info')</div>
                        <div class="k-whom custom_dropdown_wrapper">
                            <button type="button" class="k-round custom_dropdown_toggle" title="{{ translate('change_the_customer') }}" aria-label="{{ translate('change_the_customer') }}" aria-haspopup="true">
                                <x-k.icon name="search" :size="18" />
                                <span class="selected_text visually-hidden">{{ $userId == 0 ? translate('Walk-In-Customer') : (collect($customers)->firstWhere('id', $userId)['text'] ?? '') }}</span>
                            </button>
                            <div class="k-whom__menu custom_dropdown_menu">
                                <label class="k-whom__find">
                                    <x-k.icon name="search" :size="16" />
                                    <input type="search" class="custom_dropdown_search" placeholder="{{ translate('Search_name_or_phone_number') }}" aria-label="{{ translate('Search_name_or_phone_number') }}">
                                </label>
                                <div class="custom_dropdown_list" data-choices="customers">
                                    <button type="button" class="custom_dropdown_item action-customer-change" data-id="0">{{ translate('Walk-In-Customer') }}</button>
                                    @foreach ($customers as $customer)
                                        @php [$calledBy, $reachedAt] = $nameAndPhoneOf((string) $customer['text']); @endphp
                                        <button type="button" class="custom_dropdown_item action-customer-change" data-id="{{ $customer['id'] }}"><bdi>{{ $calledBy }}</bdi>@if ($reachedAt) (<bdi dir="ltr">{{ $reachedAt }}</bdi>)@endif</button>
                                    @endforeach
                                </div>
                                <p class="custom_dropdown_empty">{{ translate('No_customer_found') }}</p>
                                <a class="k-btn k-btn--secondary" id="add_new_customer" data-bs-toggle="offcanvas" href="#offcanvasAddNewCustomer" role="button" aria-controls="offcanvasAddNewCustomer"><x-k.icon name="user-plus" :size="18" /> {{ translate('add_New_Customer') }}</a>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="customer_id" id="customer_id" value="{{ $userId }}">
                    @include('admin-views.pos.partials._cart-summary')
                </div>
            </aside>
        </div>
    </div>

<div class="modal fade k-dialog k-dialog--wide" id="quick-view" tabindex="-1" aria-label="{{ translate('product') }}">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" id="quick-view-modal"></div>
    </div>
</div>

<button class="d-none" id="hold-orders-modal-btn" type="button" data-bs-toggle="modal" data-bs-target="#hold-orders-modal" aria-label="{{ translate('held_sales') }}"></button>

@if ($order)
    @include('admin-views.pos.partials.offcanvas._print-invoice-offcanvas')
@endif

@include('admin-views.pos.partials.modals._clear-cart-modal')
@include('admin-views.pos.partials.modals._hold-order-modal')
@include('admin-views.pos.partials.modals._hold-orders-modal')
@include('admin-views.pos.partials.modals._add-coupon-discount')
@include('admin-views.pos.partials.modals._add-discount')
@include('admin-views.pos.partials.modals._short-cut-keys')

@include('admin-views.pos.partials.offcanvas._filter-offcanvas')
@include('admin-views.pos.partials.offcanvas._add-new-customer-offcanvas')

<span id="route-admin-pos-get-cart-ids" data-url="{{ route('admin.pos.get-cart-ids') }}"></span>
<span id="route-admin-pos-new-cart-id" data-url="{{ route('admin.pos.new-cart-id') }}"></span>
<span id="route-admin-pos-clear-cart-ids" data-url="{{ route('admin.pos.clear-cart-ids') }}"></span>
<span id="route-admin-pos-view-hold-orders" data-url="{{ route('admin.pos.view-hold-orders') }}"></span>
<span id="route-admin-products-search-product" data-url="{{ route('admin.pos.search-product') }}"></span>
<span id="route-admin-pos-change-customer" data-url="{{ route('admin.pos.change-customer') }}"></span>
<span id="route-admin-pos-update-discount" data-url="{{ route('admin.pos.update-discount') }}"></span>
<span id="route-admin-pos-coupon-discount" data-url="{{ route('admin.pos.coupon-discount') }}"></span>
<span id="route-admin-pos-cancel-order" data-url="{{ route('admin.pos.cancel-order') }}"></span>
<span id="route-admin-pos-quick-view" data-url="{{ route('admin.pos.quick-view') }}"></span>
<span id="route-admin-pos-add-to-cart" data-url="{{ route('admin.pos.add-to-cart') }}"></span>
<span id="route-admin-pos-remove-cart" data-url="{{ route('admin.pos.remove-cart') }}"></span>
<span id="route-admin-pos-empty-cart" data-url="{{ route('admin.pos.empty-cart') }}"></span>
<span id="route-admin-pos-update-quantity" data-url="{{ route('admin.pos.update-quantity') }}"></span>
<span id="route-admin-pos-get-variant-price" data-url="{{ route('admin.pos.get-variant-price') }}"></span>
<span id="route-admin-pos-change-cart-editable" data-url="{{ route('admin.pos.change-cart').'/?cart_id=:value' }}"></span>

<span id="message-cart-word" data-text="{{ translate('the_receipt') }}"></span>
<span id="message-stock-out" data-text="{{ translate('stock_out') }}"></span>
<span id="message-stock-id" data-text="{{ translate('in_stock') }}"></span>
<span id="message-add-to-cart" data-text="{{ translate('add_to_the_receipt') }}"></span>
<span id="message-cart-updated" data-text="{{ translate('the_receipt_was_changed') }}"></span>
<span id="message-update-to-cart" data-text="{{ translate('change_it_on_the_receipt') }}"></span>
<span id="message-cart-is-empty" data-text="{{ translate('the_receipt_is_empty') }}"></span>
<span id="message-enter-valid-amount" data-text="{{ translate('please_enter_a_valid_amount') }}"></span>
<span id="message-less-than-total-amount" data-text="{{ translate('paid_amount_is_less_than_total_amount') }}"></span>
<span id="message-coupon-is-invalid" data-text="{{ translate('this_code_does_not_work_check_its_letters_and_its_dates') }}"></span>
<span id="message-product-quantity-updated" data-text="{{ translate('product_quantity_updated') }}"></span>
<span id="message-coupon-added-successfully" data-text="{{ translate('coupon_added_successfully') }}"></span>
<span id="message-sorry-stock-limit-exceeded" data-text="{{ translate('sorry_stock_limit_exceeded') }}"></span>
<span id="message-please-choose-all-the-options" data-text="{{ translate('please_choose_all_the_options') }}"></span>
<span id="message-item-has-been-removed-from-cart" data-text="{{ translate('the_product_left_the_receipt') }}"></span>
<span id="message-you-want-to-remove-all-items-from-cart" data-text="{{ translate('you_want_to_remove_all_items_from_cart') }}"></span>
<span id="message-you-want-to-create-new-order" data-text="{{ translate('the_receipt_waits_on_the_rail_and_a_new_one_begins') }}"></span>
<span id="message-product-quantity-is-not-enough" data-text="{{ translate('product_quantity_is_not_enough') }}"></span>
<span id="message-sorry-product-is-out-of-stock" data-text="{{ translate('sorry_product_is_out_of_stock') }}"></span>
<span id="message-item-has-been-added-in-your-cart" data-text="{{ translate('the_product_is_on_the_receipt') }}"></span>
<span id="message-extra-discount-added-successfully" data-text="{{ translate('extra_discount_added_successfully') }}"></span>
<span id="message-amount-can-not-be-negative-or-zero" data-text="{{ translate('amount_can_not_be_negative_or_zero') }}"></span>
<span id="message-sorry-the-minimum-value-was-reached" data-text="{{ translate('sorry_the_minimum_value_was_reached') }}"></span>
<span id="message-this-discount-is-not-applied-for-this-amount" data-text="{{ translate('the_discount_does_not_fit_the_sum_of_this_receipt') }}"></span>
<span id="message-please-add-product-in-cart-before-applying-discount" data-text="{{ translate('put_a_product_on_the_receipt_first') }}"></span>
<span id="message-please-add-product-in-cart-before-applying-coupon" data-text="{{ translate('put_a_product_on_the_receipt_first') }}"></span>
<span id="message-product-quantity-cannot-be-zero-in-cart" data-text="{{ translate('product_quantity_can_not_be_less_then_one') }}"></span>
<span id="message-product-quantity-cannot-be-less-then-one" data-text="{{ translate('product_quantity_can_not_be_less_then_one') }}"></span>

@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/printThis/printThis.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/pos-script.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/libs/easyzoom/easyzoom.min.js') }}"></script>
    <script>
        "use strict";
        document.addEventListener('DOMContentLoaded', function () {
            @if($order)
            const offcanvasElement = document.getElementById('print-invoice');
            if (offcanvasElement) {
                const offcanvasInstance = new bootstrap.Offcanvas(offcanvasElement);
                offcanvasInstance.show();
            }
            @endif
        });
    </script>
    <script>
        $(document).ready(function() {
            updateProductCounts(@json($productCounts ?? []));
        });
    </script>
@endpush
