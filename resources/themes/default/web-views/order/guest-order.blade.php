{{-- A guest and their order after the code: to call it off, to send something of it back, and to follow what was sent. Expects $order, $isOpen, $sentTo, $mayBeCalledOff, $requests and $told. --}}
@extends('layouts.front-end.app')

@section('title', translate('order') . ' #' . $order->id)

@section('content')
    <x-lk.area name="orders" script />
    <div class="container py-2 py-md-4 lk-orders-page">
        <x-lk.trail :to="[translate('track_order') => route('track-order.index'), translate('order') . ' #' . $order->id => null]" />
        <x-lk.page-head :title="translate('order') . ' #' . $order->id" :text="$isOpen ? translate('call_it_off_or_send_something_back') : translate('enter_the_code_we_sent_you')" />
        <div class="lk-guest">
            @unless ($isOpen)
                <section class="lk-pane lk-guest__code">
                    <form action="{{ route('guest-order.open', ['id' => $order->id]) }}" method="post">
                        @csrf
                        <x-lk.field :label="translate('the_code')" for="guest-code" :hint="$sentTo ? translate('it_went_to') . ' ' . implode(' · ', $sentTo) : null" needed>
                            <input type="text" id="guest-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>
                        </x-lk.field>
                        <button type="submit" class="lk-btn is-main">{{ translate('open_the_order') }}</button>
                    </form>
                </section>
            @else
                @if ($mayBeCalledOff)
                    <section class="lk-pane lk-guest__off">
                        <p>{{ translate('the_shop_has_not_started_on_this_order_yet') }}</p>
                        <form action="{{ route('guest-order.call-off', ['id' => $order->id]) }}" method="post">
                            @csrf
                            <button type="submit" class="lk-btn is-back">{{ translate('cancel_order') }}</button>
                        </form>
                    </section>
                @endif
                @foreach ($order->details as $order_details)
                    @php
                        $refundDetailsSummery = \App\Utils\OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $order_details->id);
                        $mayGoBack = $order->order_status === 'delivered' && app(\App\Services\Refund\PiecesOfALine::class)->left($order_details) > 0
                            && \App\Services\Refund\WhenACustomerMayAskForARefund::daysOf($order_details) > 0
                            && \App\Services\Refund\WhenACustomerMayAskForARefund::whyNot(order: $order, line: $order_details) === null;
                    @endphp
                    <section class="lk-pane lk-guest__line">
                        @foreach ($requests[$order_details->id] ?? [] as $refund)
                            @include('web-views.users-profile.orders._return', ['told' => $told[$order_details->id][$loop->index], 'isAGuest' => true])
                        @endforeach
                        @if ($mayGoBack)
                            @unless ($requests->has($order_details->id))@include('web-views.users-profile.orders._piece', ['detail' => $order_details])@endunless
                            <details>
                                <summary class="lk-btn">{{ translate('give_it_back') }}</summary>
                                <form action="{{ route('guest-order.send-back', ['id' => $order->id]) }}" method="post" enctype="multipart/form-data" class="lk-gives-back">
                                    @csrf
                                    <input type="hidden" name="order_details_id" value="{{ $order_details->id }}">
                                    <div class="lk-giveback">@include('web-views.users-profile.orders._giveback', ['id' => $order_details->id, 'isAGuest' => true])</div>
                                    <div class="lk-giveback__send"><button type="submit" class="lk-btn is-main">{{ translate('send_request') }}</button></div>
                                </form>
                            </details>
                        @elseif (!$requests->has($order_details->id))
                            @include('web-views.users-profile.orders._piece', ['detail' => $order_details])
                            <p>{{ $order->order_status === 'delivered' ? translate('this_item_cannot_be_returned_here_so_ask_the_shop') : translate('it_can_be_sent_back_after_it_arrives') }}</p>
                        @endif
                    </section>
                @endforeach
            @endunless
        </div>
    </div>
@endsection
