{{-- One answer of the search of the till: the good and its code; at the platform's counter also its market ($soldIn) and whose it is ($soldBy). The code is on the row, so a scanned one that is exactly this opens its window. --}}
<button type="button" class="k-found select-product-item action-select-search-product" data-id="{{ $product['id'] }}" data-code="{{ $product->code }}">
    <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="46" height="54" loading="lazy">
    <span class="k-found__said">
        <b class="product-name" dir="auto">{{ $product->nameForItsReader() }}</b>
        <span>
            @if ($soldIn)<i title="{{ $soldIn }}"><x-k.flag :market="$product['storefront_country']" size="16" /><span class="visually-hidden">{{ $soldIn }}</span></i>@endif
            <bdi class="k-found__code">{{ $product->code ?? translate('sku_not_found') }}</bdi>
            @if ($product?->brand)<bdi>{{ $product->brand->default_name }}</bdi>@endif
            @if ($product->category)<bdi>{{ $product->category->default_name }}</bdi>@endif
            @if ($soldBy ?? null)<bdi class="k-found__shop">{{ $soldBy }}</bdi>@endif
        </span>
    </span>
</button>
