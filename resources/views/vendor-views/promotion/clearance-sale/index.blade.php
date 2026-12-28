@extends('layouts.vendor.app')

@section('title', translate('Clearance_Sale'))

@php
    use App\Services\Deals\DealsByTheirDays;
    use App\Services\Deals\TheLastPieces;

    $state = $clearanceConfig ? TheLastPieces::stateOf(sale: $clearanceConfig) : null;
    $isOpen = $state === DealsByTheirDays::RUNNING;
@endphp

@section('content')
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Clearance_Sale')">
            @if ($clearanceConfig)
                <x-slot:actions>
                    <button type="button" class="k-btn k-btn--secondary" data-toggle="offcanvas" data-target=".clearanceSaleMetaSetupOffcanvas"><x-k.icon name="search" :size="15" />{{ translate('search_and_sharing') }}</button>
                </x-slot:actions>
            @endif
        </x-k.page-header>

        {{-- One window of a shop: its sign, its days as a ribbon, its goods with the old and the new price. Under it, the rules it follows. --}}
        <div @class(['k-shopfront', 'is-open' => $isOpen, 'is-new' => !$clearanceConfig]) data-k-shopfront>
            <section class="k-front" aria-label="{{ translate($isOpen ? 'the_window_is_open' : 'the_window_is_closed') }}">
                <i class="k-front__awning" aria-hidden="true"></i>
                @include('vendor-views.promotion.clearance-sale.partials._the-sign')
                <i class="k-front__shutter" aria-hidden="true"></i>
                @include('vendor-views.promotion.clearance-sale.partials._product-add-list')
            </section>
            @include('vendor-views.promotion.clearance-sale.partials._clearance-sale-offer-setup')
        </div>

        @include('vendor-views.promotion.clearance-sale.partials._clearance-sale-meta-setup')
        @include('vendor-views.promotion.clearance-sale.partials._product-add-modal')
        @include('vendor-views.promotion.clearance-sale.partials._discount-update-modal')

        <span id="get-search-product-for-clearance-route" data-action="{{ route('vendor.clearance-sale.search-product-for-clearance') }}"></span>
        <span id="product-already-selected-message" data-message="{{ translate('product_is_already_selected') }}"></span>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor/clearance-sale.js') }}"></script>
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/search-and-select-multiple-product.js')}}"></script>
@endpush
