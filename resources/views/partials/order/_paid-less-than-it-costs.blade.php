{{-- An order that a payment covered in part, and that waits for the rest. Expects $order. Nothing on any other order. --}}
@php($partPaid = app(\App\Services\Payments\WhatAPaymentCovered::class)->ofAnOrderThatCostsMore($order))
@if ($partPaid !== null)
    <div class="k-order__owed" data-paid-in-part>
        <h3>{{ translate('Amount_Due') }} <b class="k-num">{{ orderMoney(order: $order, amount: $order['order_amount'] - $order['edit_return_amount'] - $partPaid) }}</b></h3>
        <p>{{ translate('Paid_Amount') }}: <b class="k-num">{{ orderMoney(order: $order, amount: $partPaid) }}</b>. {{ translate('the_payment_covers_only_a_part_of_this_order_settle_the_rest_before_you_send_it') }}</p>
    </div>
@endif
