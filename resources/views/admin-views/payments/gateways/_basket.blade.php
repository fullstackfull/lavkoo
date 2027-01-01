{{-- The product that was asked about, as the server prices it. --}}
@if ($basket !== null)
    <x-k.facts class="k-pay-basket" :items="[
        [translate('product'), $basket->name],
        [translate('quantity'), $basket->quantity],
        [translate('price_after_its_discount'), amountWithCode(amount: $basket->price, currencyCode: $context->currency)],
        [translate('the_coupon_takes_off'), $basket->couponTakes === null ? $basket->couponSaid : amountWithCode(amount: $basket->couponTakes, currencyCode: $context->currency)],
        [translate('left_to_pay_before_delivery_and_tax'), amountWithCode(amount: $basket->amount, currencyCode: $context->currency)],
    ]" />
@elseif (filled(request('product')))
    <p class="k-pay-note"><x-k.icon name="alert" :size="17" /><span>{{ translate('this_market_sells_no_product_with_this_number_or_code') }}</span></p>
@endif
