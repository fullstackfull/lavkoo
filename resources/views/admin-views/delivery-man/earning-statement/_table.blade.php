{{-- What each order earned a rider. Drawn with the page, and again as the answer to its filters. --}}
@if (count($orders) > 0)
    <div class="k-table-wrap">
        <table class="k-table k-table--folds k-earned-by">
            <thead>
            <tr>
                <th class="k-cell--key">{{ translate('order_no') }}</th>
                <th class="k-cell--grows">{{ translate('order_status') }}</th>
                <th>{{ translate('payment_method') }}</th>
                <th class="k-table__num">{{ translate('earning') }}</th>
            </tr>
            </thead>
            <tbody id="set-rows">
            @foreach ($orders as $order)
                <tr>
                    <td class="k-cell--key"><a class="k-table__key k-num" title="{{ translate('order_details') }}" href="{{ route('admin.orders.details', ['id' => $order['id']]) }}">{{ $order->id }}</a></td>
                    <td class="k-cell--grows"><x-k.state :status="$order['order_status']">{{ translate(match ($order['order_status']) { 'processing' => 'packaging', 'failed' => 'Failed_To_Deliver', default => $order['order_status'] }) }}</x-k.state></td>
                    <td data-k-name="{{ translate('payment_method') }}">{{ translate($order['payment_method']) }}</td>
                    <td class="k-table__num" data-k-name="{{ translate('earning') }}">
                        <span class="k-earned-by__sum">
                            <b class="k-num">{{ orderMoney(order: $order, amount: $order->deliveryman_charge) }}</b>
                            @if($order['order_status'] == 'delivered' && $order['payment_status']=='paid')
                                <small>{{ translate('is_theirs_now') }}</small>
                            @else
                                <small class="is-waiting">{{ translate('is_theirs_once_delivered_and_paid') }}</small>
                            @endif
                        </span>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@else
    <x-k.empty scene="receipt" :title="translate('no_order_earned_them_anything_here')" :text="translate('an_order_earns_the_rider_their_fee_once_it_is_delivered_and_paid')" />
@endif
@if ($orders->total() > 0)
    <div class="k-pager">
        <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $orders->firstItem() }}–{{ $orders->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $orders->total() }}</span></span>
        <div>
            @if (isset($currentFilters))
                {!! $orders->appends([
                    'order_status' => $currentFilters['order_status'],
                    'payment_status' => $currentFilters['payment_status']
                ])->links() !!}
            @else
                {!! $orders->appends(request()->only('searchValue'))->links() !!}
            @endif
        </div>
    </div>
@endif
