{{-- Every line of what it cost, the sum, and how it was paid, on one paper. What is zero is not printed. `isLookedUp`: read by somebody who is not signed in, so nothing can be done here. --}}
@php($orderTotalPriceSummary = \App\Services\Pos\WholeCoinsOfATillSale::in(order: $order, sums: \App\Utils\OrderManager::getOrderTotalPriceSummary(order: $order)))
@php($orderTax = \App\Services\Shipping\OrderCustomsQuote::taxOf($order['id']))
@php($isPartlyPaid = $order->edited_status == 1 && $order->edit_due_amount > 0 && $order?->latestEditHistory?->order_due_payment_method != "cash_on_delivery" && $order?->latestEditHistory?->order_due_payment_status == "unpaid")
<div class="lk-bill">
    <div class="lk-receipt">
        <div class="lk-bill__head">
            <h2>{{ translate('the_receipt') }}</h2>
            @if($order['payment_status'] == 'paid' && !$isPartlyPaid)
                <span class="lk-stamp">{{ translate($order['payment_status']) }}</span>
            @endif
        </div>
        @if($order['edited_status'])
            <p class="lk-bill__note">{{ translate('the_sum_was_reckoned_anew_after_the_shop_changed_the_order') }}</p>
        @endif
        <dl>
            <div class="lk-receipt__line"><dt>{{translate('item_price')}}</dt><dd>{{ webCurrencyConverter(amount: $orderTotalPriceSummary['itemPrice']) }}</dd></div>
            @if($orderTotalPriceSummary['itemDiscount'] > 0)
                <div class="lk-receipt__line is-saving"><dt>{{translate('item_discount')}}</dt><dd><bdi dir="ltr">-{{ webCurrencyConverter(amount: $orderTotalPriceSummary['itemDiscount']) }}</bdi></dd></div>
            @endif
            @if($order->order_type != 'default_type' && $orderTotalPriceSummary['extraDiscount'] > 0)
                <div class="lk-receipt__line is-saving"><dt>{{translate('extra_discount')}}</dt><dd><bdi dir="ltr">-{{ webCurrencyConverter(amount:  $orderTotalPriceSummary['extraDiscount']) }}</bdi></dd></div>
            @endif
            @if($orderTotalPriceSummary['subTotal'] != $orderTotalPriceSummary['itemPrice'])
                <div class="lk-receipt__line"><dt>{{translate('subtotal')}}</dt><dd>{{ webCurrencyConverter(amount: $orderTotalPriceSummary['subTotal']) }}</dd></div>
            @endif
            @if($orderTotalPriceSummary['couponDiscount'] > 0)
                <div class="lk-receipt__line is-saving"><dt>{{translate('coupon_discount')}}</dt><dd><bdi dir="ltr">-{{ webCurrencyConverter(amount:  $orderTotalPriceSummary['couponDiscount']) }}</bdi></dd></div>
            @endif
            @if($orderTotalPriceSummary['referAndEarnDiscount'] > 0)
                <div class="lk-receipt__line is-saving"><dt>{{ translate('referral_discount') }}</dt><dd><bdi dir="ltr">-{{ webCurrencyConverter(amount:  $orderTotalPriceSummary['referAndEarnDiscount']) }}</bdi></dd></div>
            @endif
            <div class="lk-receipt__line"><dt>{{translate('tax')}}</dt><dd>{{ webCurrencyConverter(amount:  $orderTotalPriceSummary['taxTotal']) }}</dd></div>
            @if ($orderTax !== null)<div class="lk-bill__tax" data-kept-tax>@include('partials.order._tax-in-words', ['orderTax' => $orderTax])</div>@endif
            @if($order->order_type == 'default_type' && $order?->is_shipping_free == 0)
                <div class="lk-receipt__line"><dt>{{translate('shipping')}}</dt><dd>{{ webCurrencyConverter(amount:  $orderTotalPriceSummary['shippingTotal']) }}</dd></div>
            @endif
        </dl>
        <div class="lk-receipt__sum">
            <span>{{translate('total')}} @if($orderTotalPriceSummary['tax_model'] == 'include')<small>{{ translate('Tax_:_Inc.') }}</small>@endif</span>
            <x-lk.price size="large" :now="webCurrencyConverter(amount:  $orderTotalPriceSummary['totalAmount'])" />
        </div>

        <dl class="lk-bill__paid">
            <div class="lk-receipt__line"><dt>{{translate('payment_method')}}</dt><dd>{{ translate($order['payment_method']) }}</dd></div>
            @if($isPartlyPaid)
                <div class="lk-receipt__line"><dt>{{translate('payment_status')}}</dt><dd>{{ translate("Partially_Paid") }}</dd></div>
            @elseif($order['payment_status'] != 'paid')
                <div class="lk-receipt__line"><dt>{{translate('payment_status')}}</dt><dd>{{ translate($order['payment_status']) }}</dd></div>
            @endif
            @if($order['payment_method'] != "cash_on_delivery" && $order->edited_status == 1)
                <div class="lk-receipt__line"><dt>{{translate('the_order_was_first')}}</dt>
                    <dd>@if(($order['total_order_amount'] ?? 0) > 0){{ webCurrencyConverter(amount: $order['total_order_amount'])  }}@else{{ webCurrencyConverter(amount:  $order['init_order_amount'])  }}@endif</dd></div>
            @endif
            @if(($orderTotalPriceSummary['edited_total_paid_amount'] ?? 0) > 0)
                <div class="lk-receipt__line"><dt>{{ translate('Paid_Amount') }}</dt><dd>{{ webCurrencyConverter(amount: $orderTotalPriceSummary['edited_total_paid_amount']) }}</dd></div>
            @endif
            @if($order->edited_status == 1 && $order?->latestEditHistory)
                @if($order?->latestEditHistory?->order_due_amount > 0)
                    @if($order?->latestEditHistory?->order_due_payment_status == 'paid')
                        <div class="lk-receipt__line"><dt>{{ translate('Paid_Amount') }}</dt><dd>{{ webCurrencyConverter(amount: $order?->latestEditHistory?->order_amount - $order?->latestEditHistory?->order_due_amount) }}</dd></div>
                        <div class="lk-receipt__line"><dt>{{ translate('Due_Amount_Paid_By') }} {{ ucwords(translateIfKnown(str_replace('_', ' ', $order?->latestEditHistory?->order_due_payment_method))) }}</dt><dd>{{ webCurrencyConverter(amount: $order?->latestEditHistory?->order_due_amount)  }}</dd></div>
                        <div class="lk-receipt__line is-sum"><dt>{{ translate('Total_Paid_Amount') }}</dt><dd>{{ webCurrencyConverter(amount: $order?->latestEditHistory?->order_amount)  }}</dd></div>
                    @else
                        <div class="lk-receipt__line is-open"><dt>{{ translate('Due_Amount') }}</dt><dd>{{ webCurrencyConverter(amount: $order?->latestEditHistory?->order_due_amount)  }}</dd></div>
                        @if ($order?->latestEditHistory?->order_due_payment_method)
                            <div class="lk-receipt__line"><dt>{{translate('payment_method')}}</dt><dd>{{translate($order?->latestEditHistory?->order_due_payment_method)}}</dd></div>
                        @endif
                    @endif
                @endif
                @if($order?->latestEditHistory?->order_return_amount > 0)
                    @if($order?->latestEditHistory?->order_return_payment_status == "returned")
                        <div class="lk-receipt__line"><dt>{{ translate('Paid_Amount') }}</dt><dd>{{ webCurrencyConverter(amount: $order?->latestEditHistory?->order_amount + $order?->latestEditHistory?->order_return_amount)  }}</dd></div>
                        <div class="lk-receipt__line is-saving"><dt>{{ translate('came_back_to_you_by') }} {{ ucwords(translateIfKnown(str_replace('_', ' ', $order?->latestEditHistory?->order_return_payment_method))) }}</dt><dd>{{ webCurrencyConverter(amount: $order?->latestEditHistory?->order_return_amount)  }}</dd></div>
                        @if ($order?->latestEditHistory?->order_return_payment_note)
                            <p class="lk-bill__note"><q dir="auto">{{ $order?->latestEditHistory?->order_return_payment_note }}</q></p>
                        @endif
                    @else
                        <div class="lk-receipt__line is-saving"><dt>{{ translate('comes_back_to_you') }}</dt><dd>{{ webCurrencyConverter(amount: $order?->latestEditHistory?->order_return_amount)  }}</dd></div>
                    @endif
                @endif
            @endif
            @if ($order->order_type == 'POS' || $order->order_type == 'pos')
                @if ($orderTotalPriceSummary['paidAmount'] > 0)
                    <div class="lk-receipt__line"><dt>{{translate('paid_amount')}}</dt><dd>{{ webCurrencyConverter(amount:  $orderTotalPriceSummary['paidAmount']) }}</dd></div>
                    @if (round($orderTotalPriceSummary['changeAmount'], 2) > 0)
                        <div class="lk-receipt__line"><dt>{{translate('change_amount')}}</dt><dd>{{ webCurrencyConverter(amount:  $orderTotalPriceSummary['changeAmount']) }}</dd></div>
                    @endif
                @endif
            @endif
        </dl>
        @unless ($isLookedUp ?? false)
        @if($order->payment_method == 'offline_payment' && isset($order->offlinePayments))
            <x-lk.button kind="text" data-toggle="modal" data-target="#verifyViewModal">{{ translate('see_payment_details') }}</x-lk.button>
        @endif
        @if($order?->latestEditHistory?->order_due_payment_method == "offline_payment" && $order?->latestEditHistory?->order_due_payment_info)
            <x-lk.button kind="text" data-toggle="modal" data-target="#orderDuePaymentInfoModal">{{ translate('see_how_the_rest_was_paid') }}</x-lk.button>
        @endif
        @endunless
    </div>
    @unless ($isLookedUp ?? false)
    <div class="lk-bill__do">
        @if($order->order_status == 'delivered')
            <x-lk.button kind="main" wide icon="repeat" class="get-order-again-function" data-id="{{ $order->id }}">{{ translate('order_the_same_again') }}</x-lk.button>
        @endif
        @if ($order['order_status']=='pending')
            <x-lk.button kind="back" wide class="call-route-alert" data-route="{{ route('order-cancel',[$order->id]) }}" data-message="{{asked(translate('want_to_cancel_this_order?'))}}">{{translate('cancel_order')}}</x-lk.button>
        @endif
    </div>
    @endunless
</div>
