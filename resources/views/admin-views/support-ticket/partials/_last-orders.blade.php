{{-- The last orders of whoever writes: number, day, where it stands and what it came to. Expects `orders` and `mayOpenOrders`. --}}
<ul class="k-parley__orders">
    @foreach ($orders as $order)
        <li>
            <span class="k-parley__order">
                @if ($mayOpenOrders)<a class="k-num" href="{{ route('admin.orders.details', ['id' => $order['id']]) }}">{{ $order['id'] }}</a>@else<b class="k-num">{{ $order['id'] }}</b>@endif
                <small>{{ dateForItsReaders($order['created_at'], 'j M') }}</small>
            </span>
            <span class="k-num">{{ orderMoney(order: $order, amount: $order['order_amount']) }}</span>
            <x-k.state :status="$order['order_status']">{{ translate($order['order_status'] === 'processing' ? 'packaging' : ($order['order_status'] === 'failed' ? 'failed_to_deliver' : str_replace('_', ' ', $order['order_status']))) }}</x-k.state>
        </li>
    @endforeach
</ul>
