@php
    $product = $picked->first();
    $price = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'value');
    $rating = getOverallRating($product->reviews);
@endphp
<div class="lk-one {{ $s['media_side'] === 'end' ? 'is-reversed' : '' }} ml-reveal">
    <a class="lk-one__media" href="{{ route('product', $product->slug) }}" tabindex="-1" aria-hidden="true">
        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'product') }}" alt="" loading="lazy">
    </a>
    <div class="lk-one__words product-cart-option-container">
        @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
        @if ($s['show_brand'] && $product->brand?->name)<span class="ml-brandline">{{ $product->brand->name }}</span>@endif
        <h2><a href="{{ route('product', $product->slug) }}">{{ $product->name }}</a></h2>
        @if ($s['show_rating'] && $rating[0] > 0)<span class="lk-one__rating" aria-label="{{ $rating[0] }} / 5"><i class="fa fa-star"></i> {{ $rating[0] }}</span>@endif
        @if (!empty($s['text']))<p>{{ $s['text'] }}</p>@endif
        <div class="ml-price">
            <b>{{ webCurrencyConverter(amount: $price) }}</b>
            @if ($product->unit_price - $price > 0)<del>{{ webCurrencyConverter(amount: $product->unit_price) }}</del>@endif
        </div>
        <div class="lk-one__actions">
            @if ($s['add_to_cart'])
                @include('theme-sections.partials.cart-button', ['product' => $product])
            @endif
            <a class="ml-btn" href="{{ route('product', $product->slug) }}">{{ translate('view_details') }}</a>
        </div>
    </div>
</div>
