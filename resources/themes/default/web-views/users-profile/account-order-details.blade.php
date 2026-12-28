@use('App\Services\Address\AddressSnapshotLines')
@extends('layouts.front-end.app')

@section('title', translate('order') . ' #' . $order->id)
@push('css_or_js')
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/payment.css') }}">
@endpush

@section('content')
    <x-lk.area name="orders" />
    <div class="container py-2 py-md-4 lk-orders-page">
        <div class="row">
            @include('web-views.partials._profile-aside')

            <section class="col-lg-9">
                @include('web-views.users-profile.account-details.partial')

                @if($order['order_type'] === "default_type")
                    @php($road = \App\Services\Storefront\OrderOnItsRoad::withItsTimes(order: $order, isOnlyDigital: \App\Services\Storefront\OrderOnItsRoad::isOnlyDigital(order: $order)))
                    <section class="lk-stage lk-where" data-lk-scheme="dark">
                        <div class="lk-where__said">@include('web-views.users-profile.orders._where')</div>
                        @include('web-views.users-profile.orders._road')
                    </section>
                @elseif($order['order_type'] === "POS")
                    <section class="lk-stage lk-counter" data-lk-scheme="dark">
                        <div><p class="lk-where__small">{{ translate('POS_Order') }}</p><h2 class="lk-where__now">{{ translate('you_took_it_with_you_from_the_shop') }}</h2></div>
                        <x-lk.scene name="bag_full" :height="150" />
                    </section>
                @endif

                <div class="lk-filed">
                    <div class="lk-filed__main">
                        @include('web-views.users-profile.orders._open')
                        @include('web-views.partials._fulfillment-shipments', ['orderId' => $order['id']])
                        @include('web-views.users-profile.orders._things')
                        @include('web-views.users-profile.orders._label')
                    </div>
                    <aside class="lk-filed__side">@include('web-views.users-profile.orders._receipt')</aside>
                </div>
            </section>
        </div>
    </div>

    @include('web-views.users-profile.orders._transfer')
    @include('web-views.partials._choose-payment-method-order-details',[
        'order' => $order,
        'paymentGatewayList' => $paymentGatewayList,
    ])

    <span id="message-ratingContent"
          data-poor="{{ translate('poor') }}"
          data-average="{{ translate('average') }}"
          data-good="{{ translate('good') }}"
          data-good-message="{{ translate('the_delivery_service_is_good') }}"
          data-good2="{{ translate('very_Good') }}"
          data-good2-message="{{ translate('this_delivery_service_is_very_good_I_am_highly_impressed') }}"
          data-excellent="{{ translate('excellent') }}"
          data-excellent-message="{{ translate('best_delivery_service_highly_recommended') }}"
    ></span>
@endsection

@push('script')
    <script src="{{ theme_asset(path: 'public/assets/front-end/js/spartan-multi-image-picker.js') }}"></script>
    <script src="{{ theme_asset(path: 'public/assets/front-end/js/payment.js') }}"></script>
@endpush
