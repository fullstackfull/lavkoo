{{-- What the search of the till answers: the good, its code and whose it is. The code is on the row, so a scanned one that is exactly this opens its window. --}}
@php
    use App\Services\Catalog\ProductCodeScope;
    use App\Services\Storefront\StorefrontChoice;
@endphp
@forelse ($products as $product)
    @php $soldIn = app(ProductCodeScope::class)->countryTag(product: $product) === '' ? null : StorefrontChoice::nameOf(country: $product['storefront_country']); @endphp
    <button type="button" class="k-found select-product-item action-select-search-product" data-id="{{ $product['id'] }}" data-code="{{ $product->code }}">
        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="46" height="54" loading="lazy">
        <span class="k-found__said">
            <b class="product-name" dir="auto">{{ $product['name'] }}</b>
            <span>
                @if ($soldIn)<i title="{{ $soldIn }}"><x-k.flag :market="$product['storefront_country']" size="16" /><span class="visually-hidden">{{ $soldIn }}</span></i>@endif
                <bdi class="k-found__code">{{ $product->code ?? translate('sku_not_found') }}</bdi>
                @if ($product?->brand)<bdi>{{ $product->brand->name }}</bdi>@endif
                @if ($product->category)<bdi>{{ $product->category->name }}</bdi>@endif
                <bdi class="k-found__shop">{{ $product->added_by == 'seller' ? ($product->seller?->shop?->name ?? translate('shop_not_found')) : getInHouseShopConfig(key: 'name') }}</bdi>
            </span>
        </span>
    </button>
@empty
    <p class="k-found__none">{{ translate('No_Product_Found') }}</p>
@endforelse
