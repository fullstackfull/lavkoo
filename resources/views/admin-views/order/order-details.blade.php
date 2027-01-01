@extends('layouts.admin.app')

@section('title', translate('order_Details'))

@section('content')
@use('App\Services\Address\AddressSchema')
@use('App\Services\Orders\FileOfAnOrder')
@use('Illuminate\Support\Str')
@php($file = app(FileOfAnOrder::class))
@php($road = $file->road(order: $order, isOnlyFiles: (bool) $isOrderOnlyDigital))
@php($shippingAddress = $order['shipping_address_data'] ?? null)
@php($billing = $order['billing_address_data'])
@php($unifiedAddress = AddressSchema::enabled())
@php($hasNote = !is_null($order['order_note']) && !empty($order['order_note']))
@php($isStoryBesideTheMoney = $order->delivery_type || $order->details->count() > 1)
<x-k.area name="orders" script />
<div class="content container-fluid k-order" data-k-order>
    @include('admin-views.order.partials.details._stage')

    <div class="k-order__file" id="printableArea">
        <div class="k-order__wide">
            @include('admin-views.order.partials.details._marks')
            @if ($hasNote)
                <blockquote class="k-order__slip" aria-label="{{ translate('order_note') }}">
                    <p dir="auto">{{ Str::limit($order['order_note'], 250) }} @if (strlen($order['order_note']) > 250)<button type="button" class="k-order__more" data-bs-toggle="modal" data-bs-target="#orderNoteModal">{{ translate('read_more') }}</button>@endif</p>
                </blockquote>
            @endif

            @include('admin-views.order.partials.details._goods')

            <div class="k-order__out">
                <section class="k-order__label" aria-label="{{ translate('shipping_address') }}">
                    @if ($physicalProduct || !empty((array) $shippingAddress))
                        @if (!empty((array) $shippingAddress))
                            @include('admin-views.order.partials.details._label', ['copy' => $shippingAddress, 'heading' => translate('shipping_address'), 'drawer' => 'shippingAddressUpdateModal'])
                            @if (getWebConfig('map_api_status') == 1 && isset($shippingAddress?->latitude) && isset($shippingAddress?->longitude))
                                @if (FileOfAnOrder::hasAPlace($shippingAddress))
                                <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-bs-toggle="modal" data-bs-target="#locationModal"><x-k.icon name="pin" :size="16" /> {{ translate('On_Map') }}</button>
                                @endif
                            @endif
                        @elseif($physicalProduct)
                            <p class="k-order__nobody">{{translate('no_shipping_address_found')}}</p>
                        @endif
                    @endif
                    @if($order['payment_method'] == 'cash_on_delivery' && $order['bring_change_amount'] > 0)
                        <p class="k-order__change"><x-k.icon name="coins" :size="18" /> <span>{{ translate('Please_bring') }} <b class="k-num">{{ amountWithCode(amount: $order['bring_change_amount'], currencyCode: $order['bring_change_amount_currency']) }}</b> {{ translate('in_change_for_the_customer_when_making_the_delivery') }}</span></p>
                    @endif
                    @if(getWebConfig('order_verification'))
                        <p class="k-order__code">{{translate('order_verification_code')}} <b class="k-num" dir="ltr">{{$order['verification_code'] }}</b></p>
                    @endif
                    @if(!empty((array) $billing))
                        @if (FileOfAnOrder::isTheSameAddress($shippingAddress, $billing))
                            <details class="k-order__same">
                                <summary><span>{{ translate('billing_address') }} <small>{{ translate('is_the_same_address') }}</small></span> <x-k.icon name="chevron-down" :size="16" /></summary>
                                @include('admin-views.order.partials.details._label', ['copy' => $billing, 'heading' => translate('billing_address'), 'drawer' => 'billingAddressUpdateModal'])
                            </details>
                        @else
                            @include('admin-views.order.partials.details._label', ['copy' => $billing, 'heading' => translate('billing_address'), 'drawer' => 'billingAddressUpdateModal'])
                        @endif
                    @endif
                </section>
                <div class="k-order__carried">
                    @include('admin-views.order.partials.details._courier')
                    @include('admin-views.order._fulfillments-card', ['order' => $order])
                    @include('admin-views.order.partials.details._packing')
                    @if (!$isStoryBesideTheMoney)
                        @include('admin-views.order.partials.details._story')
                    @endif
                </div>
            </div>
        </div>

        <div class="k-order__money">
            @include('admin-views.order.partials.details._receipt')
            @include('admin-views.order._pay-later-card', ['order' => $order])
            @include('admin-views.order.partials.details._staff-notes')
            @if ($isStoryBesideTheMoney)
                @include('admin-views.order.partials.details._story')
            @endif
        </div>
    </div>
    @include('admin-views.odoo.matching._papers', ['type' => 'order', 'record' => $order['id']])
</div>

@include('admin-views.order.partials.details._windows')
@include('admin-views.order.partials.details._texts')
@endsection

@push('script')
    @if($unifiedAddress)
        @include('partials.address._unified-address-script')
    @endif
    @if(getWebConfig('map_api_status') == 1)
        <script
            src="https://maps.googleapis.com/maps/api/js?key={{ getWebConfig('map_api_key') }}&callback=mapCallBackFunction&loading=async&libraries=places&v=3.56"
            defer>
        </script>
    @endif

    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf-worker.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/multiple-document-upload.js') }}"></script>

    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/order.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/order-edit.js') }}"></script>
    <script>
        openOffcanvasAfterModal('#confirm-edit-order', '#confirm-edit-order-modal', '#offcanvasEditProducts');
</script>
@endpush

