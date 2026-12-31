{{-- A list of products with its tools above it and what narrows it beside it. Expects $products, $productCategories, $productBrands, $publishingHouses, $authors, $data and $dataFrom; for one shop also $shopSlug; and $filterChoices, what App\Services\Catalogue\ProductFilterChoices found in it, where the shop offers more to narrow by.
     The address says everything that is chosen: areas/browse.js changes the address and reads the page from it. --}}
<div class="lk-list" data-lk-list data-lk-list-failed="{{ translate('something_went_wrong') }}">
    <aside class="lk-list__side" id="SearchParameters">
        <dialog class="lk-window lk-list__sheet" id="lk-filter" aria-labelledby="lk-filter-title">
            <div class="lk-window__head">
                <h2 class="lk-window__title" id="lk-filter-title">{{ translate('Filter_By') }}</h2>
                <button type="button" class="lk-window__shut" data-lk-shut aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
            </div>
            <div class="lk-window__body lk-narrow">
                @include('web-views.products.partials._filter-product-type')
                @includeWhen(!empty($filterChoices), 'web-views.products.partials._filter-what-stands-here')
                @include('web-views.products.partials._filter-product-categories')
                @include('web-views.products.partials._filter-product-price')
                @include('web-views.products.partials._filter-product-brands')
                @includeWhen(!empty($filterChoices), 'web-views.products.partials._filter-shades-and-options')
                @include('web-views.products.partials._filter-publishing-houses', ['productPublishingHouses' => $publishingHouses])
                @include('web-views.products.partials._filter-product-authors', ['productAuthors' => $authors])
            </div>
            <div class="lk-window__foot"><x-lk.button kind="main" wide data-lk-shut>{{ translate('show_the_results') }}: <bdi class="view-page-item-count">{{ number_format($products->total()) }}</bdi></x-lk.button></div>
        </dialog>
    </aside>
    <section class="lk-list__goods" aria-live="polite" aria-label="{{ translate('Products') }}">
        <div id="ajax-products-view">
            @include('web-views.products._ajax-products', ['products' => $products])
        </div>
        <template data-lk-list-bones><x-lk.bones of="card" :count="8" /></template>
    </section>
</div>
