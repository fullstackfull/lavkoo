{{-- Adds one product through the storefront's own cart flow; a product that needs a choice opens the quick view instead.
     The button carries what is asked for itself: a list stands inside the form of its filters, and a form inside a form is dropped by the browser.
     Its words are always there; the card of the signature shows only the sign and tells the words to a pointer and to a reader. --}}
@inject('__card', 'App\Services\Theme\ProductCard')
@php
    $soldOut = $__card::isSoldOut(product: $product);
    $tellsWhenBack = $soldOut && $__card->choice(component: 'sold_out') === 'tell_me';
    $needsChoice = count(json_decode($product->colors ?? '[]') ?: []) > 0 || count(json_decode($product->choice_options ?? '[]') ?: []) > 0;
    $says = match (true) {
        $tellsWhenBack => translate('Request_Restock'),
        $soldOut => translate('out_of_stock'),
        $needsChoice => translate('choose_options'),
        default => translate('add_to_cart'),
    };
@endphp
@if ($tellsWhenBack && $needsChoice)
    <button type="button" class="ml-cart-btn lk-tell-me action-product-quick-view" data-product-id="{{ $product->id }}" data-lk-tip="{{ $says }}"><x-lk.icon name="bell" /><span class="ml-cart-btn__word">{{ $says }}</span></button>
@elseif ($tellsWhenBack)
    <button type="button" class="ml-cart-btn lk-tell-me" data-restock-of="{{ $product->id }}" data-auth="{{ auth('customer')->check() ? 1 : 0 }}" data-requested="{{ translate('Request_Sent') }}" data-lk-tip="{{ $says }}"><x-lk.icon name="bell" /><span class="ml-cart-btn__word">{{ $says }}</span></button>
@elseif ($soldOut)
    <button type="button" class="ml-cart-btn" disabled><span class="ml-cart-btn__word">{{ $says }}</span></button>
@elseif ($needsChoice)
    <button type="button" class="ml-cart-btn action-product-quick-view" data-product-id="{{ $product->id }}" data-lk-tip="{{ $says }}"><x-lk.icon name="sliders" /><span class="ml-cart-btn__word">{{ $says }}</span></button>
@else
    <button type="button" class="ml-cart-btn product-add-to-cart-button"
            data-product-id="{{ $product->id }}" data-quantity="{{ max(1, (int) $product->minimum_order_qty) }}" data-lk-tip="{{ $says }}"><x-lk.icon name="plus" /><span class="ml-cart-btn__word">{{ $says }}</span></button>
@endif
