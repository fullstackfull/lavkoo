<form action="{{ route('admin.pos.index') }}" method="GET">
    <div class="offcanvas offcanvas-end k-asks" tabindex="-1" id="offcanvasPosFilter" aria-labelledby="offcanvasPosFilterLabel">
        <div class="offcanvas-header">
            <h2 id="offcanvasPosFilterLabel">{{ translate('Filter') }}</h2>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>
        <div class="offcanvas-body">
            <input type="hidden" name="product_type" value="{{ requestString('product_type') }}">
            @include('admin-views.partials._product-filters-sections', [
                'filterSection' => ['sorting', 'brand', 'category'],
                'productBrands' => $productBrands,
                'productCategories' => $productCategories,
            ])
        </div>
        <div class="offcanvas-footer k-asks__foot">
            <button type="submit" class="k-btn k-btn--primary">{{ translate('Apply') }}</button>
            <a class="k-btn k-btn--secondary" href="{{ route('admin.pos.index') }}">{{ translate('Clear_Filter') }}</a>
        </div>
    </div>
</form>
