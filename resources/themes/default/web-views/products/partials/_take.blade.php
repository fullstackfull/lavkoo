{{-- The two buttons, or the one that tells when it is back, and beside them the reason in words where the basket refuses. `form` is the form they send. --}}
<div class="product-add-and-buy-section lk-take {{ $firstVariationQuantity <= 0 ? '' : 'd-flex' }}" @if ($firstVariationQuantity <= 0) style="display: none;" @endif>
    @if ($isShut)
        <x-lk.button kind="main" icon="cart" disabled>{{ translate('add_to_cart') }}</x-lk.button>
        <x-lk.button disabled>{{ translate('buy_now') }}</x-lk.button>
    @else
        <button type="button" class="lk-btn is-main product-add-to-cart-button" data-form="{{ $form }}" data-update="{{ translate('update_cart') }}" data-add="{{ translate('add_to_cart') }}"><x-lk.icon name="cart" /><span data-lk-word>{{ $initialProductConfig['first_variant_in_cart'] ? translate('update_cart') : translate('add_to_cart') }}</span></button>
        <button type="button" class="lk-btn is-quiet product-buy-now-button" data-form="{{ $form }}" data-auth="{{ getWebConfig(name: 'guest_checkout') == 1 || Auth::guard('customer')->check() ? 'true' : 'false' }}" data-route="{{ route('shop-cart') }}">{{ translate('buy_now') }}</button>
    @endif
</div>
@if (($product['product_type'] == 'physical'))
    <div class="product-restock-request-section lk-take collapse" @if ($firstVariationQuantity <= 0) style="display: block;" @endif>
        <button type="button" class="lk-btn is-main is-wide request-restock-btn product-restock-request-button" data-auth="{{ auth('customer')->check() }}" data-form="{{ $form }}" data-default="{{ translate('Request_Restock') }}" data-requested="{{ translate('Request_Sent') }}"><x-lk.icon name="bell" /><span data-lk-word>{{ translate('Request_Restock') }}</span></button>
    </div>
@endif
<p class="lk-take__refused" role="alert" data-lk-refused hidden></p>
