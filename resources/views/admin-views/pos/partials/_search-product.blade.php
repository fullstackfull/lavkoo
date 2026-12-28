{{-- What the search of the till answers. --}}
@php
    use App\Services\Catalog\ProductCodeScope;
    use App\Services\Storefront\StorefrontChoice;
@endphp
@forelse ($products as $product)
    @include('partials.till._found', [
        'soldIn' => app(ProductCodeScope::class)->countryTag(product: $product) === '' ? null : StorefrontChoice::nameOf(country: $product['storefront_country']),
        'soldBy' => $product->added_by == 'seller' ? ($product->seller?->shop?->name ?? translate('shop_not_found')) : getInHouseShopConfig(key: 'name'),
    ])
@empty
    <p class="k-found__none">{{ translate('No_Product_Found') }}</p>
@endforelse
