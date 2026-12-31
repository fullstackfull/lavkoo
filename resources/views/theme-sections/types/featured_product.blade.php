{{-- One product as the subject of a page of a magazine: its photograph large in the niche, its words and its price across from it. --}}
@php
    $product = $picked->first();
    $price = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'value');
    $rating = getOverallRating($product->reviews);
@endphp
<div class="lk-one {{ $s['media_side'] === 'end' ? 'is-reversed' : '' }} ml-reveal">
    <a class="lk-one__media" href="{{ route('product', $product->slug) }}" tabindex="-1" aria-hidden="true">
        <span class="lk-arch"><img {{ sizedPicture(getStorageImages(path: $product->thumbnail_full_url, type: 'product'), sizes: 'auto, (max-width: 767.98px) 100vw, 640px') }} alt="" width="640" height="720" loading="lazy" decoding="async"></span>
    </a>
    <div class="lk-one__words product-cart-option-container">
        @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
        @if ($s['show_brand'] && $product->brand?->name)<span class="ml-brandline">{{ $product->brand->name }}</span>@endif
        <h2><a href="{{ route('product', $product->slug) }}">{{ $product->name }}</a></h2>
        @if ($s['show_rating'] && $rating[0] > 0)<x-lk.stars :value="$rating[0]" :count="count($product->reviews)" />@endif
        @if (!empty($s['text']))<p>{{ $s['text'] }}</p>@endif
        <x-lk.price class="ml-price" :now="getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string')" :before="$product->unit_price - $price > 0 ? webCurrencyConverter(amount: $product->unit_price) : null" />
        <div class="lk-one__actions">
            @if ($s['add_to_cart'])
                @include('theme-sections.partials.cart-button', ['product' => $product])
            @endif
            <a class="lk-btn is-quiet" href="{{ route('product', $product->slug) }}">{{ translate('view_details') }}</a>
        </div>
    </div>
</div>
