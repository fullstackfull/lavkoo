@if (isset($product))
@php($overallRating = getOverallRating($product?->reviews))
<article class="lk-low-one get-view-by-onclick" data-link="{{ route('product', $product->slug) }}">
    <span class="lk-arch"><img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'product') }}" alt="" width="180" height="225" loading="lazy"></span>
    @if ($product->discount > 0)
        <span class="lk-low-one__off"><bdi dir="ltr">
            @if ($product->discount_type == 'percent')
                -{{ round($product->discount, (!empty($decimalPointSettings) ? $decimalPointSettings : 0)) }}%
            @elseif ($product->discount_type =='flat')
                -{{ webCurrencyConverter(amount: $product->discount) }}
            @endif
        </bdi></span>
    @endif
    <h3 class="lk-low-one__name" dir="auto"><a href="{{ route('product', $product->slug) }}">{{ $product['name'] }}</a></h3>
    @if ($overallRating[0] != 0)
        <x-lk.stars :value="$overallRating[0]" :count="count($product->reviews)" />
    @endif
    <p class="lk-low-one__price">
        <bdi>{{ webCurrencyConverter(amount: $product->unit_price - getProductDiscount(product: $product, price: $product->unit_price)) }}</bdi>
        @if ($product->discount > 0)
            <del>{{ webCurrencyConverter(amount: $product->unit_price) }}</del>
        @endif
    </p>
</article>
@endif
