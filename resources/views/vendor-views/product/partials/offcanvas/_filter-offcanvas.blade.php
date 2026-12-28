<form action="{{ route('vendor.products.list', ['type' => request('type')]) }}" method="GET">
    @if (request()->filled('stands'))
        <input type="hidden" name="stands" value="{{ requestString('stands') }}">
    @endif
    <div class="offcanvas-sidebar k-asks" id="offcanvasProductFilter">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content" role="dialog" aria-modal="true" aria-labelledby="offcanvasProductFilterLabel">
            <div class="offcanvas-header">
                <h3 id="offcanvasProductFilterLabel">{{ translate('Filter') }}</h3>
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
                <button type="submit" class="k-btn k-btn--primary">{{ translate('Apply') }}</button>
                <a class="k-btn k-btn--secondary" href="{{ route('vendor.products.list', ['type' => request('type')]) }}">{{ translate('Clear_Filter') }}</a>
            </div>
        </div>
    </div>
</form>
