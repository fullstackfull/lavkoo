{{-- A few products and their facts in one table. The names of the facts stay in sight while the products are moved, and what a product does not say is left open. --}}
@php
    $compared = $picked->take(4)->loadMissing(['category:id,name', 'reviews']);
    $isThere = static fn ($product): bool => $product->product_type !== 'physical' || $product->current_stock > 0;
    $facts = array_keys(array_filter(['price' => true, 'brand' => $s['show_brand'], 'category' => $s['show_category'], 'rating' => $s['show_rating'], 'availability' => $s['show_stock']]));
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
            @foreach ($facts as $fact)
                <tr>
                    <th scope="row">{{ translate($fact) }}</th>
                    @foreach ($compared as $product)
                        <td>
                            @switch($fact)
                                @case('price')<x-lk.price :now="webCurrencyConverter(amount: getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'value'))" />@break
                                @case('brand'){{ $product->brand->name ?? '' }}@break
                                @case('category'){{ $product->category->name ?? '' }}@break
                                @case('rating')@if (count($product->reviews) > 0)<x-lk.stars :value="getOverallRating($product->reviews)[0]" :count="count($product->reviews)" />@else<span class="is-quiet">{{ translate('no_ratings_yet') }}</span>@endif @break
                                @case('availability')<span class="lk-compare__there {{ $isThere($product) ? 'is-there' : 'is-gone' }}">{{ translate($isThere($product) ? 'in_stock' : 'out_of_stock') }}</span>@break
                            @endswitch
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
