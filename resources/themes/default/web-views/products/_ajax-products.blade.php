@use('Illuminate\Database\Eloquent\Collection', 'EloquentCollection')
@use('App\Services\Storefront\ChosenFilters')
@use('App\Services\Theme\PageCampaign')
@php
    $__filters = app(ChosenFilters::class);
    $__chosen = $__filters->of(request: request());
@endphp
@if ($__chosen !== [])
    <ul class="lk-chosen" aria-label="{{ translate('chosen_filters') }}" data-lk-chosen-count="{{ count($__chosen) }}">
        @foreach ($__chosen as $__one)
            <li><a class="lk-chip" href="{{ $__one['without'] }}" data-lk-go rel="nofollow" aria-label="{{ translate('remove') }}: {{ $__one['says'] }}"><bdi>{{ $__one['says'] }}</bdi><x-lk.icon name="close" /></a></li>
        @endforeach
        @if (count($__chosen) > 1)
            <li><a class="lk-chosen__all" href="{{ $__filters->addressWithoutAny(request: request()) }}" data-lk-go rel="nofollow">{{ translate('clear_all') }}</a></li>
        @endif
    </ul>
@endif
@if(count($products) > 0)
    @php($decimal_point_settings = getWebConfig(name: 'decimal_point_settings'))
    @php($products->getCollection() instanceof EloquentCollection ? $products->getCollection()->loadMissing('brand') : null)
    @php($__arrangement = app(\App\Services\Theme\ShopScreenFrame::class)->arrangementOf(request: request()))
    @php($__tile = PageCampaign::of(arrangement: $__arrangement, part: PageCampaign::TILE))
    @php($__placeOfTheTile = $__tile ? PageCampaign::placeOfTheTile(arrangement: $__arrangement, products: count($products)) : null)
    @foreach($products as $product)
        @includeWhen($loop->index === $__placeOfTheTile, 'web-views.products.partials._campaign-tile', ['tile' => $__tile])
        @if(!empty($product['product_id']))
            @php($product=$product->product)
        @endif

        <div class="product-with-bg">
            @if(!empty($product))
                @include('web-views.partials._filter-single-product',['product'=>$product, 'decimal_point_settings'=>$decimal_point_settings, 'aboveTheFold' => $loop->index < 4])
            @endif
        </div>
    @endforeach
    @includeWhen(count($products) === $__placeOfTheTile, 'web-views.products.partials._campaign-tile', ['tile' => $__tile])

    <div class="lk-list__pages" id="paginator-ajax"><x-lk.pager :pages="$products" /></div>
@else
    @include('web-views.products.partials._nothing-found', ['clear' => $__chosen === [] ? null : $__filters->addressWithoutAny(request: request())])
@endif
