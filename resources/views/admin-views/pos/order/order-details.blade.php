{{-- A sale made at the till: its receipt lies on the counter as it was handed over, and beside it stands what can still be done with the sale. --}}
@extends('layouts.admin.app')
@use('App\Models\User')

@section('title', translate('sale_at_the_till') . ' ' . $order['id'])

@php
    use App\Services\Orders\FileOfAnOrder;
    use App\Services\Storefront\StorefrontChoice;
    use App\Services\Vendor\NextStepOfAParcel;

    $file = app(FileOfAnOrder::class);
    $next = $file->road(order: $order, isOnlyFiles: (bool) $isOrderOnlyDigital)['next'];
    if ($next && NextStepOfAParcel::wasSoldOverTheCounter(order: $order)) {
        $next = 'delivered';
    }
    $shippingAddress = $order['shipping_address_data'] ?? null;
    $hasAddress = !empty((array) $shippingAddress);
    $shopOfTheSale = $order->seller_is === 'admin' ? null : $order->seller?->shop;
    $customer = $order->customer;
    $isKnown = $customer && $customer['email'] !== User::EMAIL_OF_THE_TILLS_OWN_ACCOUNT;
    // The server moves neither the status nor the payment of a sale that names nobody.
    $canMove = $order['is_guest'] || $customer;
    $isPaid = $order->payment_status === 'paid';
    $names = [
        'pending' => translate('pending'), 'confirmed' => translate('confirmed'), 'processing' => translate('packaging'), 'out_for_delivery' => translate('out_for_delivery'),
        'delivered' => translate('delivered'), 'returned' => translate('returned'), 'failed' => translate('failed_to_Deliver'), 'canceled' => translate('canceled'),
    ];
    $steps = [
        'confirmed' => ['check', translate('confirm_the_order')], 'processing' => ['catalog', translate('start_packing')],
        'out_for_delivery' => ['truck', translate('hand_to_the_courier')], 'delivered' => ['check', translate('confirm_the_delivery')],
    ];
    $tone = match ($order->order_status) { 'delivered', 'confirmed' => 'success', 'pending' => 'info', 'processing', 'out_for_delivery' => 'warning', default => 'danger' };
    $isReferenceSaid = isset($order['transaction_ref']) && !in_array($order['payment_method'], ['cash_on_delivery', 'pay_by_wallet'], true) && !isset($order['offline_payments']);
    $reference = trim(str_replace('_', ' ', (string) $order['transaction_ref']) . ($order['payment_method'] === 'offline_payment' ? ' (' . $order['payment_by'] . ')' : ''));
    $isCodeSaid = getWebConfig('order_verification') && ($order['order_type'] === 'default_type' || !empty($order['delivery_man_id']));
@endphp

