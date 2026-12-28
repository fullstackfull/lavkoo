{{-- How the sum of the return is made up, each part drawn from where the one before it ended. A deduction that took nothing is not written. Expects $refund, $order, $falls, $refundAmount, $subtotal, $couponDiscount, $referralDiscount and $cashierDiscount. --}}
@php
    $sums = [
        ['total_price', translate('total_price'), orderMoney(order: $refund->orderDetails, amount: $refund->orderDetails->price*$refund->orderDetails->qty)],
        $refund->orderDetails->discount == 0 ? null : ['product_discount', translate('total_discount'), orderMoney(order: $refund->orderDetails, amount: $refund->orderDetails->discount)],
        ['tax', translate('total_tax'), orderMoney(order: $refund->orderDetails, amount: $refund->orderDetails->tax)],
        ['sub_total', translate('subtotal'), orderMoney(order: $refund->orderDetails, amount: $subtotal)],
        $couponDiscount == 0 ? null : ['coupon_discount', translate('coupon_discount'), orderMoney(order: $refund->orderDetails, amount: $couponDiscount)],
        $referralDiscount == 0 ? null : ['referral_discount', translate('Referral_discount'), orderMoney(order: $refund->orderDetails, amount: $referralDiscount)],
    ];
    $sums = array_values(array_filter($sums));
    if($cashierDiscount != 0) {
        $sums[] = ['cashier_discount', translate('discount_given_at_the_till'), orderMoney(order: $refund->orderDetails, amount: $cashierDiscount)];
    }
    $sums[] = ['total_refundable_amount', translate('refundable_amount'), orderMoney(order: $refund, amount: $refundAmount)];
@endphp
<section aria-labelledby="k-came-money">
    <h2 id="k-came-money">{{ translate('how_the_sum_is_made_up') }}</h2>
    <ul class="k-return__falls">
        @foreach ($sums as [$name, $label, $written])
            <li @class(['is-less' => $falls[$name]['isLess'], 'is-nothing' => $falls[$name]['from'] === $falls[$name]['to'], 'is-sum' => in_array($name, ['sub_total', 'total_refundable_amount'], true)])
                style="--k-from:{{ $falls[$name]['from'] }};--k-to:{{ $falls[$name]['to'] }}">
                <span>{{ $label }}</span> <i>:</i> <strong class="k-num">{{ $written }}</strong>
            </li>
        @endforeach
    </ul>
    <p class="k-came__paid">{{ translate('payment_method') }}: <b>{{translateIfKnown(str_replace('_',' ',$order->payment_method))}}</b></p>
</section>
