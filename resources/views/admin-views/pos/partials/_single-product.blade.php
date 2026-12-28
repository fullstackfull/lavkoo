{{-- One good in its niche: the photograph stands on the shelf, the price hangs from its edge, and the bottle says how much is left. A press opens its window. --}}
@php
    use App\Services\Catalog\ProductShelf;
    use App\Services\Catalog\ProductCodeScope;
    use App\Services\Storefront\StorefrontChoice;

    $isPhysical = $product->product_type === 'physical';
    $left = max(0, (int) $product->current_stock);
    $limit = $isPhysical ? ProductShelf::limitOf(product: $product) : 1;
    $stands = match (true) { !$isPhysical => 'file', $left <= 0 => 'gone', $left <= $limit => 'low', default => 'full' };
    $isReduced = getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0;
    $soldIn = app(ProductCodeScope::class)->countryTag(product: $product) === '' ? null : StorefrontChoice::nameOf(country: $product['storefront_country']);
@endphp
<button type="button" class="k-ledge is-{{ $stands }} action-select-product" data-id="{{ $product['id'] }}">
    <span class="k-ledge__arch">
        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="160" height="176" loading="lazy">
        @if ($product?->clearanceSale)<em class="k-ledge__note">{{ translate('Clearance_Sale') }}</em>@endif
    </span>
    <b class="k-ledge__taken product-add-count k-num d-none" id="product-added-to-cart-{{ $product['id'] }}"></b>
    <span class="k-ledge__board">
        <span class="k-ledge__price">
            @if ($isReduced)<del class="k-num">{{ productMoney(product: $product, amount: $product['unit_price']) }}</del>@endif
            <strong class="k-num">{{ getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string', price: $product['unit_price'], from: 'panel') }}</strong>
        </span>
    </span>
    <span class="k-ledge__name" dir="auto">{{ $product['name'] }}</span>
    <span class="k-ledge__left">
        @if ($soldIn)<i class="k-ledge__land" title="{{ $soldIn }}"><x-k.flag :market="$product['storefront_country']" size="16" /><span class="visually-hidden">{{ $soldIn }}</span></i>@endif
        @if ($stands === 'gone')
            <i data-k-bottle="drop" data-k-state="gone" aria-hidden="true"></i> {{ translate('out_of_stock') }}
        @elseif ($isPhysical)
            <i data-k-bottle="drop" data-k-state="{{ $stands }}" data-k-level="{{ $stands === 'low' ? .22 : .82 }}" aria-hidden="true"></i> <span class="visually-hidden">{{ translate('Total_stock') }}</span> <span class="k-num">{{ number_format($left) }}</span>
        @else
            <x-k.icon name="file" :size="15" /> {{ translate('sent_as_a_file') }}
        @endif
    </span>
</button>
