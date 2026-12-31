@extends('layouts.front-end.app')

@section('title', translate('My_Shopping_Cart'))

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
    <x-lk.area name="buying" />
    @if ($notes = session()->pull('order_again_notes'))
        <div class="container pt-3">
            <x-lk.notice kind="warning" :title="translate('not_everything_of_that_order_is_here')">@foreach ($notes as $note)<p dir="auto">{{ $note }}</p>@endforeach</x-lk.notice>
        </div>
    @endif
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
