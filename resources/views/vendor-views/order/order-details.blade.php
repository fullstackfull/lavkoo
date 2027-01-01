@extends('layouts.vendor.app')
@section('title', translate('order_Details') . ' ' . $order['id'])

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/plugins/intl-tel-input/css/intlTelInput.css') }}">
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-product.css') }}" rel="stylesheet">
@endpush

@section('content')
@use('App\Services\Address\AddressSchema')
@use('App\Services\Orders\FileOfAnOrder')
@php($file = app(FileOfAnOrder::class))
@php($shippingAddress = $order['shipping_address_data'] ?? null)
@php($billing = $order['billing_address_data'])
@php($unifiedAddress = AddressSchema::enabled())
{{-- Who may only look at the orders reads this page and is offered nothing that would be refused. --}}
@php($mayWork = app(\App\Services\Marketplace\OpenDoors::class)->may('orders.manage'))
<x-k.area name="orders" script />
<x-k.area name="shop-day" script />
<div class="content container-fluid k-order k-packs" data-k-order>
    @include('vendor-views.order.partials.details._head')

    <div id="printableArea" class="k-packs__file">
        @include('vendor-views.order.partials.details._shelf')
        @include('vendor-views.order.partials.details._returning')

        <div class="k-packs__under">
            <div class="k-packs__way">
                @include('vendor-views.order.partials.details._label')
                <div class="k-packs__after">
                    @include('vendor-views.order.partials.details._courier')
                    @include('vendor-views.order.partials.details._parcels')
                    @include('vendor-views.order.partials.details._story')
                </div>
            </div>
            @include('vendor-views.order.partials.details._receipt')
        </div>
    </div>
</div>

@include('vendor-views.order.partials.details._windows')
@include('vendor-views.order.partials.details._texts')
@endsection

@push('script')
    @if($unifiedAddress)
        @include('partials.address._unified-address-script')
    @endif
    @if(getWebConfig('map_api_status') ==1 )
        <script src="https://maps.googleapis.com/maps/api/js?key={{getWebConfig('map_api_key')}}&callback=mapCallBackFunction&loading=async&libraries=places&v=3.56" defer></script>
    @endif
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf-worker.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/multiple-document-upload.js') }}"></script>
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/vendor/order.js')}}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/vendor/js/order-edit.js') }}"></script>
    <script>
        openOffcanvasAfterModal('#confirm-edit-order', '#confirm-edit-order-modal', '#offcanvasEditProducts');
    </script>
@endpush
