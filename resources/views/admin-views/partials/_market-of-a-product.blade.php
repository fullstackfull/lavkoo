{{-- The market a product is sold in, by flag and name, so that products of one name can be told apart; nothing while products have no market. Pass $product. --}}
@php
    use App\Services\Catalog\ProductCodeScope;
    use App\Services\Storefront\StorefrontChoice;

    $codeScope = app(ProductCodeScope::class);
    $market = $codeScope->enabled() ? $codeScope->countryOfProduct(product: $product) : null;
@endphp
@if ($market)<span class="k-lands" data-market="{{ $market }}"><span><x-k.flag :market="$market" :size="16" />{{ StorefrontChoice::nameOf(country: $market) }}</span></span>@endif
