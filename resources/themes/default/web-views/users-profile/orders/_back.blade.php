{{-- What one gets back for a piece, reckoned as on a receipt. What is zero is not printed. --}}
<div class="lk-receipt lk-getback">
    <dl>
        <div class="lk-receipt__line"><dt>{{ translate('price_of_what_goes_back') }}</dt><dd>{{ webCurrencyConverter(amount: $refundDetailsSummery['product_price'] * $order_details->qty) }}</dd></div>
        @foreach (['product_discount' => 'product_discount', 'coupon_discount' => 'coupon_discount', 'referral_discount' => 'referral_discount'] as $deduction => $label)
            @if ($deduction === 'coupon_discount' && $refundDetailsSummery['tax'] > 0)
                <div class="lk-receipt__line"><dt>{{ translate('tax') }}</dt><dd>{{ webCurrencyConverter(amount: $refundDetailsSummery['tax']) }}</dd></div>
            @endif
            @if ($refundDetailsSummery[$deduction] > 0)
                <div class="lk-receipt__line"><dt>{{ match ($label) { 'product_discount' => translate('product_discount'), 'coupon_discount' => translate('coupon_discount'), default => translate('referral_discount') } }}</dt><dd><bdi dir="ltr">-{{ webCurrencyConverter(amount: $refundDetailsSummery[$deduction]) }}</bdi></dd></div>
            @endif
        @endforeach
    </dl>
    <div class="lk-receipt__sum">
        <span>{{ $isBack ?? false ? translate('total_refunded_amount') : translate('you_get_back') }}</span>
        <x-lk.price size="large" :now="webCurrencyConverter(amount: $refundDetailsSummery['total_refundable_amount'])" />
    </div>
</div>
