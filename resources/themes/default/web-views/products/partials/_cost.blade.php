<p class="lk-buy__price lk-price is-large">
    <bdi class="lk-price__now discounted-unit-price">{{ getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string') }}</bdi>
    @if (getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0)
        <del class="lk-price__before product-total-unit-price">{{ webCurrencyConverter(amount: $product->unit_price) }}</del>
        <span class="lk-price__saving">{{ translate('you_save') }} <bdi dir="ltr">{{ getProductPriceByType(product: $product, type: 'discount', result: 'string') }}</bdi></span>
    @endif
</p>
