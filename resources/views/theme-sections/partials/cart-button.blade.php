{{-- Adds one product through the storefront's own cart flow; a product that needs a choice opens the quick view instead.
     The button carries what is asked for itself: a list stands inside the form of its filters, and a form inside a form is dropped by the browser. --}}
@inject('__card', 'App\Services\Theme\ProductCard')
@php
    $soldOut = $__card::isSoldOut(product: $product);
    $tellsWhenBack = $soldOut && $__card->choice(component: 'sold_out') === 'tell_me';
    $needsChoice = count(json_decode($product->colors ?? '[]') ?: []) > 0 || count(json_decode($product->choice_options ?? '[]') ?: []) > 0;
@endphp
@if ($tellsWhenBack && $needsChoice)
    <button type="button" class="ml-cart-btn lk-tell-me action-product-quick-view" data-product-id="{{ $product->id }}">{{ translate('Request_Restock') }}</button>
@elseif ($tellsWhenBack)
    <button type="button" class="ml-cart-btn lk-tell-me" data-restock-of="{{ $product->id }}" data-auth="{{ auth('customer')->check() ? 1 : 0 }}" data-requested="{{ translate('Request_Sent') }}">
        {{ translate('Request_Restock') }}
    </button>
@elseif ($soldOut)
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
