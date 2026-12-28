@php $showInHomepage = getWebConfig('stock_clearance_vendor_offer_in_homepage'); @endphp
@extends('layouts.admin.app')

@section('title', translate('clearance_of_the_shops'))

@section('content')
    <x-k.area name="shops" />
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('clearance_of_the_shops')" :subtitle="translate('the_shops_whose_last_pieces_have_a_stall_on_the_home_page')" />

        @include('admin-views.deal.clearance-sale.partials.clearance-sale-inline-menu')

        <div @class(['k-bazaar', 'is-closed' => $showInHomepage != 1])>
            <form action="{{ route('admin.deal.clearance-sale.update-vendor-offer-status') }}" data-from="clearance-sale"
                  method="post" id="clearance-sale-vendor-offer-status-form" class="no-reload-form reload-true k-bazaar__gate">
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
                        data-on-image="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/door.webp') }}"
                        data-off-image="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/door.webp') }}"
                        data-on-title="{{ translate('Want_to_show_clearance_offer_in_homepage') }}"
                        data-off-title="{{ translate('Want_to_hide_clearance_offer_in_homepage') }}"
                        data-on-message="<p>{{ translate('customers_find_the_stalls_that_are_open_below') }}</p>"
                        data-off-message="<p>{{ translate('no_customer_finds_these_stalls_until_it_is_opened') }}</p>"
                        data-on-button-text="{{ translate('turn_on') }}"
                        data-off-button-text="{{ translate('turn_off') }}">
                    <span class="switcher_control"></span>
                </label>
                <label for="clearance-sale-vendor-offer-status">
                    <b>{{ translate($showInHomepage == 1 ? 'the_street_is_open_on_the_home_page' : 'the_street_is_closed_on_the_home_page') }}</b>
                    <small>{{ translate($showInHomepage == 1 ? 'customers_find_the_stalls_that_are_open_below' : 'no_customer_finds_these_stalls_until_it_is_opened') }}</small>
                </label>
            </form>

            <ul class="k-bazaar__stalls">
                @foreach($vendorList as $key => $vendor)
                    @php
                        $mayChangeSale = $promotionMarkets->mayChange($vendor);
                        $isOpen = $vendor['show_in_homepage'] == 1;
                        $banner = data_get($vendor?->shop?->banner_full_url, 'status') == 200 ? getStorageImages(path: $vendor->shop->banner_full_url, type: 'shop-banner') : null;
                        $shopAddress = route('admin.vendors.view', ['id' => $vendor['user_id'], 'tab' => 'clearance_sale']);
                    @endphp
                    <li class="k-stall">
                        <a @class(['k-front', 'is-open' => $isOpen, 'is-away' => !$isOpen]) data-k-cloth="{{ $vendor['user_id'] % 4 }}" href="{{ $shopAddress }}">
                            <span class="k-front__sign" dir="auto">{{ $vendor?->shop?->name ?? translate('shop_not_found') }}</span>
                            <span class="k-front__cloth" aria-hidden="true"></span>
                            <span class="k-front__house">
                                <span class="k-front__window" aria-hidden="true">@if ($banner)<img src="{{ $banner }}" alt="" loading="lazy">@endif<i></i></span>
                                <span class="k-front__door" aria-hidden="true"><img src="{{ getStorageImages(path:$vendor?->shop?->image_full_url , type: 'shop') }}" alt="" loading="lazy"></span>
                                <span class="k-front__card">{{ translate($isOpen ? 'its_stall_is_open' : 'its_stall_is_closed') }}</span>
                            </span>
                        </a>
                        <dl>
                            <div><dt>{{ translate('rating') }}</dt><dd><span class="k-num">{{number_format($vendor['average_rating'],1)}}</span> <x-k.icon name="star" :size="13" /> <small>{{ translate('reviews') }}: <span class="k-num">{{$vendor->review_count}}</span></small></dd></div>
                            <div><dt>{{ translate('last_pieces') }}</dt><dd class="k-num">{{ $vendor->products_count }}</dd></div>
                            <div><dt>{{ translate('valid_until') }}</dt><dd>{{ dateForItsReaders($vendor->duration_end_date, 'j F Y') }}</dd></div>
                        </dl>
                        <div class="k-stall__counter">
                            <form action="{{ route('admin.deal.clearance-sale.update-vendor-status') }}" method="post" data-from="vendor-status"
                                  id="vendor-status{{ $vendor['id']}}-form" class="no-reload-form reload-true">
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
                                        data-on-image="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/door.webp') }}"
                                        data-off-image="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/door.webp') }}"
                                        data-on-title="{{ translate('open_this_stall_on_the_home_page') }}"
                                        data-off-title="{{ translate('close_this_stall_on_the_home_page') }}"
                                        data-on-message="<p><b dir='auto'>{{ e($vendor?->shop?->name) }}</b></p><p>{{ translate('customers_of_the_home_page_find_its_last_pieces_there') }}</p>"
                                        data-off-message="<p><b dir='auto'>{{ e($vendor?->shop?->name) }}</b></p><p>{{ translate('its_last_pieces_leave_the_home_page_and_its_clearance_goes_on') }}</p>"
                                        data-on-button-text="{{ translate('turn_on') }}"
                                        data-off-button-text="{{ translate('turn_off') }}">
                                    <span class="switcher_control"></span>
                                </label>
                            </form>
                            <span class="k-stall__said">{{ translate('on_the_home_page') }}</span>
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

                @for ($place = $vendorList->count(); $place < 2; $place++)
                    <li class="k-stall k-stall--bare" aria-hidden="true">
                        <span class="k-front is-waiting"><span class="k-front__sign">&nbsp;</span><span class="k-front__cloth"></span><span class="k-front__house"><span class="k-front__window"></span><span class="k-front__door"></span></span></span>
                    </li>
                @endfor
                @if ($vendorList->isEmpty())
                    <li class="k-bazaar__bare"><h2>{{ translate('no_shop_has_a_stall_yet') }}</h2><p>{{ translate('choose_a_shop_beside_and_its_stall_stands_here') }}</p></li>
                @endif
            </ul>

            <aside class="k-pane k-bazaar__waiting">
                <h2 class="k-title">{{ translate('they_can_get_a_stall') }}</h2>
                @if (count($allVendorList) > 0)<p>{{ translate('shops_whose_own_clearance_runs_now_can_have_one') }}</p>@endif
                <label class="k-search">
                    <x-k.icon name="search" :size="16" />
                    <input type="search" class="k-input search-vendor-for-clearance-sale" autocomplete="off" placeholder="{{ translate('Search_Vendors') }}" aria-label="{{ translate('Search_Vendors') }}">
                </label>
                <div class="select-clearance-vendor-search">
                    <div class="search-result-box k-offered">
                        @include('admin-views.deal.clearance-sale.partials._search-vendor', ['vendorList' => $vendorList])
                    </div>
                </div>
            </aside>
        </div>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deal.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/clearance-sale-script.js') }}"></script>
@endpush
