{{-- What stands over a list: its name and how many it holds, and the tools: a word to look for among them, their order, how many in a row, and on a phone the sheet that narrows. --}}
<div class="lk-list-top">
    @if(isset($shopViewPageHeader) && $shopViewPageHeader && $stockClearanceSetup && $stockClearanceProducts > 0)
        <x-lk.tabs :label="translate('Products')">
            <a href="{{ route('vendor-shop', ['slug' => $shopInfoArray['slug']]) }}" @if (request('offer_type') != 'clearance_sale') aria-current="page" @endif>{{ translate('all_product') }}</a>
            <a href="{{ route('vendor-shop',['slug' => $shopInfoArray['slug'], 'offer_type' => 'clearance_sale']) }}" @if (request('offer_type') == 'clearance_sale') aria-current="page" @endif>{{ translate('clearance_sale') }}</a>
        </x-lk.tabs>
    @endif
    <div class="lk-list-top__name">
        @if(!empty($pageTitleContent))
            <h{{ $pageHeadingLevel ?? 1 }} class="lk-list-top__title" dir="auto">{{ $pageTitleContent }}</h{{ $pageHeadingLevel ?? 1 }}>
        @endif
        <p>@if(empty($pageTitleContent)){{ translate('results') }}: @endif<bdi class="view-page-item-count">{{ number_format($pageProductsCount) }}</bdi></p>
    </div>

    <div class="lk-list-top__tools">
        @if(!empty($searchBarSection) && !request()->has('global_search_input'))
            <div class="lk-list-top__search">
                <x-lk.icon name="search" />
                <input class="search-page-button-input" type="search" autocomplete="off" placeholder="{{ translate('Search_for_items...') }}" aria-label="{{ translate('Search_for_items...') }}" name="product_name" value="{{ is_string(request('product_name')) ? request('product_name') : '' }}">
                <button type="submit" class="search-page-button" aria-label="{{ translate('search') }}"><x-lk.icon name="arrow-end" directional /></button>
            </div>
        @endif
        @includeWhen(!empty($sortBySection), 'web-views.products.partials._filter-product-sort')
        @includeWhen(!empty($mayChangeColumns), 'web-views.products.partials._columns-choice')
        <button type="button" class="filter-show-btn" data-lk-open="lk-filter" aria-haspopup="dialog"><x-lk.icon name="sliders" /><span>{{ translate('filter') }}</span><b class="lk-list-top__chosen" data-lk-chosen hidden></b></button>
    </div>
    @includeWhen(!empty($showProductsFilter), 'web-views.products.partials._filter-product-filter')
</div>
