{{-- What still wants something of the customer: to pay, to wait for money, to say a code, to know of the change the courier brings. --}}
@if($order->edited_status == 1 && ($order?->latestEditHistory?->order_due_payment_method == "offline_payment" || $order?->latestEditHistory?->order_due_payment_method == "cash_on_delivery" || $order?->latestEditHistory?->order_due_payment_status == "paid"))
    {{-- Settled, or on its way to be: it stands with the payment. --}}
@elseif($order->edited_status == 1 && $order->edit_due_amount > 0 &&  $order?->payment_method != "cash_on_delivery")
    <x-lk.notice kind="warning" class="lk-open" :title="translate('Pay_Due_Bill')">
        <p>{{ translate('the_shop_changed_your_order_and_this_is_still_to_pay_before_it_goes_on') }}</p>
        <div class="lk-open__do">
            <x-lk.price :now="webCurrencyConverter(amount: $order['edit_due_amount'] )" />
            <x-lk.button kind="main" small data-toggle="modal" data-target="#choosePaymentMethodModal-{{ $order['id'] }}">{{ translate('Pay_Now') }}</x-lk.button>
        </div>
    </x-lk.notice>
@elseif($order->edited_status == 1 && $order?->latestEditHistory?->order_return_payment_status == 'pending')
    <x-lk.notice kind="good" class="lk-open" :title="translate('Amount_to_Be_Returned')">
        <p>{{ translate('the_shop_changed_your_order_and_gives_you_this_back') }}</p>
        <div class="lk-open__do"><x-lk.price :now="webCurrencyConverter(amount: $order?->latestEditHistory?->order_return_amount ?? 0)" /></div>
    </x-lk.notice>
@endif
<?php
$showVerificationCode = $order->order_status != 'delivered' && $order->order_type == 'default_type' && getWebConfig(name: 'order_verification');
?>
{{-- the code of a parcel that is not coming is not said, as on the page that follows it --}}
@if(!in_array($order->order_status, ['canceled', 'returned', 'failed'], true) && ($showVerificationCode || ($order['order_type'] === "POS" && $order->delivery_man_id && $order->order_status != 'delivered' && getWebConfig(name: 'order_verification'))))
    <x-lk.ticket class="lk-code">
        <strong>{{ translate('Order_verification_code') }}</strong>
        <p>{{ translate('say_it_to_the_courier_only_when_the_parcel_is_in_your_hands') }}</p>
        <x-slot:stub><bdi class="lk-code__number">{{ $order['verification_code'] }}</bdi></x-slot:stub>
    </x-lk.ticket>
@endif
@if(($order['payment_method'] == 'cash_on_delivery' || $order?->latestEditHistory?->order_due_payment_method == 'cash_on_delivery') && $order['bring_change_amount'] > 0)
    <x-lk.notice class="lk-open">
        <p>{{ translate('the_courier_brings_change_for') }} <strong><bdi>{{ amountWithCode(amount: $order['bring_change_amount'], currencyCode: $order['bring_change_amount_currency']) }}</bdi></strong></p>
    </x-lk.notice>
@endif
