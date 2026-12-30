@extends('layouts.front-end.app')

@section('title', $deal['title'] ?: translate('flash_Deal_Products'))

@push('css_or_js')
    <meta property="og:title" content="@include('web-views.partials._name-of-the-page')"/>
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="twitter:title" content="@include('web-views.partials._name-of-the-page')"/>
    <meta property="twitter:url" content="{{url()->current()}}">
    @if (\App\Services\Seo\PictureOnASharedLink::isTheUploadedLogo($robotsMetaContentData ?? $web_config['default_meta_content'] ?? null))
        <meta property="og:image" content="{{ $web_config['web_logo']['path'] ?? '' }}"/>
        <meta property="og:description" content="{{ $web_config['meta_description'] }}">
        <meta property="twitter:image" content="{{ $web_config['web_logo']['path'] ?? '' }}"/>
        <meta property="twitter:card" content="summary_large_image"/>
        <meta property="twitter:description" content="{{ $web_config['meta_description'] }}">
    @endif
@endpush

@section('content')
    <x-lk.area name="browse" script />
    <div class="container lk-find">
        @include('web-views.products.partials._flash-deal-countdown')

        <form method="GET" action="{{ url()->current() }}" class="product-list-filter">
            @include('web-views.products.partials._product-list-header', [
                'pageTitleContent' => translate('what_ends_with_this_offer'),
                'pageHeadingLevel' => 2,
                'pageProductsCount' => $products->total(),
                'searchBarSection' => true,
                'sortBySection' => true,
                'showProductsFilter' => false,
            ])
            @include('web-views.products.partials._list', [
                'productBrands' => $activeBrands,
                'publishingHouses' => $web_config['publishing_houses'],
                'authors' => $web_config['digital_product_authors'],
                'dataFrom' => 'flash-deals',
            ])
        </form>
    </div>
@endsection
