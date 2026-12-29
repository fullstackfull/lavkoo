<form action="{{ route('vendor.products.list', ['type' => request('type')]) }}" method="GET">
    @if (request()->filled('stands'))
        <input type="hidden" name="stands" value="{{ requestString('stands') }}">
    @endif
    <div class="offcanvas-sidebar k-asks" id="offcanvasProductFilter">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content" role="dialog" aria-modal="true" aria-labelledby="offcanvasProductFilterLabel">
            <div class="offcanvas-header">
                <h3 id="offcanvasProductFilterLabel">{{ translate('which_products_do_you_want') }}</h3>
                <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
            </div>
            @php
                $filterSections = ['sorting', 'product_type', 'product_status', 'brand', 'category'];
                if (in_array(request('type', ''), ['new-request','denied'])) {
                    $filterSections = ['sorting', 'product_type', 'brand', 'category'];
                }
            @endphp
            <div class="offcanvas-body">
                @include("vendor-views.partials._product-filters-sections", [
                    'filterSection' => $filterSections,
                    'productBrands' => $brands,
                    'productCategories' => $categories
                ])
            </div>
            <div class="offcanvas-footer k-asks__foot">
                <a class="k-btn k-btn--secondary" href="{{ route('vendor.products.list', ['type' => request('type')]) }}">{{ translate('clear_all') }}</a>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('show_them') }}</button>
            </div>
        </div>
    </div>
</form>
