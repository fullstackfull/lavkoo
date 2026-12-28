{{-- Chooses one of our products by searching for it. Works without JavaScript too: the id can be typed.
     Expects $id (unique), $name (the field), $label; optional $value, $error. --}}
<div class="k-seeker" data-product-picker data-url="{{ route('admin.sales-channels.products.product-search') }}">
    <x-k.field :label="$label" for="{{ $id }}-search">
        <input class="form-control" type="search" id="{{ $id }}-search" data-product-search autocomplete="off" placeholder="{{ translate('search_our_products') }}">
    </x-k.field>
    <div class="k-seeker__found" data-product-results aria-live="polite"></div>
    <x-k.field :label="translate('product_id')" for="{{ $id }}" :error="$error ?? null">
        <input class="form-control" type="number" min="1" id="{{ $id }}" name="{{ $name }}" data-product-id value="{{ $value ?? '' }}">
    </x-k.field>
</div>
