@if (isset($product))
@php
    $overallRating = getOverallRating($product?->reviews);
    $isLowered = getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0;
@endphp
<article class="lk-low-one get-view-by-onclick" data-link="{{ route('product', $product->slug) }}">
    <span class="lk-arch"><img {{ sizedPicture(getStorageImages(path: $product->thumbnail_full_url, type: 'product'), sizes: '180px') }} alt="" width="180" height="225" loading="lazy"></span>
    @if ($isLowered)
        <span class="lk-low-one__off"><bdi dir="ltr">-{{ getProductPriceByType(product: $product, type: 'discount', result: 'string') }}</bdi></span>
    @endif
    <h3 class="lk-low-one__name" dir="auto"><a href="{{ route('product', $product->slug) }}">{{ $product['name'] }}</a></h3>
    @if ($overallRating[0] > 0)
        <span class="ml-stars"><span class="visually-hidden sr-only">{{ translate('rating') }}:</span><x-lk.icon name="star" size="14" /> {{ $overallRating[0] }} <small>({{ count($product->reviews) }})</small></span>
    @endif
    <x-lk.price class="ml-price lk-low-one__price"
        :now="getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string')"
        :before="$isLowered ? webCurrencyConverter(amount: $product->unit_price) : null" />
</article>
@endif
