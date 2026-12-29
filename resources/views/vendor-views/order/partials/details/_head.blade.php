@use('App\Models\User')
{{-- Which order it is, whose, and how far it has come. Expects $order, $shippingAddress, $orderCount, the neighbours, $isOrderEditable, $mayWork and $sellerTimeline. --}}
@php
    $moments = $order->orderStatusHistory->sortBy('id')->pluck('created_at', 'status')->all() + ['pending' => $order['created_at']];
@endphp
<header class="k-packs__head">
    <div class="k-packs__name">
        <h1><small>{{ translate('Order') }}</small> <span class="k-num">{{ $order['id'] }}</span></h1>
        <nav class="k-order__beside" aria-label="{{ translate('orders') }}">
            <a @class(['k-round', 'is-off' => !$previousOrder]) @if ($previousOrder) href="{{ route('vendor.orders.details', [$previousOrder['id']]) }}" @else aria-disabled="true" @endif aria-label="{{ translate('previous') }}" data-k-tip="{{ translate('previous') }}"><x-k.icon name="chevron-start" :size="18" directional /></a>
            <a @class(['k-round', 'is-off' => !$nextOrder]) @if ($nextOrder) href="{{ route('vendor.orders.details', [$nextOrder['id']]) }}" @else aria-disabled="true" @endif aria-label="{{ translate('next') }}" data-k-tip="{{ translate('next') }}"><x-k.icon name="chevron-end" :size="18" directional /></a>
        </nav>
    </div>

    <div class="k-packs__tools">
        @if (isset($order->verificationImages) && $order->verification_status ==1)
            <button type="button" class="k-btn k-btn--ghost" data-toggle="modal" data-target="#order_verification_modal"><x-k.icon name="shield-check" :size="17" /> {{translate('order_verification')}}</button>
        @endif
        @if ($mayWork)
            @if($isOrderEditable['status'] === true)
                <button type="button" class="k-btn k-btn--ghost" data-toggle="modal" data-target="#confirm-edit-order-modal"><x-k.icon name="edit" :size="17" /> {{ translate('Edit_Products') }}</button>
            @else
                <button type="button" class="k-btn k-btn--ghost is-off" data-k-tip="{{ $isOrderEditable['message'] }}" aria-disabled="true"><x-k.icon name="edit" :size="17" /> {{ translate('Edit_Products') }}</button>
            @endif
        @endif
        <a class="k-btn k-btn--ghost" target="_blank" rel="noopener" href="{{ route('vendor.orders.generate-invoice', [$order['id']]) }}"><x-k.icon name="print" :size="17" /> {{ translate('print__Invoice') }}</a>
        @if ($mayWork)
            <label class="k-order__status">
                <span class="visually-hidden">{{translate('change_order_status')}}</span>
                <select name="order_status" id="order_status" class="status k-pick" data-id="{{$order['id']}}" data-k-tip="{{translate('change_order_status')}}">
                    <option value="pending" {{$order->order_status == 'pending'?'selected':''}}>{{translate('pending')}}</option>
                    <option value="confirmed" {{$order->order_status == 'confirmed'?'selected':''}}>{{translate('confirmed')}}</option>
                    <option value="processing" {{$order->order_status == 'processing'?'selected':''}}>{{translate('packaging')}}</option>
                    @if($order?->shipping_responsibility == 'sellerwise_shipping')
                        <option value="out_for_delivery" {{$order->order_status == 'out_for_delivery'?'selected':''}}>{{translate('out_for_delivery')}}</option>
                        <option value="delivered" {{$order->order_status == 'delivered'? 'selected':''}}>{{translate('delivered')}}</option>
                        <option value="returned" {{$order->order_status == 'returned'?'selected':''}}>{{translate('returned')}}</option>
                        <option value="failed" {{$order->order_status == 'failed'?'selected':''}}>{{translate('failed_to_deliver')}}</option>
                        <option value="canceled" {{$order->order_status == 'canceled'?'selected':''}}>{{translate('canceled')}}</option>
                    @elseif(!in_array($order->order_status, ['pending', 'confirmed', 'processing'], true))
                        <option value="{{ $order->order_status }}" selected disabled>{{ translate($order->order_status == 'failed' ? 'failed_to_deliver' : $order->order_status) }}</option>
                    @endif
                </select>
            </label>
        @endif
    </div>

    <p class="k-order__when">
        <time datetime="{{ $order['created_at'] }}">{{ dateForItsReaders($order['created_at'], 'l j F Y, g:i A') }}</time>
        @if($order?->edited_status == 1)<x-k.badge tone="info" :dot="false">{{ translate('Edited') }}</x-k.badge>@endif
        @include('vendor-views.order.partials._state', ['status' => $order['order_status']])
    </p>

    <div class="k-order__buyer">
        @if(!$order->is_guest && $order->customer)
            <span class="k-order__face"><img src="{{ getStorageImages(path: $order->customer->image_full_url , type: 'backend-basic') }}" alt="" width="46" height="46"></span>
            <div>
                <b class="k-order__who" dir="auto">{{ nameForItsReaders($order->customer['f_name'].' '.$order->customer['l_name']) }}</b>
                @if($order?->customer?->email !== User::EMAIL_OF_THE_TILLS_OWN_ACCOUNT)
                    <span class="k-order__known">{{translate('orders')}}: <b class="k-num">{{ $orderCount }}</b></span>
                @endif
            </div>
            @if($order?->customer?->email !== User::EMAIL_OF_THE_TILLS_OWN_ACCOUNT)
                <a class="k-round" href="tel:{{$order->customer['phone']}}" aria-label="{{ translate('Phone') }} {{$order->customer['phone']}}" data-k-tip="{{$order->customer['phone']}}"><x-k.icon name="phone" :size="18" /></a>
                <a class="k-round" href="mailto:{{$order->customer['email']}}" aria-label="{{ translate('email') }} {{$order->customer['email']}}" data-k-tip="{{$order->customer['email']}}"><x-k.icon name="mail" :size="18" /></a>
            @endif
        @else
            <span class="k-order__face"><x-k.icon name="user" :size="22" /></span>
            <div>
                <b class="k-order__who" dir="auto">{{ ($shippingAddress->contact_person_name ?? null) ?: translate($order->is_guest ? 'guest_customer' : 'no_customer_found') }}</b>
                @if ($order->is_guest)<span class="k-order__known">{{ translate('guest_customer') }}</span>@endif
            </div>
        @endif
    </div>

    <x-k.stages class="k-packs__stages" :status="$order['order_status']" :moments="$moments" />
</header>
