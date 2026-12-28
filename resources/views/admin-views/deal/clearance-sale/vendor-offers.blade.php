@php $showInHomepage = getWebConfig('stock_clearance_vendor_offer_in_homepage'); @endphp
@extends('layouts.admin.app')

@section('title', translate('Vendor_Offers'))

@section('content')
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('clearance_sale')" :subtitle="translate('the_shops_whose_last_pieces_have_a_stall_on_the_home_page')" />

        @include('admin-views.deal.clearance-sale.partials.clearance-sale-inline-menu')

        <div @class(['k-street', 'is-closed' => $showInHomepage != 1])>
            <form action="{{ route('admin.deal.clearance-sale.update-vendor-offer-status') }}" data-from="clearance-sale"
                  method="post" id="clearance-sale-vendor-offer-status-form" class="no-reload-form k-street__gate">
                @csrf
                <input type="hidden" name="show-offer-id" value="{{ isset($clearanceConfig) ? $clearanceConfig['id'] : null}}">
                <label class="switcher" for="clearance-sale-vendor-offer-status">
                    <input
                        class="switcher_input custom-modal-plugin"
                        type="checkbox" value="1" name="homepage-status"
                        id="clearance-sale-vendor-offer-status"
                        {{  $showInHomepage == 1 ? 'checked':'' }}
                        @disabled(!$promotionMarkets->mayChangeWhatEveryMarketShares())
                        data-modal-type="input-change-form"
                        data-modal-form="#clearance-sale-vendor-offer-status-form"
                        data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/clearance-sale-on.png') }}"
                        data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/clearance-sale-off.png') }}"
                        data-on-title="{{ translate('Want_to_show_clearance_offer_in_homepage') }}"
                        data-off-title="{{ translate('Want_to_hide_clearance_offer_in_homepage') }}"
                        data-on-message="<p>{{ translate('if_enabled_this_product_will_be_available_on_the_website_and_customer_app') }}</p>"
                        data-off-message="<p>{{ translate('if_disabled_this_product_will_be_hidden_from_the_website_and_customer_app') }}</p>"
                        data-on-button-text="{{ translate('turn_on') }}"
                        data-off-button-text="{{ translate('turn_off') }}">
                    <span class="switcher_control"></span>
                </label>
                <label for="clearance-sale-vendor-offer-status">
                    <b>{{ translate($showInHomepage == 1 ? 'the_street_is_open_on_the_home_page' : 'the_street_is_closed_on_the_home_page') }}</b>
                    <small>{{ translate($showInHomepage == 1 ? 'customers_find_the_stalls_that_are_open_below' : 'no_customer_finds_these_stalls_until_it_is_opened') }}</small>
                </label>
            </form>

            <ul class="k-street__stalls">
                @foreach($vendorList as $key => $vendor)
                    @php
                        $mayChangeSale = $promotionMarkets->mayChange($vendor);
                        $shopAddress = route('admin.vendors.view', ['id' => $vendor['user_id'], 'tab' => 'clearance_sale']);
                    @endphp
                    <li @class(['k-stall', 'is-open' => $vendor['show_in_homepage'] == 1])>
                        <i class="k-stall__awning" aria-hidden="true"></i>
                        <a class="k-stall__shop" href="{{ $shopAddress }}">
                            <img src="{{ getStorageImages(path:$vendor?->shop?->image_full_url , type: 'shop') }}" alt="" loading="lazy">
                            <b dir="auto">{{$vendor?->shop?->name}}</b>
                            <small><x-k.icon name="star" :size="13" /><span class="k-num">{{number_format($vendor['average_rating'],1)}}</span> · {{ translate('reviews') }}: <span class="k-num">{{$vendor->review_count}}</span></small>
                        </a>
                        <dl>
                            <div><dt>{{ translate('last_pieces') }}</dt><dd class="k-num">{{ $vendor->products_count }}</dd></div>
                            <div><dt>{{ translate('valid_until') }}</dt><dd>{{ dateForItsReaders($vendor->duration_end_date, 'j F Y') }}</dd></div>
                        </dl>
                        <div class="k-stall__counter">
                            <form action="{{ route('admin.deal.clearance-sale.update-vendor-status') }}" method="post" data-from="vendor-status"
                                  id="vendor-status{{ $vendor['id']}}-form" class="no-reload-form">
                                @csrf
                                <input type="hidden" name="id" value="{{ $vendor['id']}}">
                                <label class="switcher" for="vendor-status{{ $vendor['id']}}">
                                    <input
                                        class="switcher_input custom-modal-plugin"
                                        type="checkbox" value="1" name="status"
                                        id="vendor-status{{ $vendor['id']}}"
                                        {{ $vendor['show_in_homepage'] == 1 ? 'checked' : '' }}
                                        @disabled(!$mayChangeSale)
                                        aria-label="{{ translate('on_the_home_page') }}: {{ $vendor?->shop?->name }}"
                                        data-modal-type="input-change-form"
                                        data-modal-form="#vendor-status{{ $vendor['id']}}-form"
                                        data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/clearance-sale-on.png') }}"
                                        data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/clearance-sale-off.png') }}"
                                        data-on-title="{{ translate('Want_to_show').' '.$vendor?->shop?->name.' '.translate('clearance_offer_in_homepage') }}"
                                        data-off-title="{{ translate('Want_to_hide').' '.$vendor?->shop?->name.' '.translate('clearance_offer_in_homepage') }}"
                                        data-on-message="<p>{{ translate('if_enabled_this_product_will_be_available_on_the_website_and_customer_app') }}</p>"
                                        data-off-message="<p>{{ translate('if_disabled_this_product_will_be_hidden_from_the_website_and_customer_app') }}</p>"
                                        data-on-button-text="{{ translate('turn_on') }}"
                                        data-off-button-text="{{ translate('turn_off') }}">
                                    <span class="switcher_control"></span>
                                </label>
                            </form>
                            <span class="k-stall__said">{{ translate($vendor['show_in_homepage'] == 1 ? 'its_stall_is_open' : 'its_stall_is_closed') }}</span>
                            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" data-k-tip="{{ translate('View') }}" aria-label="{{ translate('View') }}: {{ $vendor?->shop?->name }}" href="{{ $shopAddress }}"><x-k.icon name="eye" :size="15" /></a>
                            @if ($mayChangeSale)
                                <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete-data" data-id="vendor-{{ $vendor['id']}}" data-k-tip="{{ translate('take_its_stall_away') }}" aria-label="{{ translate('take_its_stall_away') }}: {{ $vendor?->shop?->name }}"><x-k.icon name="trash" :size="15" /></button>
                                <form action="{{ route('admin.deal.clearance-sale.vendor-delete',[$vendor['id']]) }}"
                                      method="post" id="vendor-{{ $vendor['id']}}" hidden>
                                    @csrf @method('delete')
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach

                <li class="k-stall k-stall--free">
                    <i class="k-stall__awning" aria-hidden="true"></i>
                    <h2>{{ translate($vendorList->count() > 0 ? 'another_place_in_the_street' : 'no_shop_has_a_stall_yet') }}</h2>
                    <p>{{ translate('shops_whose_own_clearance_runs_now_can_have_one') }}</p>
                    <div class="dropdown">
                        <label class="k-search">
                            <x-k.icon name="search" :size="16" />
                            <input type="search" class="k-input search-vendor-for-clearance-sale" autocomplete="off" placeholder="{{ translate('Search_Vendors') }}" aria-label="{{ translate('Search_Vendors') }}">
                        </label>
                        <div class="dropdown-menu select-clearance-vendor-search d-none">
                            <div class="search-result-box k-offered">
                                @include('admin-views.deal.clearance-sale.partials._search-vendor', ['vendorList' => $vendorList])
                            </div>
                        </div>
                    </div>
                </li>
            </ul>
        </div>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deal.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/clearance-sale-script.js') }}"></script>
@endpush
