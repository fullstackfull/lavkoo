{{-- A sale made at the shop's own till: the finished receipt runs out of the counter, what was handed over and given back stands beside its slot, and what can still be done lies on the desk under it. --}}
@extends('layouts.vendor.app')
@use('App\Models\User')

@section('title', translate('sale_at_the_till') . ' ' . $order['id'])

@push('css_or_js')
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-product.css') }}" rel="stylesheet">
@endpush

@php
    use App\Services\Marketplace\OpenDoors;
    use App\Services\Orders\FileOfAnOrder;
    use App\Services\Vendor\NextStepOfAParcel;
    use App\Utils\OrderManager;

    $sums = OrderManager::getOrderTotalPriceSummary(order: $order);
    $shippingAddress = $order['shipping_address_data'] ?? null;
    $hasAddress = !empty((array) $shippingAddress);
    $customer = $order->customer;
    $isKnown = $customer && $customer['email'] !== User::EMAIL_OF_THE_TILLS_OWN_ACCOUNT;
    // The server moves neither the status nor the payment of a sale that names nobody.
    $canMove = $order['is_guest'] || $customer;
    $next = $canMove ? app(NextStepOfAParcel::class)->of(order: $order) : null;
    $isNoted = $sums['paidAmount'] > 0;
    $mayWork = app(OpenDoors::class)->may('orders.manage');
@endphp

@section('content')
<x-k.area name="orders" script />
<x-k.area name="shop-day" script />
<div class="content container-fluid k-order k-slip" data-k-order>
    <section class="k-pane k-night k-stage k-slip__counter" aria-labelledby="k-slip-title">
        <header class="k-slip__head">
            <h1 id="k-slip-title">{{ translate('sale_at_the_till') }} <span class="k-num" dir="ltr">{{ $order['id'] }}</span></h1>
            <nav class="k-slip__others" aria-label="{{ translate('other_orders') }}">
                <a @class(['k-round k-round--small', 'is-off' => !$previousOrder]) @if ($previousOrder) href="{{ route('vendor.orders.details', [$previousOrder['id']]) }}" @else aria-disabled="true" @endif aria-label="{{ translate('earlier_sale') }}" data-k-tip="{{ translate('earlier_sale') }}"><x-k.icon name="chevron-start" :size="17" /></a>
                <a @class(['k-round k-round--small', 'is-off' => !$nextOrder]) @if ($nextOrder) href="{{ route('vendor.orders.details', [$nextOrder['id']]) }}" @else aria-disabled="true" @endif aria-label="{{ translate('later_sale') }}" data-k-tip="{{ translate('later_sale') }}"><x-k.icon name="chevron-end" :size="17" /></a>
            </nav>
            <time datetime="{{ $order['created_at'] }}">{{ dateForItsReaders($order['created_at'], 'l j F Y, g:i A') }}</time>
        </header>

        <div class="k-slip__till">
            <h2>{{ translate($order->payment_status == 'paid' ? 'what_came_into_the_till' : 'total') }}</h2>
            <p class="k-slip__sum k-num">{{ orderMoney(order: $order, amount: $sums['totalAmount']) }}</p>
            @if ($isNoted)
                <dl class="k-slip__cash">
                    <div><i class="k-slip__coins" aria-hidden="true"></i><dt>{{ translate('paid_amount') }}</dt><dd class="k-num">{{ orderMoney(order: $order, amount: $sums['paidAmount']) }}</dd></div>
                    <div>
                        <i class="k-slip__coins is-back" aria-hidden="true"></i><dt>{{ translate('change_amount') }}</dt>
                        <dd class="k-num">@if ($sums['changeAmount'] > 0){{ orderMoney(order: $order, amount: $sums['changeAmount']) }}@else<span>{{ translate('nothing_was_given_back') }}</span>@endif</dd>
                    </div>
                </dl>
            @elseif ($order->payment_status == 'paid')
                <p class="k-slip__unsaid">{{ translate('the_till_did_not_note_what_was_handed_over') }}</p>
            @endif
        </div>

        <footer>
            <a class="k-btn k-btn--primary" target="_blank" href="{{ route('vendor.orders.generate-invoice', [$order['id']]) }}"><x-k.icon name="print" :size="17" /> {{ translate('print_Invoice') }}</a>
            <span>{{ translate('orders_Served') }}: <b class="k-num">{{ $totalDelivered }}</b></span>
        </footer>
    </section>

    @include('vendor-views.pos.order._slip')

    <div class="k-slip__desk" role="group" aria-label="{{ translate('order_&_Shipping_Info') }}">
        <section class="k-slip__stands" aria-labelledby="k-stands-title">
            <header>
                <h2 class="k-order__title" id="k-stands-title">{{ translate('where_the_sale_stands') }}</h2>
                @include('vendor-views.order.partials._state', ['status' => $order->order_status])
            </header>
            <div class="k-slip__moves">
                @if ($next)
                    <button type="button" class="k-btn k-btn--primary" data-k-status="{{ $next['status'] }}">{{ $next['words'] }}</button>
                @endif
                <label class="k-order__status">
                    <span class="visually-hidden">{{ translate('change_order_status') }}</span>
                    <select name="order_status" id="order_status" class="status k-pick" data-id="{{ $order['id'] }}" data-k-tip="{{ translate('change_order_status') }}" @disabled(!$canMove)>
                        <option value="pending" @selected($order->order_status == 'pending')>{{ translate('pending') }}</option>
                        <option value="confirmed" @selected($order->order_status == 'confirmed')>{{ translate('confirmed') }}</option>
                        <option value="processing" @selected($order->order_status == 'processing')>{{ translate('packaging') }}</option>
                        @if($order?->shipping_responsibility == 'sellerwise_shipping' || $order->order_status == 'delivered')
                            <option value="out_for_delivery" @selected($order->order_status == 'out_for_delivery')>{{ translate('out_for_delivery') }}</option>
                            <option value="delivered" @selected($order->order_status == 'delivered')>{{ translate('delivered') }}</option>
                            <option value="returned" @selected($order->order_status == 'returned')>{{ translate('returned') }}</option>
                            <option value="failed" @selected($order->order_status == 'failed')>{{ translate('failed_to_deliver') }}</option>
                            <option value="canceled" @selected($order->order_status == 'canceled')>{{ translate('canceled') }}</option>
                        @elseif (NextStepOfAParcel::wasSoldOverTheCounter(order: $order) && in_array($order->order_status, ['pending', 'confirmed', 'processing'], true))
                            <option value="delivered">{{ translate('delivered') }}</option>
                            <option value="canceled">{{ translate('canceled') }}</option>
                        @elseif (!in_array($order->order_status, ['pending', 'confirmed', 'processing'], true))
                            <option value="{{ $order->order_status }}" selected disabled>{{ translate($order->order_status) }}</option>
                        @endif
                    </select>
                </label>
            </div>
            @if($order?->shipping_responsibility == 'inhouse_shipping' && $order->order_status != 'delivered')
                <p class="k-note">{{ translate('This_order_was_placed_with_the_inhouse_shipping_method_and_must_be_delivered_using_the_shipping_option_selected_by_the_customer_during_checkout.') }}</p>
            @endif
            <div class="k-order__paid">
                <div>
                    <b>{{ translate(str_replace('_', ' ', $order['payment_method'])) }}</b>
                    <span id="k-paid-name">{{ translate('payment_status') }}: {{ $order->payment_status == 'paid' ? translate('paid') : translate('unpaid') }}</span>
                </div>
                <label class="switcher payment-status-text {{ $order['payment_status'] == 'paid' ? 'payment-status-alert' : '' }}">
                    <input class="switcher_input payment-status" type="checkbox" name="status" data-id="{{ $order->id }}" value="{{ $order->payment_status }}" aria-labelledby="k-paid-name" @checked($order->payment_status == 'paid') @disabled($order->payment_status == 'paid' || !$canMove)>
                    <span class="switcher_control switcher_control_add {{ $order->payment_status == 'paid' ? 'checked' : 'unchecked' }}"></span>
                </label>
            </div>
            @if (!$canMove)
                <p class="k-note">{{ translate('a_sale_without_a_name_keeps_its_status') }}</p>
            @endif
            @php($isReferenceSaid = isset($order['transaction_ref']) && !in_array($order['payment_method'], ['cash_on_delivery', 'pay_by_wallet'], true) && !isset($order['offline_payments']))
            @php($reference = trim(str_replace('_', ' ', (string) $order['transaction_ref']) . ($order['payment_method'] === 'offline_payment' ? ' (' . $order['payment_by'] . ')' : '')))
            @php($isCodeSaid = getWebConfig('order_verification') && ($order['order_type'] == 'default_type' || !empty($order['delivery_man_id'])))
            @if (($isReferenceSaid && $reference !== '') || $isCodeSaid)
                <x-k.facts lines>
                    @if ($isReferenceSaid && $reference !== '')<div><dt>{{ translate('reference_Code') }}</dt><dd><bdi>{{ $reference }}</bdi></dd></div>@endif
                    @if ($isCodeSaid)<div><dt>{{ translate('order_verification_code') }}</dt><dd class="k-num" dir="ltr">{{ $order['verification_code'] }}</dd></div>@endif
                </x-k.facts>
            @endif
        </section>

        <section class="k-slip__buyer" aria-label="{{ translate('customer_information') }}">
            <span class="k-order__face">@if ($customer)<img src="{{ getStorageImages(path: $customer->image_full_url, type: 'backend-basic') }}" alt="">@else<x-k.icon name="user" :size="22" />@endif</span>
            <div>
                @if ($isKnown)
                    <b dir="auto">{{ $customer['f_name'] . ' ' . $customer['l_name'] }}</b>
                    <span>{{ translate('bought_at_the_till_before') }}: <b class="k-num">{{ $orderCount }}</b></span>
                @elseif ($customer || (int) $order['customer_id'] === 0)
                    <b>{{ translate('Walk-In-Customer') }}</b>
                    <span>{{ translate('the_sale_is_written_without_a_name') }}</span>
                @else
                    <b>{{ translate('no_customer_found') }}</b>
                @endif
            </div>
            @if ($isKnown)
                @if ($customer['phone'])<a class="k-round" href="tel:{{ $customer['phone'] }}" aria-label="{{ translate('phone') }} {{ $customer['phone'] }}" data-k-tip="{{ $customer['phone'] }}"><x-k.icon name="phone" :size="17" /></a>@endif
                @if ($customer['email'])<a class="k-round" href="mailto:{{ $customer['email'] }}" aria-label="{{ translate('email') }} {{ $customer['email'] }}" data-k-tip="{{ $customer['email'] }}"><x-k.icon name="mail" :size="17" /></a>@endif
            @endif
        </section>

        @if($order?->shipping_responsibility == 'sellerwise_shipping' && ($physicalProduct ?? false))
            <details class="k-slip__home" @if ($hasAddress || $order->delivery_type) open @endif>
                <summary><x-k.icon name="truck" :size="20" /> <span>{{ translate('take_it_home_with_a_rider') }}</span> <x-k.icon name="chevron-down" :size="17" /></summary>
                @include('vendor-views.order.partials.details._courier')
            </details>
        @endif
        @if ($hasAddress)
            <section class="k-order__label k-slip__address" aria-label="{{ translate('shipping_address') }}">
                @include('vendor-views.order.partials.details._address', ['copy' => $shippingAddress, 'heading' => translate('shipping_address'), 'window' => null])
            </section>
        @endif
    </div>
</div>

@foreach ($order->details as $detail)
    @if ((json_decode((string) $detail->product_details, true)['digital_product_type'] ?? '') == 'ready_after_sell')
        @include('vendor-views.order.partials.details._file-window')
    @endif
@endforeach
@if($order?->shipping_responsibility == 'sellerwise_shipping' && ($physicalProduct ?? false))
    @include('vendor-views.order.partials.details._company-window')
    @if ($order->order_status != 'delivered')
        @include('vendor-views.order.partials.details._riders', ['file' => app(FileOfAnOrder::class)])
    @endif
@endif

<span id="payment-status-message" data-title="{{ translate('confirm_payments_before_change_the_status') }}" data-message="{{ asked(translate('you_want_to_change_this_payment_status')) }}"></span>
<span id="payment-status-alert-message" data-message="{{ translate('you_can_not_change_the_payment_status_after_paid') }}"></span>
<span id="message-status-title-text" data-text="{{ asked(translate("are_you_sure_change_this")) }}"></span>
<span id="message-status-subtitle-text" data-text="{{ translate("you_will_not_be_able_to_revert_this") }}!"></span>
<span id="message-status-confirm-text" data-text="{{ translate("yes_change_it") }}!"></span>
<span id="message-status-cancel-text" data-text="{{ translate("cancel") }}"></span>
@include('partials._are-the-goods-fit-for-sale')
<span id="message-status-success-text" data-text="{{ translate("status_change_successfully") }}"></span>
<span id="order-status-url" data-url="{{ route('vendor.orders.status') }}"></span>
<span id="payment-status-url" data-url="{{ route('vendor.orders.payment-status') }}"></span>
<span id="message-deliveryman-add-success-text" data-text="{{ translate("delivery_man_successfully_assigned") }}"></span>
<span id="message-deliveryman-add-error-text" data-text="{{ translate("deliveryman_can_not_assign_in_this_order") }}"></span>
<span id="message-deliveryman-add-invalid-text" data-text="{{ translate("add_valid_data") }}"></span>
<span id="message-deliveryman-charge-success-text" data-text="{{ translate("deliveryman_charge_add_successfully") }}"></span>
<span id="message-deliveryman-charge-error-text" data-text="{{ translate("failed_to_add_deliveryman_charge") }}"></span>
<span id="message-deliveryman-charge-invalid-text" data-text="{{ translate("add_valid_data") }}"></span>
<span id="deliveryman-charge-alert-message" data-message="{{ translate('when_order_status_delivered_you_can`t_update_the_delivery_man_incentive').'.' }}"></span>
<span id="delivery-type" data-type="{{ $order->delivery_type }}"></span>
<span id="add-delivery-man-url" data-url="{{url('/vendor/orders/add-delivery-man/'.$order['id'])}}/"></span>
<span id="add-date-update-url" data-url="{{route('vendor.orders.amount-date-update')}}"></span>
<span id="amount-cannot-be-empty-message" data-message="{{ translate('Amount_cannot_be_empty_or_zero') }}"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf-worker.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/multiple-document-upload.js') }}"></script>
    <script src="{{dynamicAsset(path:  'public/assets/back-end/js/vendor/order.js')}}"></script>
@endpush
