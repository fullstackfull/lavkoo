{{-- What the quantity form asks back of a kind beside its count: its name, its price as the form posts it, and its SKU. Expects `kind`. --}}
<input type="hidden" name="type[]" value="{{ $kind['type'] }}">
<input type="hidden" name="price_{{ $kind['type'] }}" value="{{ usdToDefaultCurrency(amount: $kind['price']) }}">
<input type="hidden" name="sku_{{ $kind['type'] }}" value="{{ $kind['sku'] }}">
