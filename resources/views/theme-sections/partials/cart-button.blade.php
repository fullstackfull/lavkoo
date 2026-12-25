{{-- Adds one product through the storefront's own cart flow; a product that needs a choice opens the quick view instead. --}}
@php
    $soldOut = $product->product_type === 'physical' && $product->current_stock <= 0;
    $needsChoice = count(json_decode($product->colors ?? '[]') ?: []) > 0 || count(json_decode($product->choice_options ?? '[]') ?: []) > 0;
@endphp
@if ($soldOut)
    <button type="button" class="ml-cart-btn" disabled>{{ translate('out_of_stock') }}</button>
@elseif ($needsChoice)
    <button type="button" class="ml-cart-btn action-product-quick-view" data-product-id="{{ $product->id }}">
        {{ translate('choose_options') }}
    </button>
@else
    <form class="addToCartDynamicForm d-none">
        @csrf
        <input type="hidden" name="id" value="{{ $product->id }}">
        <input type="hidden" name="quantity" value="{{ max(1, (int) $product->minimum_order_qty) }}">
    </form>
    <button type="button" class="ml-cart-btn product-add-to-cart-button">
        <i class="fi fi-rr-shopping-cart"></i>
        {{ translate('add_to_cart') }}
    </button>
@endif
