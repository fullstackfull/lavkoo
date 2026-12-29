@php
    use App\Services\Catalog\ProductCodeScope;
    use App\Services\Storefront\StorefrontChoice;

    $soldIn = app(ProductCodeScope::class)->countryTag(product: $product) === '' ? null : StorefrontChoice::nameOf(country: $product['storefront_country']);
@endphp
@include('partials.till._ledge')
