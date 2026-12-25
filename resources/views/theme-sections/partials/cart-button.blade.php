{{-- Adds one product through the storefront's own cart flow; a product that needs a choice opens the quick view instead.
     The button carries what is asked for itself: a list stands inside the form of its filters, and a form inside a form is dropped by the browser. --}}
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
    <button type="button" class="ml-cart-btn product-add-to-cart-button"
            data-product-id="{{ $product->id }}" data-quantity="{{ max(1, (int) $product->minimum_order_qty) }}">
        <i class="fi fi-rr-shopping-cart"></i>
        {{ translate('add_to_cart') }}
    </button>
@endif
