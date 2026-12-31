{{-- Products like this one, small and right under what one buys. --}}
<section class="lk-low" @include('system-partials._counted-part', ['part' => 'similar-products']) aria-labelledby="lk-low-title">
    <header class="lk-row-head">
        <h3 id="lk-low-title">{{ translate('similar_products') }}</h3>
        @if (!empty($product?->category?->slug))
            <a href="{{ route('category-products', ['slug' => $product->category->slug]) }}">{{ translate('view_all') }}</a>
        @endif
    </header>
    <div class="lk-low__rail" tabindex="0" role="group" aria-labelledby="lk-low-title">
        @foreach ($products as $relatedProduct)
            @include('web-views.products.partials._low-card', ['product' => $relatedProduct])
        @endforeach
    </div>
</section>
