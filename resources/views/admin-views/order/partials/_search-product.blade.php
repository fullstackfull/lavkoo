@php
    use App\Services\Catalog\ProductCodeScope;
@endphp
@forelse ($products as $product)
    <div class="select-order-edit-product-item {{ $product->product_type == 'digital' ? 'disabled' : '' }}" role="button" tabindex="{{ $product->product_type == 'digital' ? -1 : 0 }}" data-product-id="{{ $product['id'] }}" data-order-id="{{ $orderId }}">
        <img src="{{ getStorageImages(path:$product->thumbnail_full_url , type: 'backend-basic') }}" alt="" width="56" height="56" loading="lazy">
        <span>
            <b class="product-name" dir="auto">{{ $product['name'] }}{{ app(ProductCodeScope::class)->countryTag(product: $product) }}</b>
            <small>
                <span dir="auto">{{ isset($product->category) ? $product->category->name : translate('category_not_found') }}</span>
                @if($product?->product_type !== 'digital')<span dir="auto">{{ isset($product->brand) ? $product?->brand?->name : translate('brands_not_found') }}</span>@endif
                <span dir="auto">{{ isset($product->seller) ? (($product->added_by === 'admin') ? getInHouseShopConfig(key: 'name') : $product->seller->shop->name) : translate('shop_not_found') }}</span>
            </small>
        </span>
        <span class="k-order__cost">
            <b class="k-num">{{ orderMoney(order: $order, amount: $product->unit_price-(getProductDiscount(product: $product, price: $product->unit_price))) }}</b>
            @if($product->discount > 0)<small><del class="k-num">{{ orderMoney(order: $order, amount: $product->unit_price) }}</del></small>@endif
            <small>@if($product->product_type == 'digital'){{ translate('Unable_to_add') }}@endif @if($product->product_type != 'digital'){{ translate('Stock') }}: <span class="k-num">{{ $product->current_stock }}</span>@endif</small>
        </span>
    </div>
@empty
    <p class="k-order__nobody">{{ translate('no_product_found')}}</p>
@endforelse
