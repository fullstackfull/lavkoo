{{-- The sum, how it is made up, and the three answers. Expects $refund, $order, $refundDetailsSummery and $falls (App\Services\Refund\RoadOfRefunds::falls()). --}}
@php
    use App\Services\Payments\Doors\RefundsAtTheDesk;
    use App\Services\Refund\GivenBack;

    $wentBack = app(RefundsAtTheDesk::class)->toldOf(what: GivenBack::byTheDesk(refundRequestId: $refund['id']), order: $order);
    $head = match ($refund['status']) {
        'refunded' => $refund->exchange_order_id ? translate('another_one_was_sent_and_no_money_went_back') : translate('this_money_went_back_to_the_customer'),
        'rejected' => translate('this_money_stayed_with_the_shop'),
        default => translate('goes_back_to_the_customer'),
    };
    $sums = [
        ['total_price', translate('total_price'), orderMoney(order: $refund->orderDetails, amount: $refund->orderDetails->price*$refund->orderDetails->qty)],
        ['product_discount', translate('total_discount'), orderMoney(order: $refund->orderDetails, amount: $refundDetailsSummery['product_discount'])],
        ['tax', translate('total_tax'), orderMoney(order: $refund->orderDetails, amount: $refundDetailsSummery['tax'])],
        ['sub_total', translate('subtotal'), orderMoney(order: $refund->orderDetails, amount: $refundDetailsSummery['sub_total'])],
        ['coupon_discount', translate('coupon_discount'), orderMoney(order: $refund->orderDetails, amount: $refundDetailsSummery['coupon_discount'])],
        ['referral_discount', translate('Referral_discount'), orderMoney(order: $refund->orderDetails, amount: $refundDetailsSummery['referral_discount'])],
    ];
    if ($refundDetailsSummery['cashier_discount'] != 0) {
        $sums[] = ['cashier_discount', translate('discount_given_at_the_till'), orderMoney(order: $refund->orderDetails, amount: $refundDetailsSummery['cashier_discount'])];
    }
    $refundable = orderMoney(order: $refund, amount: $refundDetailsSummery['total_refundable_amount']);
    $goesBack = orderMoney(order: $refund, amount: $refund->amount);
    $sums[] = ['total_refundable_amount', translate('refundable_amount'), $refundable];
    $isAPart = $refund->quantity && $refund->quantity < $refund->orderDetails->qty;
    $isExchanged = (bool) $refund->exchange_order_id;
    $isEmpty = static fn (string $name): bool => $falls[$name]['from'] === $falls[$name]['to'];
    $note = $refund['status'] === 'rejected' ? $refund['rejected_note'] : $refund['approved_note'];
@endphp
<section class="k-pane k-night k-stage k-return__decision" aria-labelledby="k-return-sum">
    <header>
        <h2 id="k-return-sum">{{ $head }}</h2>
        <p class="k-return__sum k-num" style="--k-long:{{ mb_strlen($goesBack) }}">{{ $goesBack }}</p>
        @if ($isAPart)<p class="k-return__differs"><x-k.icon name="info" :size="17" /> {{ translate('this_is_for_some_of_the_pieces_and_the_receipt_below_is_of_the_whole_line') }}</p>@elseif ($goesBack !== $refundable && !$isExchanged)<p class="k-return__differs"><x-k.icon name="info" :size="17" /> {{ translate('the_request_was_recorded_with_this_sum_and_the_receipt_comes_to_another') }}</p>@endif
        <p class="k-return__paid">{{ translate('payment_method') }}: <b>{{ translateIfKnown(str_replace('_',' ',$order->payment_method)) }}</b></p>
    </header>

    <ul class="k-return__falls">
        @foreach ($sums as [$name, $label, $written])
            <li @class(['is-less' => $falls[$name]['isLess'], 'is-nothing' => $isEmpty($name), 'is-sum' => in_array($name, ['sub_total', 'total_refundable_amount'], true)])
                style="--k-from:{{ $falls[$name]['from'] }};--k-to:{{ $falls[$name]['to'] }}">
                <span>{{ $label }}</span> <i>:</i> <strong class="k-num">{{ $written }}</strong>
            </li>
        @endforeach
    </ul>

    @if ($wentBack)
        <p class="k-return__differs" role="status"><x-k.icon name="info" :size="17" /> {{ $wentBack->inWords() }}</p>
    @endif

    @if ($note || $refund['payment_info'])
        <dl class="k-return__noted">
            @if ($note)<div><dt>{{ $refund['status'] === 'rejected' ? translate('rejection_note') : translate('Approval_Note') }}</dt><dd><bdi>{{ $note }}</bdi></dd></div>@endif
            @if ($refund['status'] == 'refunded' && $refund['payment_info'])<div><dt>{{ translate('payment_info') }}</dt><dd><bdi>{{ $refund['payment_info'] }}</bdi></dd></div>@endif
        </dl>
    @endif

    @if($refund['status'] != 'refunded')
        <div class="k-return__answers">
            <button type="button" class="k-return__answer is-give" data-bs-toggle="modal" data-bs-target="#refundModal-{{$refund['id']}}">
                <span class="k-round k-round--lamp" aria-hidden="true"><x-k.icon name="undo" :size="20" directional /></span>
                <span><b>{{ $refund['status'] != 'approved' ? translate('Approve_&_Refund') : translate('Refund') }}</b> <small>{{ translate('the_money_is_recorded_as_given_back_now') }}</small></span>
            </button>
            @if($refund['status'] != 'approved')
                <button type="button" class="k-return__answer" data-bs-toggle="modal" data-bs-target="#approveModal-{{ $refund['id'] }}">
                    <span class="k-round" aria-hidden="true"><x-k.icon name="check" :size="19" /></span>
                    <span><b>{{ translate('approve') }}</b> <small>{{ translate('the_request_is_accepted_and_the_money_waits') }}</small></span>
                </button>
            @endif
            @if($refund['status'] != 'rejected')
                <button type="button" class="k-return__answer is-refuse" data-bs-toggle="modal" data-bs-target="#rejectModal-{{$refund['id']}}">
                    <span class="k-round" aria-hidden="true"><x-k.icon name="close" :size="18" /></span>
                    <span><b>{{ translate('reject') }}</b> <small>{{ translate('the_money_stays_and_you_write_why') }}</small></span>
                </button>
            @endif
        </div>
    @endif
</section>
