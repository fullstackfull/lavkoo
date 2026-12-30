@extends('layouts.front-end.app')

@section('title', translate('track_Order'))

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
@endpush

@section('content')
    <x-lk.area name="orders" />
    {{-- The garden lies dark until one says which order is asked for; then the lamps it has passed are lit (tracking.blade.php). --}}
    <div class="container py-2 py-md-4 lk-orders-page">
        <x-lk.trail :to="[translate('track_order') => null]" />
        <div class="lk-follow is-asking">
            <div class="lk-stage lk-follow__road" data-lk-scheme="dark">
                <x-lk.garden shape="tall" :reached="0" />
                <x-lk.garden shape="low" :reached="0" />
            </div>
            <section class="lk-pane lk-follow__sheet">
                <div>
                    <h1 class="lk-where__now">{{ translate('where_is_your_order') }}</h1>
                    <p class="lk-follow__soon">{{ translate('enter_your_order_ID_&_phone_number_to_get_delivery_updates') }}</p>
                </div>
                {{-- Who comes back here with a number was told that no order goes with it. --}}
                @if(session()->has('Error') || request()->filled('order_id'))
                    <x-lk.notice kind="wrong" :title="request()->filled('order_id') ? translate('we_found_no_order_with_this_number_and_telephone') : session()->get('Error')">
                        <p>{{ translate('look_at_both_again_the_number_stands_in_the_message_that_confirmed_your_order') }}</p>
                    </x-lk.notice>
                @endif
                @include('web-views.order._ask', ['number' => request('order_id'), 'phone' => request('phone_number')])
                <div class="lk-lookup__else">
                    @if(auth('customer')->check())
                        <x-lk.button kind="text" :href="route('account-oder')">{{ translate('see_all_your_orders') }}</x-lk.button>
                    @endif
                    @if(request()->filled('order_id'))
                        <x-lk.button kind="text" :href="route('track-order.index')">{{ translate('clear') }}</x-lk.button>
                    @endif
                </div>
            </section>
        </div>
    </div>
@endsection

@push('phone_input_assets')
    @include('layouts.front-end.partials._phone-input-assets')
@endpush
