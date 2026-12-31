@extends('layouts.front-end.app')

@section('title', translate('track_Order') . ' #' . $orderDetails['id'])

@push('css_or_js')
    @if (\App\Services\Seo\PictureOnASharedLink::isTheUploadedLogo($robotsMetaContentData ?? $web_config['default_meta_content'] ?? null))
        <meta property="og:image" content="{{$web_config['web_logo']['path'] ?? ''}}"/>
        <meta property="og:title" content="{{$web_config['company_name']}} "/>
        <meta property="og:url" content="{{url()->current()}}">
        <meta property="og:description" content="{{ $web_config['meta_description'] }}">
        <meta property="twitter:image" content="{{$web_config['web_logo']['path'] ?? ''}}"/>
        <meta property="twitter:card" content="summary_large_image"/>
        <meta property="twitter:title" content="{{$web_config['company_name']}}"/>
        <meta property="twitter:url" content="{{url()->current()}}">
        <meta property="twitter:description" content="{{ $web_config['meta_description'] }}">
    @endif
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/payment.css') }}">
@endpush

@section('content')
    <x-lk.area name="orders" />
    <div class="container py-2 py-md-4 lk-orders-page">
        <x-lk.trail :to="[translate('track_order') => route('track-order.index'), translate('order') . ' #' . $orderDetails['id'] => null]" />
        <header class="lk-file">
            <div>
                <h1 class="lk-file__title">{{translate('order')}} <bdi>#{{ $orderDetails['id'] }}</bdi></h1>
                <p class="lk-file__facts">
                    @include('web-views.users-profile.orders._state', ['order' => $orderDetails])
                    <time datetime="{{ $orderDetails['created_at'] }}">{{ dateForItsReaders(date: $orderDetails['created_at'], format: 'j F Y') }}</time>
                    @if($orderDetails['edited_status'] == 1)
                        <span>{{ translate('the_shop_changed_this_order') }}</span>
                    @endif
                </p>
            </div>
        </header>

        @push('beside-the-road')
            @include('web-views.partials._fulfillment-shipments', ['orderId' => $orderDetails['id']])
            @if (\App\Services\Refund\GuestOrderKey::isOffered($orderDetails) && $user_phone)
                <form class="lk-pane lk-guest-ask" action="{{ route('guest-order.code') }}" method="post">
                    @csrf
                    <input type="hidden" name="order_id" value="{{ $orderDetails['id'] }}">
                    <input type="hidden" name="phone_number" value="{{ $user_phone }}">
                    <h2 class="lk-pane__title">{{ translate('call_it_off_or_send_something_back') }}</h2>
                    <p>{{ translate('we_send_a_code_to_the_phone_and_the_e_mail_of_this_order_first') }}</p>
                    <button type="submit" class="lk-btn">{{ translate('send_me_the_code') }}</button>
                </form>
            @endif
            <section class="lk-pane lk-lookup__again">
                <h2 class="lk-pane__title">{{ translate('look_for_another_order') }}</h2>
                @include('web-views.order._ask', ['phone' => $user_phone])
            </section>
        @endpush
        @include('web-views.users-profile.orders._follow', [
            'order' => $orderDetails,
            'road' => \App\Services\Storefront\OrderOnItsRoad::withItsTimes(order: $orderDetails, isOnlyDigital: $isOrderOnlyDigital),
            'ways' => [translate('view_order_details') => '#order-details'],
        ])
    </div>

    @include('web-views.order._bought')

    <div class="modal fade" id="digital_product_order_otp_verify" tabindex="-1" aria-labelledby="digital_product_order_otp_verifyLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="lk-window__head">
                    <h2 class="lk-window__title" id="digital_product_order_otp_verifyLabel">{{ translate('download_your_product') }}</h2>
                    <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
                </div>
                <div class="modal-body lk-window__body"></div>
            </div>
        </div>
    </div>

    <span id="route-digital-product-download-otp-reset" data-url="{{ route('digital-product-download-otp-reset') }}" data-went-wrong="{{ translate('something_went_wrong') }}"></span>
@endsection

@push('script')
    <script src="{{ theme_asset(path: 'public/assets/front-end/js/tracking.js') }}"></script>
    <script src="{{ theme_asset(path: 'public/assets/front-end/js/payment.js') }}"></script>
@endpush

@push('phone_input_assets')
    @include('layouts.front-end.partials._phone-input-assets')
@endpush
