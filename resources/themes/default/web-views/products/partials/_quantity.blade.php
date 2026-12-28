{{-- How many, with what the basket reads beside it: which kind, and the line of it that is there already. --}}
<x-lk.stepper :label="translate('qty')" class="lk-many">
    <button type="button" class="btn-number" data-type="minus" data-field="quantity" disabled aria-label="{{ translate('one_less') }}"><x-lk.icon name="minus" /></button>
    <input type="text" inputmode="numeric" name="quantity" class="input-number product-details-cart-qty" value="{{ $initialProductConfig['quantity'] ?? 1 }}" aria-label="{{ translate('qty') }}"
        data-producttype="{{ $product->product_type }}" min="{{ $product->minimum_order_qty ?? 1 }}" max="{{ $product['product_type'] == 'physical' ? $product->current_stock : 100 }}">
    <button type="button" class="btn-number" data-type="plus" data-field="quantity" data-producttype="{{ $product->product_type }}" aria-label="{{ translate('one_more') }}"><x-lk.icon name="plus" /></button>
</x-lk.stepper>
<input type="hidden" class="product-generated-variation-code" name="product_variation_code" data-product-id="{{ $product['id'] }}">
<input type="hidden" class="product-exist-in-cart-list" name="key" value="">
