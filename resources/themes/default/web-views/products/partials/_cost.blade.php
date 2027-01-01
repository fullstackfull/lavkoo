<x-lk.price class="lk-buy__price" size="large" written="discounted-unit-price" :now="getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string')">
    @if (getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0)
        <del class="lk-price__before product-total-unit-price">{{ webCurrencyConverter(amount: $product->unit_price) }}</del>
        <span class="lk-price__saving">{{ translate('you_save') }} <bdi dir="ltr">{{ getProductPriceByType(product: $product, type: 'discount', result: 'string') }}</bdi></span>
    @endif
</x-lk.price>
@include('web-views.partials.pay-plans._under', ['place' => 'product', 'ask' => route('pay-plans.product', ['product' => $product->id])])
