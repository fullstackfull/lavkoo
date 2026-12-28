{{--
    Every kind of the product with the number that is left of it, one under the other as they stand in the window at the side.
    Opened for a request, the kinds that were asked for carry a mark and nothing but the number is asked; opened from the stock list, price and SKU can be put right too.
    Expects `combinations`, `restockId` and `restockVariants`.
--}}
@php
    use App\Services\Catalog\ProductFormPrefill;

    $prefill = app(ProductFormPrefill::class);
    $sign = getCurrencySymbol(currencyCode: getCurrencyCode());
@endphp
<ul class="k-kinds-counted physical_product_show" data-k-kinds-counted>
    @foreach ($combinations as $combination)
        <li>
            <label for="qty-of-{{ $loop->index }}" class="control-label">
                <bdi>{{ $combination['type'] }}</bdi>
                @if (isset($restockVariants) && in_array($combination['type'], $restockVariants))
                    <span class="k-asked-again"><x-k.icon name="customers" :size="14" /> {{ translate('asked_for_again_by_customers') }}</span>
                @endif
            </label>
            <span class="k-tally__box">
                <button type="button" data-k-by="-1" aria-label="{{ translate('decrease') }}">−</button>
                <input class="k-num" type="number" id="qty-of-{{ $loop->index }}" name="qty_{{ $combination['type'] }}" value="{{ $combination['qty'] }}" min="0" max="100000" step="1" inputmode="numeric" required>
                <button type="button" data-k-by="1" aria-label="{{ translate('increase') }}">+</button>
            </span>
            <input type="hidden" value="{{ $combination['type'] }}" name="type[]">
            @if ($restockId)
                <input type="hidden" name="price_{{ $combination['type'] }}" value="{{ usdToDefaultCurrency(amount: $combination['price']) }}">
                <input type="hidden" name="sku_{{ $combination['type'] }}" value="{{ $combination['sku'] }}">
            @else
                <p>
                    <label>{{ translate('Price') }} <span class="k-unit"><input type="number" name="price_{{ $combination['type'] }}" value="{{ $prefill->amount($combination['price']) }}" min="0" step="{{ smallestUnitOfTheDefaultCurrency() }}" class="form-control" inputmode="decimal" required><span class="k-unit__of">{{ $sign }}</span></span></label>
                    <label>{{ translate('SKU') }} <input type="text" name="sku_{{ $combination['type'] }}" value="{{ $combination['sku'] }}" class="form-control store-keeping-unit" dir="ltr" required></label>
                </p>
            @endif
        </li>
    @endforeach
</ul>
