@use('Illuminate\Database\Eloquent\Collection', 'EloquentCollection')
@if(count($products) > 0)
    @php($decimal_point_settings = getWebConfig(name: 'decimal_point_settings'))
    @php($products->getCollection() instanceof EloquentCollection ? $products->getCollection()->loadMissing('brand') : null)
    @php($__arrangement = app(\App\Services\Theme\ShopScreenFrame::class)->arrangementOf(request: request()))
    @php($__tile = \App\Services\Theme\PageCampaign::of(arrangement: $__arrangement, part: \App\Services\Theme\PageCampaign::TILE))
    @php($__placeOfTheTile = $__tile ? \App\Services\Theme\PageCampaign::placeOfTheTile(arrangement: $__arrangement, products: count($products)) : null)
    @foreach($products as $product)
        @includeWhen($loop->index === $__placeOfTheTile, 'web-views.products.partials._campaign-tile', ['tile' => $__tile])
        @if(!empty($product['product_id']))
            @php($product=$product->product)
        @endif

        <div class="col-lg-3 col-md-3 col-sm-4 col-6 p-2 product-with-bg">
            @if(!empty($product))
                @include('web-views.partials._filter-single-product',['product'=>$product, 'decimal_point_settings'=>$decimal_point_settings, 'aboveTheFold' => $loop->index < 4])
            @endif
        </div>
    @endforeach
    @includeWhen(count($products) === $__placeOfTheTile, 'web-views.products.partials._campaign-tile', ['tile' => $__tile])

    <div class="col-12">
        <nav class="d-flex justify-content-between pt-2" aria-label="{{ translate('Page_navigation') }}"
             id="paginator-ajax">
            {!! $products->links() !!}
        </nav>
    </div>
@else
    <div class="d-flex justify-content-center align-items-center w-100 py-5">
        <div>
            <img src="{{ theme_asset(path: 'public/assets/front-end/img/media/product.svg') }}" class="img-fluid" alt="">
            <h6 class="text-muted">{{ translate('no_product_found') }}</h6>
        </div>
    </div>
@endif
