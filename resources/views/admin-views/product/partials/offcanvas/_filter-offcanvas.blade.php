@php
    // Pick the route + base params that scope this offcanvas to the page
    // it was opened from. The same partial is included by both the
    // standard product list (admin.products.list) and the
    // updated-product-list page, so detect which one we're on so the
    // form's submit and the clear-filter link land back on the same
    // list view. The request_status query param scopes the vendor tab
    // (new / approved / denied) and must survive a clear-filter, so
    // include it in the clear-link URL when present.
    $offcanvasIsUpdatedList = Request::is('admin/products/updated-product-list/*');
    $offcanvasRouteName = $offcanvasIsUpdatedList
        ? 'admin.products.updated-product-list'
        : 'admin.products.list';
    $offcanvasBaseParams = ['type' => request('type')];
    if (request()->filled('request_status')) {
        $offcanvasBaseParams['request_status'] = request('request_status');
    }
@endphp
<form action="{{ route($offcanvasRouteName, $offcanvasBaseParams) }}" method="GET">
    <div class="offcanvas offcanvas-end k-asks" tabindex="-1" id="offcanvasProductFilter" aria-labelledby="offcanvasProductFilterLabel">
        <div class="offcanvas-header">
            <h3 id="offcanvasProductFilterLabel">{{ translate('Filter') }}</h3>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>
        <div class="offcanvas-body">
            @php
                $filterSections = ['sorting', 'product_type', 'product_status', 'brand', 'category'];
                if (request('type') == 'vendor' && (!in_array(request('request_status', ''), [1]))) {
                    $filterSections = ['sorting', 'product_type', 'brand', 'category'];
                }
                if (\App\Services\Storefront\ProductCountry::isTracked()) {
                    $filterSections[] = 'storefront_country';
                }
                if (\App\Services\Fulfillment\ProductSource::isTracked()) {
                    $filterSections[] = 'fulfillment_source';
                }
            @endphp

            @if(request()->has('request_status'))
                <input type="hidden" name="request_status" value="{{ requestString('request_status') }}">
            @endif

            @include("admin-views.partials._product-filters-sections", [
                'filterSection' => $filterSections,
                'productBrands' => $brands,
                'productCategories' => $categories
            ])
        </div>
        <div class="offcanvas-footer k-asks__foot">
            <button type="submit" class="k-btn k-btn--primary">{{ translate('Apply') }}</button>
            <a class="k-btn k-btn--secondary" href="{{ route($offcanvasRouteName, $offcanvasBaseParams) }}">{{ translate('Clear_Filter') }}</a>
        </div>
    </div>
</form>
