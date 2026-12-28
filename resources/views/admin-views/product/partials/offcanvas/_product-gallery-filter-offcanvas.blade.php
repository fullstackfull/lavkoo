<form action="{{ route('admin.products.product-gallery') }}" method="GET">
    @if (requestString('searchValue') !== '')<input type="hidden" name="searchValue" value="{{ requestString('searchValue') }}">@endif
    <div class="offcanvas offcanvas-end k-asks" tabindex="-1" id="offcanvasProductGalleryFilter" aria-labelledby="offcanvasProductGalleryFilterLabel">
        <div class="offcanvas-header">
            <h3 id="offcanvasProductGalleryFilterLabel">{{ translate('Filter') }}</h3>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>
        <div class="offcanvas-body">
            @include("admin-views.partials._product-filters-sections", [
                'filterSection' => ['product_type', 'store', 'brand', 'category'],
                'productBrands' => $productBrands,
                'productCategories' => $productCategories,
                'productStores' => $productStores,
            ])
        </div>
        <div class="offcanvas-footer k-asks__foot">
            <a class="k-btn k-btn--secondary" href="{{ route('admin.products.product-gallery') }}">{{ translate('Clear_Filter') }}</a>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('Apply') }}</button>
        </div>
    </div>
</form>
