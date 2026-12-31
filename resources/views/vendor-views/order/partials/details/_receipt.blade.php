{{-- The money of the order as a strip of paper: what the customer pays, and at its foot what the shop earns from it. Expects $order, $orderEditPaymentHistory and $sellerEarning. The windows it opens stand in _windows. --}}
@php
    use App\Services\Payments\WhoConfirmsAPayment;
    use App\Utils\OrderManager;
    use Illuminate\Support\Str;

    $sums = OrderManager::getOrderTotalPriceSummary(order: $order);
    $edit = $order?->latestEditHistory;
    $hasUnpaidDue = $order['edit_due_amount'] > 0 && $order?->latestEditHistory && $order?->latestEditHistory?->order_due_payment_status === 'unpaid';
    $filteredEditPaymentHistory = $orderEditPaymentHistory->filter(function ($item) {
        return $item->order_due_payment_status === 'paid'
            || $item->order_return_payment_status === 'returned';
    });
    $paymentMethod = $order?->payment_method;
    $editDueAmount = $order['edit_due_amount'] ?? 0;
    $editReturnAmount = $order['edit_return_amount'] ?? 0;
    $waitsForTheAdministration = $order['payment_status'] != 'paid' ? WhoConfirmsAPayment::refusal(order: $order) : null;
