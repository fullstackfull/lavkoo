@php
    $compared = $picked->take(4)->loadMissing(['category:id,name', 'reviews']);
    $facts = array_filter([
        'price' => static fn ($product): string => webCurrencyConverter(amount: getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'value')),
        'brand' => $s['show_brand'] ? static fn ($product): string => $product->brand->name ?? '—' : null,
        'category' => $s['show_category'] ? static fn ($product): string => $product->category->name ?? '—' : null,
        'rating' => $s['show_rating'] ? static fn ($product): string => count($product->reviews) > 0 ? getOverallRating($product->reviews)[0] . ' / 5 (' . count($product->reviews) . ')' : translate('no_ratings_yet') : null,
        'availability' => $s['show_stock'] ? static fn ($product): string => translate($product->product_type === 'physical' && $product->current_stock <= 0 ? 'out_of_stock' : 'in_stock') : null,
    ]);
@endphp
@include('theme-sections.partials.heading')
<div class="lk-compare ml-reveal" tabindex="0" role="region" aria-label="{{ $s['title'] ?: translate('compare_products') }}">
    <table>
        <thead><tr>
            <td></td>
            @foreach ($compared as $product)
                <th scope="col">@include('theme-sections.partials.product-card', ['product' => $product, 'addToCart' => (bool) $s['add_to_cart'], 'wishlisted' => $__wishlisted])</th>
            @endforeach
        </tr></thead>
        <tbody>
            @foreach ($facts as $fact => $of)
                <tr><th scope="row">{{ translate($fact) }}</th>@foreach ($compared as $product)<td>{{ $of($product) }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>
</div>
