{{-- One product with its own way into the basket: straight in, or through its choices where it has some. --}}
@php
    $__price = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string');
    $__soldOut = $product->product_type === 'physical' && $product->current_stock <= 0;
    $__needsChoice = count(json_decode($product->colors ?? '[]') ?: []) > 0
        || count(json_decode($product->choice_options ?? '[]') ?: []) > 0;
@endphp
<article class="bt-item product-cart-option-container">
    <a class="bt-item__thumb lk-arch" href="{{ route('product', $product->slug) }}" tabindex="-1" aria-hidden="true">
        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'product') }}" alt="{{ $product->name }}" width="180" height="225" loading="lazy">
    </a>
    @if ($__soldOut)
        <span class="bt-item__gone">{{ translate('out_of_stock') }}</span>
    @elseif ($__needsChoice)
        <button type="button" class="lk-btn is-round bt-item__add action-product-quick-view" data-product-id="{{ $product->id }}" aria-label="{{ translate('choose_options') }}" data-lk-tip="{{ translate('choose_options') }}"><x-lk.icon name="plus" /></button>
    @else
        <form class="addToCartDynamicForm" hidden>
            @csrf
            <input type="hidden" name="id" value="{{ $product->id }}">
            <input type="hidden" name="quantity" value="{{ max(1, (int) $product->minimum_order_qty) }}">
        </form>
        <button type="button" class="lk-btn is-round bt-item__add product-add-to-cart-button" aria-label="{{ translate('add_to_cart') }}" data-lk-tip="{{ translate('add_to_cart') }}"><x-lk.icon name="cart" /></button>
    @endif
    @if ($product->brand?->name)
        <span class="bt-item__brand"><bdi>{{ $product->brand->name }}</bdi></span>
    @endif
    <a class="bt-item__name" dir="auto" href="{{ route('product', $product->slug) }}">{{ $product->name }}</a>
    <span class="bt-item__price"><bdi>{{ $__price }}</bdi></span>
</article>