@endphp
<section class="k-order__receipt k-packs__receipt" aria-labelledby="k-receipt-title">
    <header>
        <h2 id="k-receipt-title">{{ translate('receipt_of_the_order') }}</h2>
        @if($order['payment_status']=='paid')
            <span class="k-order__stamp is-paid">{{ translate('Paid') }}</span>
        @else
            <span class="k-order__stamp">{{ translate('Unpaid') }}</span>
        @endif
    </header>

    <ul class="k-packs__lines">
        @foreach($order->details as $detail)
            @php($productDetails = $detail->productAllStatus ?: json_decode($detail->product_details))
            @if($productDetails)
                @php($subtotal=$detail['price']*$detail['qty']-$detail['discount'])
                <li>
                    <span><bdi>{{ $detail->productAllStatus?->nameForItsReader() ?? $productDetails->name }}</bdi>
                        <small><span class="k-num" dir="ltr">{{$detail['qty']}} × {{ orderMoney(order: $order, amount: $detail['price']) }}</span></small>
                        @if($detail['discount'] > 0)<small>{{translate('discount')}} <bdi class="k-num" dir="ltr">- {{orderMoney(order: $order, amount: $detail['discount'])}}</bdi></small>@endif
                    </span>
                    <b class="k-num">{{orderMoney(order: $order, amount: $subtotal)}}</b>
                </li>
            @endif
        @endforeach
    </ul>

    <table class="k-order__sums">
        <tbody>
        <tr><td>{{ translate('item_price') }}</td><td>{{ orderMoney(order: $order, amount: $sums['itemPrice']) }}</td></tr>
        {{-- A deduction of nothing is no line of a receipt. --}}
        @if($sums['itemDiscount'] > 0)
            <tr><td>{{ translate('item_discount') }}</td><td><bdi dir="ltr">- {{ orderMoney(order: $order, amount: $sums['itemDiscount']) }}</bdi></td></tr>
        @endif
        <tr><td>{{ translate('sub_total') }}</td><td>{{ orderMoney(order: $order, amount: $sums['subTotal']) }}</td></tr>
        @if($sums['couponDiscount'] > 0 || !in_array($order['coupon_code'], [0, NULL]))
        <tr>
            <td>{{ translate('coupon_Discount') }}
                @if (!in_array($order['coupon_code'], [0, NULL]))
                    <small>{{ trim(translate('expense_bearer_'), ' :(') }}: {{ translate(['inhouse' => 'the_platform', 'seller' => 'vendor', 'shared' => 'shared_by_the_platform_and_the_vendor'][$order['coupon_discount_bearer']] ?? $order['coupon_discount_bearer']) }}</small>
                @endif
            </td>
            <td><bdi dir="ltr">- {{ orderMoney(order: $order, amount: $sums['couponDiscount']) }}</bdi></td>
        </tr>
        @endif
        @include('partials.order._who-paid-for-the-discounts')
        @if($sums['referAndEarnDiscount'] > 0)
            <tr><td>{{ translate('referral_discount') }}</td><td><bdi dir="ltr">- {{ orderMoney(order: $order, amount: $sums['referAndEarnDiscount']) }}</bdi></td></tr>
        @endif
        <tr><td>{{ translate('tax') }}</td><td>{{ orderMoney(order: $order, amount: $sums['totalTaxAmount']) }}</td></tr>
        @include('partials.order._kept-tax-row', ['order' => $order])
        <tr>
            <td>{{ translate('shipping_fee') }}
                @if($order['is_shipping_free'])
                    <small>{{ trim(translate('expense_bearer_'), ' :(') }}: {{ translate(['seller' => 'vendor', 'admin' => 'the_platform'][$order['free_delivery_bearer']] ?? $order['free_delivery_bearer']) }}</small>
                @endif
            </td>
            <td>{{ orderMoney(order: $order, amount: $sums['shippingTotal']) }}</td>
        </tr>
        </tbody>
        <tbody class="k-order__total">
        <tr>
            <td>{{ translate('total') }} @if ($sums['tax_model'] == 'include')<small>{{ translate('Tax_:_Inc.') }}</small>@endif</td>
            <td>{{ orderMoney(order: $order, amount: $sums['totalAmount']) }}</td>
        </tr>
        </tbody>
        <tbody>
        @if ($order->order_type == 'pos' || $order->order_type == 'POS')
            <tr><td>{{ translate('Paid_Amount') }}</td><td>{{ orderMoney(order: $order, amount: $sums['paidAmount']) }}</td></tr>
            <tr><td>{{ translate('Change_Amount') }}</td><td>{{ orderMoney(order: $order, amount: $sums['changeAmount']) }}</td></tr>
        @endif
        @if(($sums['edited_total_paid_amount'] ?? 0) > 0)
            <tr><td>{{ translate('Paid_Amount') }}</td><td>{{ orderMoney(order: $order, amount: $sums['edited_total_paid_amount']) }}</td></tr>
        @endif
        @if($order['edited_status'] == 1 && $order?->latestEditHistory)
            @if($order?->latestEditHistory?->order_due_amount > 0)
                @if($order?->latestEditHistory?->order_due_payment_status == 'paid')
                    <tr><td>{{ translate('Paid_Amount') }}</td><td>{{ orderMoney(order: $order, amount: $edit->order_amount - $edit->order_due_amount) }}</td></tr>
                    <tr><td>{{ translate('Due_Amount_Paid_By') }} <small>{{ ucwords(translateIfKnown(str_replace('_', ' ', $edit->order_due_payment_method))) }}</small></td><td>{{ orderMoney(order: $order, amount: $edit->order_due_amount) }}</td></tr>
                    <tr><th scope="row">{{ translate('Total_Paid_Amount') }}</th><td><b>{{ orderMoney(order: $order, amount: $edit->order_amount) }}</b></td></tr>
                @else
                    <tr class="is-owed"><td>{{ translate('due_Amount') }}</td><td>{{ orderMoney(order: $order, amount: $edit->order_due_amount) }}</td></tr>
                @endif
            @endif
            @if($order?->latestEditHistory?->order_return_amount > 0)
                @if($order?->latestEditHistory?->order_return_payment_status == "returned")
                    <tr><td>{{ translate('Paid_Amount') }}</td><td>{{ orderMoney(order: $order, amount: $edit->order_amount + $edit->order_return_amount) }}</td></tr>
                    <tr><td>{{ translate('Returned_By') }} <small>{{ ucwords(translateIfKnown(str_replace('_', ' ', $edit->order_return_payment_method))) }}</small></td><td>{{ orderMoney(order: $order, amount: $edit->order_return_amount) }}</td></tr>
                @else
                    <tr class="is-owed"><td>{{ translate('Amount_To_Return') }}</td><td>{{ orderMoney(order: $order, amount: $edit->order_return_amount) }}</td></tr>
                @endif
            @endif
        @endif
        </tbody>
    </table>
    @if($order->edited_status == 1)
        <p class="k-order__aside"><x-k.icon name="info" :size="16" /> {{ translate('total_bill_has_been_updated_after_the_edits.') }}</p>
    @endif

    @if ($editDueAmount > 0 && !in_array($paymentMethod, ['cash_on_delivery']) && ($order?->latestEditHistory?->order_due_payment_method != "cash_on_delivery" && $order?->latestEditHistory?->order_due_payment_method == ''))
        <div class="k-order__owed">
            <h3>{{ translate('Amount_Due') }} <b class="k-num">{{ orderMoney(order: $order, amount: $order['edit_due_amount']) }}</b></h3>
            <p>{{ translate('after_editing,_the_order_amount_has_increased.') }} {{ translate('to_collect_the_due_amount,_switch_the_payment_method_to_cash_on_delivery') }}. {{ translate('or_contact_with_customer_to_pay_the_bill_from_order_details_page') }}.</p>
            @if ($mayWork)<button type="button" class="k-btn k-btn--primary" data-toggle="modal" data-target="#switchToCODModal">{{ translate('Switch_to_COD') }}</button>@endif
        </div>
    @elseif(($editReturnAmount ?? 0) > 0)
        <div class="k-order__owed">
            <h3>{{ translate('Need_to_Return') }} <b class="k-num">{{ orderMoney(order: $order, amount: $editReturnAmount) }}</b></h3>
            <p>{{ translate('The_order_amount_was_reduced_after_editing.') }} {{ translate('return_it_or_ask_the_administration_to_return_it') }}</p>
            @if ($mayWork)<button type="button" class="k-btn k-btn--primary" data-toggle="modal" data-target="#returnDueAmountModal-{{ $order['id'] }}">{{ translate('record_the_return') }}</button>@endif
        </div>
    @elseif ($editDueAmount > 0 && $order['payment_status'] == 'paid' && !\App\Services\Payments\WhoConfirmsAPayment::hasABalanceThatIsNotCash(order: $order))
        <div class="k-order__owed">
            <h3>{{ translate('Amount_Due') }} <b class="k-num">{{ orderMoney(order: $order, amount: $editDueAmount) }}</b></h3>
            <p>{{ translate('the_customer_pays_the_difference_in_cash_record_it_once_you_have_it') }}</p>
            @if ($mayWork)<button type="button" class="k-btn k-btn--primary" data-toggle="modal" data-target="#markAsPaidModal-{{ $order['id'] }}">{{ translate('i_have_the_cash') }}</button>@endif
        </div>
    @endif

    @include('partials.order._paid-less-than-it-costs')

    <div class="k-order__paid">
        <div>
            <b>{{ translate($order['payment_method']) }}</b>
            <span id="k-paid-name">{{translate('payment_status')}}: {{ $order->payment_status=='paid' ? translate('paid'):translate('unpaid')}}</span>
        </div>
        @if ($mayWork && !$waitsForTheAdministration)
            <label class="switcher payment-status-text {{$order['payment_status'] == 'paid' ? 'payment-status-alert' : ''}}">
                <input class="switcher_input payment-status" type="checkbox" name="status" data-id="{{$order->id}}" value="{{$order->payment_status}}" aria-labelledby="k-paid-name" {{ $order->payment_status=='paid' ? 'disabled' : ''}} {{ $order->payment_status=='paid' ? 'checked':''}}>
                <span class="switcher_control switcher_control_add {{ $order->payment_status=='paid' ? 'checked':'unchecked'}}"></span>
            </label>
        @endif
    </div>
    @if ($waitsForTheAdministration && !isset($order->offlinePayments))
        <p class="k-order__aside is-waiting"><x-k.icon name="hourglass" :size="16" /> <span>{{ $waitsForTheAdministration }}</span></p>
    @endif

    <x-k.facts lines class="k-order__proof">
        @if (round($order['init_order_amount'], 3) != round($sums['totalAmount'], 3))
            <div><dt>{{ translate('Order_Amount') }} <small>{{ translate('when_it_was_placed') }}</small></dt><dd class="k-num">{{ orderMoney(order: $order, amount: $order['init_order_amount']) }}</dd></div>
        @endif
        @if($order->payment_method != 'cash_on_delivery' && $order->payment_method != 'pay_by_wallet' && !isset($order->offlinePayments))
            <div><dt>{{ translate('Reference_Code') }}</dt><dd dir="ltr">{{ trim(str_replace('_',' ',$order['transaction_ref']) . ' ' . ($order->payment_method == 'offline_payment' && $order->payment_by ? '(' . $order->payment_by . ')' : '')) ?: '—' }}</dd></div>
        @endif
    </x-k.facts>

    @if($order->payment_method == 'offline_payment' && isset($order->offlinePayments))
        <h3 class="k-order__small">{{ translate('Customer_Payment_info') }}</h3>
        <x-k.facts lines class="k-order__proof">
            @foreach ($order->offlinePayments->payment_info as $key=>$item)
                @if (isset($item) && $key != 'method_id')
                    <div><dt>{{ translate($key) }}</dt><dd dir="auto">{{ $item ?? 'N/a' }}</dd></div>
                @endif
            @endforeach
            @if(isset($order?->payment_note) && $order?->payment_method == 'offline_payment')
                <div>
                    <dt>{{ translate('Payment_Note') }}</dt>
                    <dd dir="auto">
                        @if(strlen($order?->payment_note) > 250)
                            {{ Str::limit($order?->payment_note, 250) }}
                            <button type="button" class="k-order__more" data-toggle="modal" data-target="#paymentNoteModal">{{ translate('read_more') }}</button>
                        @else
                            {{ $order?->payment_note ?? 'N/A' }}
                        @endif
                    </dd>
                </div>
            @endif
        </x-k.facts>
        @if ($order['payment_method'] == 'offline_payment' && $order['payment_status'] == 'unpaid')
            <p class="k-order__aside is-waiting" role="alert"><x-k.icon name="hourglass" :size="16" /> <span>{{ translate('This payment has not been verified yet.') }} {{ translate('Please wait for admin verification to complete before taking further actions.') }}</span></p>
        @endif
    @endif

    @if(count($filteredEditPaymentHistory) > 0 || $hasUnpaidDue)
        <div class="payment-logs-info-section" id="k-other-payments">
            <h3 class="k-order__small">{{ translate('Another_Amount_Info') }}</h3>
            <x-k.facts lines class="k-order__proof">
                @foreach($filteredEditPaymentHistory as $orderEditHistoryItem)
                    @if($orderEditHistoryItem['order_due_payment_status'] == 'paid')
                        <div>
                            <dt>{{ translate('Paid') }} @if(!empty($orderEditHistoryItem['order_due_payment_method']))<small>{{ translate($orderEditHistoryItem['order_due_payment_method']) }}</small>@endif</dt>
                            <dd class="k-num">{{ orderMoney(order: $order, amount: $orderEditHistoryItem['order_due_amount']) }}</dd>
                        </div>
                    @else
                        <div>
                            <dt>{{ translate('Returned') }} @if(!empty($orderEditHistoryItem['order_return_payment_method']))<small>{{ translate($orderEditHistoryItem['order_return_payment_method']) }}</small>@endif</dt>
                            <dd class="k-num">{{ orderMoney(order: $order, amount: $orderEditHistoryItem['order_return_amount']) }}</dd>
                        </div>
                    @endif
                @endforeach
                @if ($order['edit_return_amount'] > 0 && $order?->latestEditHistory && $order?->latestEditHistory?->order_return_payment_status === 'pending')
                    <div>
                        <dt>{{ translate('Return_Amount') }} <small>{{ translate($edit->order_return_payment_status) }} @if(!empty($order?->latestEditHistory?->order_return_payment_method))({{ translate($edit->order_return_payment_method) }})@endif</small></dt>
                        <dd class="k-num">{{ orderMoney(order: $order, amount: $edit->order_return_amount) }}</dd>
                    </div>
                @endif
                @if ($order['edit_due_amount'] > 0 && $order?->latestEditHistory && $order?->latestEditHistory?->order_due_payment_status === 'unpaid')
                    <div>
                        <dt>{{ translate('due_Amount') }} <small>{{ translate('Unpaid') }} @if(!empty($order?->latestEditHistory?->order_due_payment_method))({{ translate($edit->order_due_payment_method) }})@endif</small></dt>
                        <dd class="k-num">{{ orderMoney(order: $order, amount: $edit->order_due_amount) }}</dd>
                    </div>
                @endif
            </x-k.facts>
            @if($order?->latestEditHistory?->order_due_payment_method == 'offline_payment' && !empty($order?->latestEditHistory?->order_due_payment_info))
                @if($hasUnpaidDue)
                <h3 class="k-order__small">{{ translate('Receiving_Account_Details') }}</h3>
                <x-k.facts lines class="k-order__proof">
                    @foreach($order?->latestEditHistory?->order_due_payment_info as $orderDuePaymentInfoKey => $orderDuePaymentInfo)
                        @if(!in_array($orderDuePaymentInfoKey, ['method_id', 'id']))
                            <div>
                                <dt>{{ translate($orderDuePaymentInfoKey) }}</dt>
                                <dd dir="auto">
                                    @if($orderDuePaymentInfoKey === 'payment_note' && strlen($orderDuePaymentInfo) > 250)
                                        {{ Str::limit($orderDuePaymentInfo, 250) }}
                                        <button type="button" class="k-order__more" data-toggle="modal" data-target="#paymentNoteModal-{{$orderDuePaymentInfoKey}}">{{ translate('read_more') }}</button>
                                    @else
                                        {{ $orderDuePaymentInfo ?? 'N/A' }}
                                    @endif
                                </dd>
                            </div>
                        @endif
                    @endforeach
                </x-k.facts>
                @endif
            @endif
            @if ($order['payment_method'] == 'offline_payment' && $order?->latestEditHistory?->order_due_payment_method == 'offline_payment' && $order?->latestEditHistory?->order_due_payment_status == 'unpaid')
                <p class="k-order__aside is-waiting" role="alert"><x-k.icon name="hourglass" :size="16" /> <span>{{ translate('This payment has not been verified yet.') }} {{ translate('Please wait for admin verification to complete before taking further actions.') }}</span></p>
            @endif
        </div>
        @if((count($filteredEditPaymentHistory) + ($hasUnpaidDue ? 1 : 0)) >= 1)
            <button type="button" class="k-order__unfold" id="paymentInfoCollapse" aria-controls="k-other-payments" data-k-more="{{ translate('See_More') }}" data-k-less="{{ translate('See_Less') }}">{{ translate('See_More') }}</button>
        @endif
    @endif

    @includeWhen(app(\App\Services\Marketplace\OpenDoors::class)->may('finance.view'), 'vendor-views.order.partials._seller-earning')
</section>
