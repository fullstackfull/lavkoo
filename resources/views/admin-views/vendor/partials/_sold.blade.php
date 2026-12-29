{{-- One order of a shop. Expects `order`, `money` (its sum, written), `names` (the words of the places on the road). --}}
@php
    $page = route('admin.vendors.order-details', ['order_id' => $order['id'], 'vendor_id' => $order['seller_id']]);
@endphp
<tr data-k-side="{{ route('admin.orders.quick-view', ['id' => $order['id']]) }}" data-k-side-page="{{ $page }}" data-k-side-title="{{ translate('order') }} {{ $order['id'] }}" data-k-side-name="{{ $order['id'] }}">
    <td class="k-cell--key">
        <span class="k-row k-row--tight">
            <a class="k-table__key k-num" href="{{ $page }}">{{ $order['id'] }}</a>
            @if ($order->order_type == 'POS')<x-k.badge tone="dark" :dot="false">{{ translate('POS') }}</x-k.badge>@endif
            @if($order->edited_status == 1)<x-k.badge tone="info">{{ translate('Edited') }}</x-k.badge>@endif
        </span>
        <time class="k-table__under" datetime="{{ $order['created_at'] }}">{{ dateForItsReaders($order['created_at'], 'j M Y, g:i A') }}</time>
    </td>
    <td class="k-cell--grows">
        @if($order->is_guest)
            {{translate('guest_customer')}}
        @elseif($order->customer_id == 0)
            {{ translate('Walk-In-Customer') }}
        @else
            @if($order->customer)
                <a class="k-sold__who" dir="auto" href="{{route('admin.customer.view',['user_id'=>$order['customer_id']])}}">{{$order->customer['f_name'].' '.$order->customer['l_name']}}</a>
                <span class="k-table__under"><a dir="ltr" href="tel:{{ $order->customer['phone'] }}">{{ $order->customer['phone'] }}</a></span>
            @else
                <x-k.badge tone="danger">{{translate('invalid_customer_data')}}</x-k.badge>
            @endif
        @endif
    </td>
    <td class="k-cell--state"><x-k.state :status="$order['order_status']">{{ $names[$order['order_status']] ?? $order['order_status'] }}</x-k.state></td>
    <td class="k-table__num">
        <b class="k-num">{{ $money }}</b>
        @if ($order->payment_status == 'paid')<span class="k-pay is-paid">{{ translate('paid') }}</span>@else<span class="k-pay">{{ translate('unpaid') }}</span>@endif
        @if($order->edited_status == 1 && $order?->latestEditHistory?->order_due_payment_status == 'unpaid' && $order?->latestEditHistory?->order_due_payment_method != "offline_payment" && $order?->latestEditHistory?->order_due_payment_method != "cash_on_delivery" && $order?->latestEditHistory?->order_due_amount > 0)
            <small class="k-sold__open">{{ translate('customer_will_pay_due_the_amount') }}</small>
        @elseif($order->edited_status == 1 && $order?->latestEditHistory?->order_return_payment_status == 'pending' && $order?->latestEditHistory?->order_return_amount > 0)
            <small class="k-sold__open">{{ translate('you_need_to_return_the_excess_amount_to_the_customer.') }}</small>
        @endif
    </td>
    <td class="k-cell--do">
        <div class="k-table__actions">
            @if($order->edited_status == 1 && $order?->edit_return_amount > 0)
                <button type="button" class="k-round k-round--small" title="{{ translate('Return_Amount') }}" aria-label="{{ translate('Return_Amount') }} {{ $order['id'] }}" data-bs-toggle="modal" data-bs-target="#returnDueAmountModal-{{$order['id']}}"><x-k.icon name="refresh" :size="17" /></button>
            @endif
            <a class="k-round k-round--small" target="_blank" title="{{ translate('invoice') }}" aria-label="{{ translate('invoice') }} {{ $order['id'] }}" href="{{ route('admin.orders.generate-invoice', [$order['id']]) }}"><x-k.icon name="receipt" :size="17" /></a>
            <a class="k-round k-round--small" title="{{ translate('view') }}" aria-label="{{ translate('view') }} {{ $order['id'] }}" href="{{ $page }}"><x-k.icon name="eye" :size="17" /></a>
        </div>
    </td>
</tr>