@section('content')
<x-k.area name="orders" script />
<x-k.area name="till" script />
<div class="content container-fluid k-order k-sale" data-k-order>
    <header class="k-sale__head">
        <div>
            <h1>{{ translate('sale_at_the_till') }} <span class="k-num" dir="ltr">{{ $order['id'] }}</span></h1>
            <p>
                <time datetime="{{ $order['created_at'] }}">{{ dateForItsReaders($order['created_at'], 'l j F Y, g:i A') }}</time>
                @if (StorefrontChoice::isTold(country: $order['storefront_country']))<span class="k-sale__market"><x-k.flag :market="$order['storefront_country']" size="18" /> {{ StorefrontChoice::nameOf(country: $order['storefront_country']) }}</span>@endif
            </p>
        </div>
        <nav aria-label="{{ translate('other_orders') }}">
            <a @class(['k-round', 'is-off' => !$previousOrder]) @if ($previousOrder) href="{{ route('admin.orders.details', [$previousOrder['id']]) }}" @else aria-disabled="true" @endif aria-label="{{ translate('earlier_sale') }}" data-k-tip="{{ translate('earlier_sale') }}"><x-k.icon name="chevron-start" :size="18" directional /></a>
            <a @class(['k-round', 'is-off' => !$nextOrder]) @if ($nextOrder) href="{{ route('admin.orders.details', [$nextOrder['id']]) }}" @else aria-disabled="true" @endif aria-label="{{ translate('later_sale') }}" data-k-tip="{{ translate('later_sale') }}"><x-k.icon name="chevron-end" :size="18" directional /></a>
        </nav>
    </header>

    <div class="k-sale__counter">
        <section class="k-sale__top" aria-label="{{ translate('the_sale') }}">
            <div class="k-sale__paper" id="printableArea">
                @include('admin-views.pos.order.invoice', ['isOnlyRead' => true, 'shopOfTheSale' => $shopOfTheSale])
            </div>
            <footer>
                <button type="button" class="k-sale__lamp" data-k-prints="#printableArea"><x-k.icon name="print" :size="19" /> {{ translate('print_the_receipt') }}</button>
                <a class="k-sale__paperlink" target="_blank" rel="noopener" href="{{ route('admin.orders.generate-invoice', [$order['id']]) }}"><x-k.icon name="file" :size="18" /> {{ translate('the_a4_invoice') }}</a>
            </footer>
        </section>

        <div class="k-sale__told">
            <section class="k-sale__taken" aria-labelledby="k-taken-title">
                <h2 id="k-taken-title">{{ translate('what_was_taken') }}</h2>
                <ul>
                    @foreach ($order->details as $detail)
                        @php($isGone = $detail->productAllStatus === null)
                        @php($sold = json_decode((string) $detail->product_details, true))
                        @if ($sold)
                            <li @class(['is-gone' => $isGone])>
                                <a target="_blank" href="{{ route('admin.products.view', ['addedBy' => $sold['added_by'] === 'seller' ? 'vendor' : 'in-house', 'id' => $sold['id']]) }}">
                                    <span class="k-ledge__arch"><img src="{{ getStorageImages(path: $detail->productAllStatus?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="150" height="150" loading="lazy"></span>
                                    <span class="k-sale__board" aria-hidden="true"></span>
                                    <span class="k-ledge__name" dir="auto">{{ $detail->productAllStatus?->nameForItsReader() ?? $sold['name'] }}</span>
                                </a>
                                <p>@if ($detail->variant)<bdi>{{ $detail->variant }}</bdi> @endif<b class="k-num" aria-label="{{ translate('Qty') }} {{ $detail->qty }}">× {{ $detail->qty }}</b></p>
                                @if ($isGone)<small>{{ translate('This_product_has_been_deleted') }}</small>@endif
                                @if (($sold['digital_product_type'] ?? null) === 'ready_after_sell')
                                    <button type="button" class="k-btn k-btn--{{ $detail->digital_file_after_sell ? 'secondary' : 'primary' }} k-btn--sm" data-bs-toggle="modal" data-bs-target="#fileUploadModal-{{ $detail->id }}">
                                        <x-k.icon :name="$detail->digital_file_after_sell ? 'check' : 'file'" :size="15" /> {{ translate($detail->digital_file_after_sell ? 'the_file_is_with_the_customer' : 'upload_the_file_of_the_customer') }}
                                    </button>
                                @endif
                            </li>
                        @endif
                    @endforeach
                </ul>
            </section>

            <section class="k-sale__stands" aria-labelledby="k-stands-title">
                <header>
                    <h2 id="k-stands-title">{{ translate('where_the_sale_stands') }}</h2>
                    <x-k.badge :tone="$tone">{{ $names[$order->order_status] ?? translate($order->order_status) }}</x-k.badge>
                </header>
                <div class="k-sale__moves">
                    @if ($next && $canMove)
                        <button type="button" class="k-btn k-btn--primary" data-k-status="{{ $next }}"><x-k.icon :name="$steps[$next][0]" :size="17" /> {{ $steps[$next][1] }}</button>
                    @endif
                    <label class="k-order__status">
                        <span class="visually-hidden">{{ translate('change_order_status') }}</span>
                        <select name="order_status" id="order_status" class="status k-pick" data-id="{{ $order['id'] }}" data-k-tip="{{ translate('change_order_status') }}" @disabled(!$canMove)>
                            @foreach ($names as $status => $name)
                                <option value="{{ $status }}" @selected($order->order_status === $status)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="k-order__paid">
                    <div>
                        <b>{{ translate(str_replace('_', ' ', $order['payment_method'])) }}</b>
                        <span id="k-paid-name">{{ translate('payment_status') }}: {{ translate($isPaid ? 'paid' : 'unpaid') }}</span>
                    </div>
                    <label class="switcher payment-status-text">
                        <input class="switcher_input payment-status" type="checkbox" name="status" data-id="{{ $order->id }}" value="{{ $order->payment_status }}" aria-labelledby="k-paid-name" @checked($isPaid) @disabled(!$canMove)>
                        <span class="switcher_control switcher_control_add {{ $isPaid ? 'checked' : 'unchecked' }}"></span>
                    </label>
                </div>
                @if (!$canMove)
                    <p class="k-note">{{ translate('a_sale_without_a_name_keeps_its_status') }}</p>
                @endif
                @if (($isReferenceSaid && $reference !== '') || $isCodeSaid)
                    <x-k.facts lines>
                        @if ($isReferenceSaid && $reference !== '')<div><dt>{{ translate('reference_Code') }}</dt><dd><bdi>{{ $reference }}</bdi></dd></div>@endif
                        @if ($isCodeSaid)<div><dt>{{ translate('order_verification_code') }}</dt><dd class="k-num" dir="ltr">{{ $order['verification_code'] }}</dd></div>@endif
                    </x-k.facts>
                @endif
            </section>

            <section class="k-sale__people">
                <div class="k-sale__one">
                    <h2>{{ translate('customer') }}</h2>
                    @if ($customer)
                        <span class="k-sale__face"><img src="{{ getStorageImages(path: $customer->image_full_url, type: 'backend-basic') }}" alt="" width="54" height="54"></span>
                        <div>
                            @if ($isKnown)
                                <a class="k-sale__who" target="_blank" href="{{ route('admin.customer.view', ['user_id' => $customer['id']]) }}"><bdi>{{ $customer['f_name'] . ' ' . $customer['l_name'] }}</bdi></a>
                                <span>{{ translate('bought_at_the_till_before') }}: <b class="k-num">{{ $orderCount }}</b></span>
                                <a class="k-num" dir="ltr" href="tel:{{ $customer['phone'] }}">{{ $customer['phone'] }}</a>
                                <a dir="ltr" href="mailto:{{ $customer['email'] }}">{{ $customer['email'] }}</a>
                            @else
                                <b class="k-sale__who">{{ translate('Walk-In-Customer') }}</b>
                                <span>{{ translate('the_sale_is_written_without_a_name') }}</span>
                            @endif
                        </div>
                    @else
                        <span class="k-sale__face"><x-k.icon name="user" :size="24" /></span>
                        <div>
                            @if ((int) $order['customer_id'] === 0)
                                <b class="k-sale__who">{{ translate('Walk-In-Customer') }}</b>
                                <span>{{ translate('the_sale_is_written_without_a_name') }}</span>
                            @else
                                <b class="k-sale__who">{{ translate('no_customer_found') }}</b>
                            @endif
                        </div>
                    @endif
                </div>
                <div class="k-sale__one">
                    <h2>{{ translate('sold_by') }}</h2>
                    @if ($order->seller_is === 'admin')
                        <span class="k-sale__face"><img src="{{ getStorageImages(path: getInHouseShopConfig(key: 'image_full_url'), type: 'shop') }}" alt="" width="54" height="54"></span>
                        <div>
                            <a class="k-sale__who" target="_blank" href="{{ route('admin.business-settings.inhouse-shop') }}"><bdi>{{ getInHouseShopConfig(key: 'name') }}</bdi></a>
                            <span>{{ translate('orders_Served') }}: <b class="k-num">{{ $totalDelivered }}</b></span>
                        </div>
                    @elseif ($shopOfTheSale)
                        <span class="k-sale__face"><img src="{{ getStorageImages(path: $shopOfTheSale->image_full_url, type: 'backend-basic') }}" alt="" width="54" height="54"></span>
                        <div>
                            <a class="k-sale__who" target="_blank" href="{{ route('admin.vendors.view', ['id' => $order->seller->id]) }}"><bdi>{{ $shopOfTheSale->name }}</bdi></a>
                            <span>{{ translate('orders_Served') }}: <b class="k-num">{{ $totalDelivered }}</b></span>
                            <a class="k-num" dir="ltr" href="tel:{{ $shopOfTheSale->contact }}">{{ $shopOfTheSale->contact }}</a>
                            <span><bdi>{{ $shopOfTheSale->address }}</bdi></span>
                        </div>
                    @else
                        <span class="k-sale__face"><x-k.icon name="store" :size="24" /></span>
                        <div><b class="k-sale__who">{{ translate('no_shop_found') }}</b></div>
                    @endif
                </div>
            </section>

            @if ($physicalProduct ?? false)
                <details class="k-sale__out" @if ($hasAddress || $order->delivery_type) open @endif>
                    <summary><x-k.icon name="truck" :size="20" /> <span>{{ translate('take_it_home_with_a_rider') }}</span> <x-k.icon name="chevron-down" :size="17" /></summary>
                    <div @class(['k-sale__way', 'has-label' => $hasAddress])>
                        @if ($hasAddress)
                            <section class="k-order__label" aria-label="{{ translate('shipping_address') }}">
                                @include('admin-views.order.partials.details._label', ['copy' => $shippingAddress, 'heading' => translate('shipping_address'), 'drawer' => null])
                            </section>
                        @endif
                        @include('admin-views.order.partials.details._courier')
                    </div>
                </details>
            @endif
        </div>
    </div>
