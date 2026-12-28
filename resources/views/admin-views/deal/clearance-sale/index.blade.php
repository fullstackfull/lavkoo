@extends('layouts.admin.app')

@section('title', translate('clearance_of_the_house'))

@section('content')
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('clearance_of_the_house')" :subtitle="translate('the_last_pieces_at_their_last_price_while_they_are_left')">
            <x-slot:actions>
                @if ($clearanceConfig)
                    <x-k.button icon="search" data-bs-toggle="offcanvas" data-bs-target="#clearanceSaleMetaSetupOffcanvas" aria-controls="clearanceSaleMetaSetupOffcanvas">{{ translate('search_and_sharing') }}</x-k.button>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.deal.clearance-sale.partials.clearance-sale-inline-menu')

        <div class="k-last" data-k-bench data-k-last="{{ $clearanceConfig && !$errors->any() ? 'pieces' : 'rules' }}">
            @include('admin-views.deal.clearance-sale.partials._the-tag')
            <div class="k-last__rules">
                @include('admin-views.deal.clearance-sale.partials._clearance-sale-offer-setup')
            </div>
            <div class="k-last__pieces">
                @include('admin-views.deal.clearance-sale.partials._product-add-list')
            </div>
        </div>

        @include('admin-views.deal.clearance-sale.partials._clearance-sale-meta-setup')
        @include('admin-views.deal.clearance-sale.partials._product-add-modal')
        @include('admin-views.deal.clearance-sale.partials._discount-update-modal')
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deal.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/search-and-select-multiple-product.js')}}"></script>
@endpush
