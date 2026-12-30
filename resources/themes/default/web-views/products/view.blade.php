@extends('layouts.front-end.app')

@section('title', $pageTitleContent)

@push('css_or_js')
    <meta property="og:title" content="@include('web-views.partials._name-of-the-page')"/>
    <meta property="og:url" content="{{ $addressOfThePage ?? url()->current() }}">
    <meta property="twitter:title" content="@include('web-views.partials._name-of-the-page')"/>
    <meta property="twitter:url" content="{{ $addressOfThePage ?? url()->current() }}">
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
    @php
        // One head to a page: a brand's page narrowed to a department would otherwise carry both.
        $__arrangement = app(\App\Services\Theme\ShopScreenFrame::class)->arrangementOf(request: request());
        $__headIsBeside = ($__arrangement['page_heading'] ?? 'theme') === 'beside' && array_key_exists('heading_image', $__arrangement);
        $__hasHead = $__headIsBeside || !empty($brandPageHeader['brand']) || !empty($categoryPageHeader['category']);
        $__word = is_string($data['name']) ? trim($data['name']) : '';
        // Which of the products is asked for here only where the address of the page has not answered it.
        $__mayAskWhich = $__word === '' && !$__hasHead && in_array($data['data_from'] ?: 'default', request()->routeIs('products', 'discounted-products', 'clearance-sale-products', 'featured-deal-products') ? ['default', 'best-selling', 'top-rated', 'most-favorite'] : [], true);
        // Nothing here although nothing was chosen: there is nothing to order or to narrow.
        $__isBare = $products->total() === 0 && app(\App\Services\Storefront\ChosenFilters::class)->of(request: request()) === [] && !($__mayAskWhich && !in_array($data['data_from'], [null, '', 'default'], true));
    @endphp
    <div class="container lk-find">
        @if ($__headIsBeside)
            @include('web-views.products.partials._head-beside', ['campaign' => \App\Services\Theme\PageCampaign::of(arrangement: $__arrangement, part: \App\Services\Theme\PageCampaign::HEADING), 'text' => $__arrangement['heading_text'] ?? ''])
        @elseif (!empty($brandPageHeader['brand']))
            @include('web-views.products.partials._brand-header')
        @else
            @include('web-views.products.partials._category-header')
        @endif

        <form method="GET" action="{{ url()->current() }}" class="product-list-filter {{ $__isBare ? 'is-bare' : '' }}">
            @foreach (['name', 'offer_type', 'search_category_value', 'sub_category_id', 'sub_sub_category_id'] as $__kept)
                @if (is_string(request($__kept)) && request($__kept) !== '')<input hidden name="{{ $__kept }}" value="{{ request($__kept) }}">@endif
            @endforeach
            @if (request('category_id'))<input hidden name="category_id" value="{{ request('category_id') }}">@endif
            @if (request('brand_id'))<input hidden name="brand_id" value="{{ request('brand_id') }}">@endif
            @if (!$__mayAskWhich && $data['data_from'])<input hidden name="data_from" value="{{ $data['data_from'] }}">@endif

            @include('web-views.products.partials._product-list-header', [
                'pageTitleContent' => match (true) { $__hasHead => '', $__word !== '' => strtr(translate('what_was_found_for_a_word'), [':word' => $__word]), default => $pageTitleContent },
                'mayChangeColumns' => !empty($__arrangement['shopper_may_change_columns']),
                'pageProductsCount' => $products->total(),
                'searchBarSection' => true,
                'sortBySection' => true,
                'showProductsFilter' => $__mayAskWhich,
            ])
            @includeWhen($__word !== '' && $products->currentPage() === 1, 'web-views.profiles._found', ['__words' => $__word])
            @include('web-views.products.partials._list', [
                'productCategories' => $categories,
                'productBrands' => $activeBrands,
                'publishingHouses' => $web_config['publishing_houses'],
                'authors' => $web_config['digital_product_authors'],
                'dataFrom' => request('data_from'),
            ])
        </form>
    </div>
@endsection
