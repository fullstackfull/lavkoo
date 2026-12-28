{{-- What the customer wrote about a transfer, in a window: for the order, and for what an edit of it added. --}}
@if($order->payment_method == 'offline_payment' && isset($order->offlinePayments))
    <div class="modal fade" id="verifyViewModal" tabindex="-1" aria-labelledby="verifyViewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="lk-window__head">
                    <div><h2 class="lk-window__title" id="verifyViewModalLabel">{{ translate('your_transfer') }}</h2><p class="lk-window__text">{{ translate('the_shop_compares_it_with_what_arrived') }}</p></div>
                    <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
                </div>
                <div class="lk-window__body">
                    <dl class="lk-receipt">
                        <div class="lk-receipt__line"><dt>{{translate('name')}}</dt><dd dir="auto">{{$order->customer->f_name ?? translate('name_not_found') }} {{$order->customer->l_name ?? ''}}</dd></div>
                        <div class="lk-receipt__line"><dt>{{translate('phone')}}</dt><dd>@if ($order?->customer?->phone)<a href="tel:{{ $order?->customer?->phone }}"><bdi dir="ltr">{{ $order?->customer?->phone }}</bdi></a>@else{{ translate('number_not_found') }}@endif</dd></div>
                        @foreach ($order->offlinePayments->payment_info as $key=>$value)
                            @if ($key != 'method_id')
                                <div class="lk-receipt__line"><dt>{{translate($key)}}</dt><dd dir="auto">{{$value ?? translate('not_given')}}</dd></div>
                            @endif
                        @endforeach
                        @if($order->payment_note)
                            <div class="lk-receipt__line"><dt>{{ translate('payment_note') }}</dt><dd dir="auto">{{ $order->payment_note }}</dd></div>
                        @endif
                    </dl>
                </div>
            </div>
        </div>
    </div>
@endif
@if(
    $order?->latestEditHistory?->order_due_payment_method === 'offline_payment'
    && !empty($order?->latestEditHistory?->order_due_payment_info)
)
    <div class="modal fade" id="orderDuePaymentInfoModal" tabindex="-1" aria-labelledby="orderDuePaymentInfoLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="lk-window__head">
                    <h2 class="lk-window__title" id="orderDuePaymentInfoLabel">{{ translate('how_the_rest_was_paid') }}</h2>
                    <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
                </div>
                <div class="lk-window__body">
                    <dl class="lk-receipt">
                        @foreach($order?->latestEditHistory?->order_due_payment_info as $key => $value)
                            @if($key !== 'method_id')
                                <div class="lk-receipt__line"><dt>{{ translate(str_replace('_', ' ', $key)) }}</dt><dd dir="auto">{{ $value ?? translate('not_given') }}</dd></div>
                            @endif
                        @endforeach
                    </dl>
                </div>
            </div>
        </div>
    </div>
@endif
