{{-- What a rule turned one product from, or into, in words: seen in the shop or not, and what is taken off its price. --}}
@php
    $values = $values ?? [];
    $said = [];
    if (array_key_exists('status', $values)) {
        $said[] = translate((int) $values['status'] === 1 ? 'is_offered' : 'is_hidden');
    }
    if (array_key_exists('discount', $values)) {
        $isShare = ($values['discount_type'] ?? '') === 'percent';
        $said[] = (float) $values['discount'] <= 0
            ? translate('without_a_discount')
            : translate('discount') . ' ' . ($isShare ? (float) $values['discount'] . '%' : ($product ? productMoney(product: $product, amount: $values['discount']) : (string) (float) $values['discount']));
    }
    if (isset($values['price_after_discount']) && $product) {
        $said[] = translate('price') . ' ' . productMoney(product: $product, amount: $values['price_after_discount']);
    }
@endphp
@foreach ($said as $one)<span class="k-turned__word">{{ $one }}</span>@endforeach
