@extends('layouts.front-end.app')

@section('title', $shopInfoArray['name'])

@push('css_or_js')
    @if($shopInfoArray['author_type'] != "admin")
        <meta property="og:image" content="{{ \App\Services\Seo\PictureOnASharedLink::firstOf($shopInfoArray['image_full_url']) }}"/>
        <meta property="og:title" content="{{ $shopInfoArray['name'] }} "/>
        <meta property="og:url" content="{{ route('vendor-shop',['slug' => $shopInfoArray['slug']]) }}">
    @else
        <meta property="og:image" content="{{ \App\Services\Seo\PictureOnASharedLink::firstOf(getInHouseShopConfig(key: 'image_full_url')) }}"/>
        <meta property="og:title" content="{{ $shopInfoArray['name'] }} "/>
        <meta property="og:url" content="{{ route('vendor-shop',['slug' => $shopInfoArray['slug']]) }}">
    @endif

    @if($shopInfoArray['author_type'] != "admin")
        <meta property="twitter:image" content="{{ \App\Services\Seo\PictureOnASharedLink::firstOf($shopInfoArray['image_full_url']) }}"/>
        <meta property="twitter:card" content="summary_large_image"/>
        <meta property="twitter:title" content="{{ $shopInfoArray['name'] }}"/>
        <meta property="twitter:url" content="{{ route('vendor-shop',['slug' => $shopInfoArray['slug']]) }}">
    @else
        <meta property="twitter:image" content="{{ \App\Services\Seo\PictureOnASharedLink::firstOf(getInHouseShopConfig(key: 'image_full_url')) }}"/>
        <meta property="twitter:card" content="summary_large_image"/>
        <meta property="twitter:title" content="{{ $shopInfoArray['name'] }}"/>
        <meta property="twitter:url" content="{{ route('vendor-shop',['slug' => $shopInfoArray['slug']]) }}">
    @endif

    <meta property="og:description" content="{{ $web_config['meta_description'] }}">
    <meta property="twitter:description" content="{{ $web_config['meta_description'] }}">
@endpush

@section('content')
    <x-lk.area name="browse" script />
    <x-lk.area name="street" />
    <div class="container lk-find">
        @include('web-views.seller-view.shop-info-card')

        <form method="GET" action="{{ url()->current() }}" class="product-list-filter">
            @foreach (['offer_type', 'data_from', 'category_id', 'sub_category_id', 'sub_sub_category_id', 'brand_id'] as $__kept)
                @if (is_scalar(request($__kept)) && request($__kept) !== '')<input hidden name="{{ $__kept }}" value="{{ request($__kept) }}">@endif
            @endforeach

            @include('web-views.products.partials._product-list-header', [
                'pageProductsCount' => $products->total(),
                'searchBarSection' => true,
                'sortBySection' => true,
                'showProductsFilter' => false,
                'shopViewPageHeader' => true,
            ])
            @include('web-views.products.partials._list', [
                'productCategories' => $categories,
                'productBrands' => $activeBrands,
                'publishingHouses' => $shopPublishingHouses,
                'authors' => $digitalProductAuthors,
                'dataFrom' => 'shop-view',
                'shopSlug' => $shopInfoArray['slug'],
            ])
        </form>
    </div>

    @if (auth('customer')->check())
        <x-lk.window id="lk-shop-message" kind="drawer" :title="translate('Send_Message_to_vendor')" :text="$shopInfoArray['name']">
            <form action="{{ route('messages') }}" method="post" id="shop-view-chat-form">
                @csrf
                <input value="{{ $shopInfoArray['seller_id'] }}" name="vendor_id" hidden>
                <x-lk.field :label="translate('message')" for="lk-shop-message-words" needed>
                    <textarea id="lk-shop-message-words" name="message" rows="6" required dir="auto" placeholder="{{ translate('write_here') }}..."></textarea>
                </x-lk.field>
            </form>
            <x-slot:foot>
                <x-lk.button kind="line" :href="route('chat', ['type' => 'vendor'])">{{ translate('go_to_chatbox') }}</x-lk.button>
                <x-lk.button kind="main" type="submit" form="shop-view-chat-form">{{ translate('send') }}</x-lk.button>
            </x-slot:foot>
        </x-lk.window>
    @endif
@endsection
