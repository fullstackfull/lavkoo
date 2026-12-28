<form action="{{ route('vendor.products.product-gallery') }}" method="GET">
    @if (requestString('searchValue') !== '')<input type="hidden" name="searchValue" value="{{ requestString('searchValue') }}">@endif
    <div class="offcanvas-sidebar k-asks" id="offcanvasProductGalleryFilter">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content" role="dialog" aria-modal="true" aria-labelledby="offcanvasProductGalleryFilterLabel">
            <div class="offcanvas-header">
                <h3 id="offcanvasProductGalleryFilterLabel">{{ translate('which_products_do_you_want') }}</h3>
                <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
            </div>
            <div class="offcanvas-body">
                @include("vendor-views.partials._product-filters-sections", [
                    'filterSection' => ['sorting', 'product_type', 'store', 'brand', 'category'],
                    'productBrands' => $brands,
                    'productCategories' => $categories,
                ])
            </div>
            <div class="offcanvas-footer k-asks__foot">
                <a class="k-btn k-btn--secondary" href="{{ route('vendor.products.product-gallery') }}">{{ translate('clear_all') }}</a>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('show_them') }}</button>
            </div>
        </div>
    </div>
</form>
