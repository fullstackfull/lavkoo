<form action="{{ route('vendor.pos.index') }}" method="GET">
    <div class="offcanvas-sidebar k-sheet k-asks" id="offcanvasPosFilter">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content" role="dialog" aria-modal="true" aria-labelledby="offcanvasPosFilterLabel">
            <header class="offcanvas-header">
                <h2 id="offcanvasPosFilterLabel">{{ translate('what_do_you_look_for_on_the_shelf') }}</h2>
                <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
            </header>
            <div class="offcanvas-body">
                <input type="hidden" name="product_type" value="{{ requestString('product_type') }}">
                @include('vendor-views.partials._product-filters-sections', [
                    'filterSection' => ['sorting', 'brand', 'category'],
                    'productBrands' => $productBrands,
                    'productCategories' => $productCategories,
                ])
            </div>
            <footer class="offcanvas-footer k-asks__foot">
                <a class="k-btn k-btn--secondary" href="{{ route('vendor.pos.index') }}">{{ translate('clear_all') }}</a>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('show_them') }}</button>
            </footer>
        </div>
    </div>
</form>
