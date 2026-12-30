@extends('layouts.front-end.app')

@section('title', ($storeFilter === 'top-vendors' ? translate('top_Stores') : translate('all_shops')))

@push('css_or_js')
    <meta property="og:title" content="@include('web-views.partials._name-of-the-page')"/>
    <meta property="og:url" content="{{url()->current()}}">
    <meta property="twitter:title" content="@include('web-views.partials._name-of-the-page')"/>
    <meta property="twitter:url" content="{{url()->current()}}">
    @if (\App\Services\Seo\PictureOnASharedLink::isTheUploadedLogo($robotsMetaContentData ?? $web_config['default_meta_content'] ?? null))
        <meta property="og:image" content="{{$web_config['web_logo']['path'] ?? ''}}"/>
        <meta property="og:description" content="{{ $web_config['meta_description'] }}">
        <meta property="twitter:image" content="{{$web_config['web_logo']['path'] ?? ''}}"/>
        <meta property="twitter:card" content="summary_large_image"/>
        <meta property="twitter:description" content="{{ $web_config['meta_description'] }}">
    @endif
@endpush

@section('content')
    <x-lk.area name="browse" script />
    <x-lk.area name="street" />
    @php
        $__filters = app(\App\Services\Storefront\ChosenFilters::class);
        $__chosen = $__filters->of(request: request());
        $__kept = array_filter(request()->only(['brand_id', 'category_id', 'sub_category_id', 'sub_sub_category_id', 'product_type', 'publishing_house_id', 'author_id']));
    @endphp
    <div class="container lk-find">
        @include('web-views.products.partials._doors-head', [
            'title' => $storeFilter === 'top-vendors' ? translate('top_Stores') : translate('all_shops'),
            'count' => $vendorsList->total(), 'address' => route('vendors'), 'field' => 'shop_name', 'word' => $shopName, 'asks' => translate('Search_Store'), 'kept' => $__kept,
            'order' => $order_by ?: ($storeFilter === 'top-vendors' ? 'most-orders' : ''),
            'orders' => [
                '' => translate('Default'), 'most-orders' => translate('the_most_orders'), 'rating-high-to-low' => translate('rating_from_the_highest'), 'rating-low-to-high' => translate('rating_from_the_lowest'),
                'highest-products' => translate('the_most_products'), 'lowest-products' => translate('the_fewest_products'), 'asc' => translate('name_from_a_to_z'), 'desc' => translate('name_from_z_to_a'),
            ],
            'filterWindow' => 'lk-shops-filter', 'chosenCount' => count($__chosen),
        ])

        @if ($__chosen !== [])
            <ul class="lk-chosen" aria-label="{{ translate('chosen_filters') }}">
                @foreach ($__chosen as $__one)
                    <li><x-lk.chip :href="$__one['without']" rel="nofollow"><bdi>{{ $__one['says'] }}</bdi><x-lk.icon name="close" /></x-lk.chip></li>
                @endforeach
                @if (count($__chosen) > 1)<li><a class="lk-chosen__all" href="{{ $__filters->addressWithoutAny(request: request()) }}" rel="nofollow">{{ translate('clear_all') }}</a></li>@endif
            </ul>
        @endif

        @if (count($vendorsList) > 0)
            <div class="lk-street">
                @foreach ($vendorsList as $vendorItem)
                    @include('web-views.seller-view.partials._shop-front')
                @endforeach
            </div>
            <x-lk.pager class="lk-list__pages" :pages="$vendorsList" />
        @else
            <x-lk.empty scene="search_none" :title="$shopName !== '' ? strtr(translate('nothing_was_found_for_a_word'), [':word' => $shopName]) : translate('Sorry_no_data_found_related_to_your_search')">
                @if ($shopName !== '' || $__chosen !== [])<x-lk.button kind="main" :href="route('vendors')">{{ translate('all_shops') }}</x-lk.button>@endif
            </x-lk.empty>
        @endif

        <x-lk.window id="lk-shops-filter" kind="drawer" :title="translate('what_the_shops_sell')" :wide="400">
            <div class="lk-narrow" id="SearchParameters">
                @include('web-views.products.partials._filter-product-type', ['dataFrom' => 'vendors'])
                @include('web-views.products.partials._filter-product-categories', ['productCategories' => $categories, 'dataFrom' => 'vendors'])
                @include('web-views.products.partials._filter-product-brands', ['productBrands' => $activeBrands, 'dataFrom' => 'vendors'])
                @if (request('product_type') == 'digital')
                    @include('web-views.products.partials._filter-publishing-houses', ['productPublishingHouses' => $web_config['publishing_houses'], 'dataFrom' => 'vendors'])
                    @include('web-views.products.partials._filter-product-authors', ['productAuthors' => $web_config['digital_product_authors'], 'dataFrom' => 'vendors'])
                @endif
            </div>
        </x-lk.window>
    </div>
@endsection
