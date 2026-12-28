{{-- What the search of the add window finds. The scripts read .product-id of the touched one. --}}
@php
    use App\Services\Catalog\ProductCodeScope;
@endphp
@forelse ($products as $product)
    <div class="select-clearance-product-item select-product-item" data-id="{{ $product['id'] }}">
        <img src="{{ getStorageImages(path:$product->thumbnail_full_url , type: 'backend-basic') }}" alt="" loading="lazy">
        <div class="media-body">
            <span class="product-id" hidden>{{$product['id']}}</span>
            <b class="product-name" dir="auto">{{ $product['name'] }}{{ app(ProductCodeScope::class)->countryTag(product: $product) }}</b>
            <span class="k-offered__said">
                <span class="k-num">{{ withinTheMarketOfProduct(
                    product: $product,
                    callback: fn () => webCurrencyConverter(amount: $product->unit_price - getProductDiscount(product: $product, price: $product->unit_price)),
                ) }}</span>
                @if($product->discount > 0)
                    <del class="k-num">{{ withinTheMarketOfProduct(product: $product, callback: fn () => webCurrencyConverter(amount: $product->unit_price)) }}</del>
                @endif
                @if($product->product_type != 'digital')
                    <span>{{ translate('left_in_stock') }}: <span class="k-num">{{ $product->current_stock }}</span></span>
                @endif
                <span>{{ isset($product->category) ? $product->category->name : translate('category_not_found') }}</span>
                @if($product?->product_type !== 'digital')
                    <span>{{ isset($product->brand) ? $product?->brand?->name : translate('brands_not_found') }}</span>
                @endif
                @if ($product->added_by !== 'admin')
                    <span dir="auto">{{ $product->seller?->shop?->name ?? translate('shop_not_found') }}</span>
                @endif
            </span>
        </div>
    </div>
@empty
    <x-k.empty scene="search_none" :title="translate('no_product_found')" />
@endforelse