</div>

@foreach ($order->details as $detail)
    @if ((json_decode((string) $detail->product_details, true)['digital_product_type'] ?? null) === 'ready_after_sell')
        @include('admin-views.order.partials.details._file-window', ['isSoldAtTheTill' => true])
    @endif
@endforeach
@if ($physicalProduct ?? false)
    @include('admin-views.order.partials.details._company-window')
    @if (getWebConfig(name: 'delivery_syria')['status'] ?? false)
        @include('admin-views.order._delivery-syria-dispatch-modal')
    @endif
    @if ($order->order_status !== 'delivered')
        @include('admin-views.order.partials.details._riders')
    @endif
@endif

<span id="message-status-title-text" data-named="{{ translate('shall_the_status_of_the_order_become') }}" data-text="{{ asked(translate('are_you_sure_change_this')) }}"></span>
<span id="message-status-subtitle-text" data-text="{{ translate('you_will_not_be_able_to_revert_this') }}!"></span>
<span id="message-status-confirm-text" data-text="{{ translate('yes_change_it') }}!"></span>
<span id="message-status-cancel-text" data-text="{{ translate('cancel') }}"></span>
<span id="message-status-success-text" data-text="{{ translate('status_change_successfully') }}"></span>
<span id="payment-status-message" data-title="{{ translate('confirm_payments_before_change_the_status') . '.' }}" data-message="{{ asked(translate('you_want_to_change_this_payment_status')) }}"></span>
<span id="order-status-url" data-url="{{ route('admin.orders.status') }}"></span>
@include('admin-views.order.partials._why-this-order-is-cancelled')
@include('partials._are-the-goods-fit-for-sale')
<span id="payment-status-url" data-url="{{ route('admin.orders.payment-status') }}"></span>
<span id="add-delivery-man-url" data-url="{{ url('/admin/orders/add-delivery-man/' . $order['id']) }}/"></span>
<span id="message-deliveryman-add-success-text" data-text="{{ translate('delivery_man_successfully_assigned') }}"></span>
<span id="message-deliveryman-add-error-text" data-text="{{ translate('deliveryman_can_not_assign_in_this_order') }}"></span>
<span id="message-deliveryman-add-invalid-text" data-text="{{ translate('add_valid_data') }}"></span>
<span id="message-deliveryman-charge-success-text" data-text="{{ translate('deliveryman_charge_added_successfully') }}"></span>
<span id="message-deliveryman-charge-error-text" data-text="{{ translate('deliveryman_charge_can_not_add_in_this_order') }}"></span>
<span id="message-deliveryman-charge-invalid-text" data-text="{{ translate('add_valid_data') }}"></span>
<span id="deliveryman-charge-alert-message" data-message="{{ translate('when_order_status_delivered_you_can`t_update_the_delivery_man_incentive') . '.' }}"></span>
<span id="amount-cannot-be-empty-message" data-message="{{ translate('Amount_cannot_be_empty_or_zero') }}"></span>
<span id="add-date-update-url" data-url="{{ route('admin.orders.amount-date-update') }}"></span>
<span id="delivery-type" data-type="{{ $order->delivery_type }}"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/printThis/printThis.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf-worker.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/multiple-document-upload.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/order.js') }}"></script>
@endpush
