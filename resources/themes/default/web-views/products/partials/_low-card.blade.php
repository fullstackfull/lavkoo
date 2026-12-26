{{-- One product low and wide, with its own way into the basket: straight in, or through its choices where it has some. --}}
@php
    $__price = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string');
    $__soldOut = $product->product_type === 'physical' && $product->current_stock <= 0;
    $__needsChoice = count(json_decode($product->colors ?? '[]') ?: []) > 0
        || count(json_decode($product->choice_options ?? '[]') ?: []) > 0;
@endphp
<article class="bt-item product-cart-option-container">
    <a class="bt-item__thumb" href="{{ route('product', $product->slug) }}">
        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'product') }}"
             alt="{{ $product->name }}" loading="lazy">
    </a>
    <div class="bt-item__body">
        @if ($product->brand?->name)
            <span class="bt-item__brand">{{ $product->brand->name }}</span>
        @endif
        <a class="bt-item__name" href="{{ route('product', $product->slug) }}">{{ $product->name }}</a>
        <span class="bt-item__price">{{ $__price }}</span>
    </div>

    @if ($__soldOut)
        <span class="bt-item__add is-disabled" aria-hidden="true"><i class="fi fi-rr-cross-small"></i></span>
    @elseif ($__needsChoice)
        <button type="button" class="bt-item__add action-product-quick-view"
                data-product-id="{{ $product->id }}"
                aria-label="{{ translate('choose_options') }}" title="{{ translate('choose_options') }}">
            <i class="fi fi-rr-shopping-bag-add"></i>
        </button>
    @else
        <form class="addToCartDynamicForm d-none">
            @csrf
            <input type="hidden" name="id" value="{{ $product->id }}">
            <input type="hidden" name="quantity" value="{{ max(1, (int) $product->minimum_order_qty) }}">
        </form>
        <button type="button" class="bt-item__add product-add-to-cart-button"
                aria-label="{{ translate('add_to_cart') }}" title="{{ translate('add_to_cart') }}">
            <i class="fi fi-rr-shopping-bag-add"></i>
        </button>
    @endif
</article>
