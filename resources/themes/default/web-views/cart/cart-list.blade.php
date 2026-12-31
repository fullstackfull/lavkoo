@extends('layouts.front-end.app')

@section('title', translate('My_Shopping_Cart'))

@push('css_or_js')
    @if (\App\Services\Seo\PictureOnASharedLink::isTheUploadedLogo($robotsMetaContentData ?? $web_config['default_meta_content'] ?? null))
        <meta property="og:image" content="{{$web_config['web_logo']['path'] ?? ''}}"/>
        <meta property="og:url" content="{{url()->current()}}">
        <meta name="twitter:image" content="{{$web_config['web_logo']['path'] ?? ''}}"/>
        <meta name="twitter:card" content="summary_large_image"/>
        <meta name="twitter:url" content="{{url()->current()}}">
    @endif
@endpush

@section('content')
    <x-lk.area name="buying" />
    <div class="container lk-buys" id="cart-summary">
        @include(VIEW_FILE_NAMES['products_cart_details_partials'])
    </div>

    <span id="get-cart-select-cart-items" data-route="{{ route('cart.select-cart-items') }}"></span>
@endsection

@push('script')
    <script>
        cartQuantityInitialize();
    </script>
@endpush
