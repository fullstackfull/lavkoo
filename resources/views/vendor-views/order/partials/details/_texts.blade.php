{{-- What vendor/order.js and order-edit.js say and where they send it. An address without a place opens its map where the platform is at home. --}}
@php($shippingMap = \App\Services\Storefront\WhereAMapOpens::at($shippingAddress->latitude ?? null, $shippingAddress->longitude ?? null))
@php($billingMap = \App\Services\Storefront\WhereAMapOpens::at($billing->latitude ?? null, $billing->longitude ?? null))
<span id="payment-status-message" data-title="{{ translate('confirm_payments_before_change_the_status') }}"
      data-message="{{ translate('Change_the_status_to_Paid_only_when_you_receive_the_customers_payment_and_have_verified_it.') }}"></span>

<span id="message-status-title-text" data-text="{{ asked(translate("are_you_sure_change_this")) }}"></span>
<span id="message-status-subtitle-text" data-text="{{ translate("you_will_not_be_able_to_revert_this") }}!"></span>
<span id="message-status-confirm-text" data-text="{{ translate("yes_change_it") }}!"></span>
<span id="message-status-cancel-text" data-text="{{ translate("cancel") }}"></span>
@include('partials._are-the-goods-fit-for-sale')
<span id="message-status-success-text" data-text="{{ translate("status_change_successfully") }}"></span>
<span id="message-status-warning-text"
      data-text="{{ translate("account_has_been_deleted_you_can_not_change_the_status") }}"></span>

<span id="message-order-status-delivered-text"
      data-text="{{ translate("order_is_already_delivered_you_can_not_change_it") }}!"></span>
<span id="message-order-status-paid-first-text"
      data-text="{{ translate("before_delivered_you_need_to_make_payment_status_paid") }}!"></span>
<span id="order-status-url" data-url="{{ route('vendor.orders.status') }}"></span>
<span id="payment-status-url" data-url="{{ route('vendor.orders.payment-status') }}"></span>

<span id="message-deliveryman-add-success-text"
      data-text="{{ translate("delivery_man_successfully_assigned/changed") }}"></span>
<span id="message-deliveryman-add-error-text"
      data-text="{{ translate("deliveryman_man_can_not_assign_or_change_in_that_status") }}"></span>
<span id="message-deliveryman-add-invalid-text"
      data-text="{{ translate("deliveryman_man_can_not_assign_or_change_in_that_status") }}"></span>
<span id="delivery-type" data-type="{{ $order->delivery_type }}"></span>
<span id="add-delivery-man-url" data-url="{{url('/vendor/orders/add-delivery-man/'.$order['id'])}}/"></span>

<span id="message-deliveryman-charge-success-text"
      data-text="{{ translate("deliveryman_charge_add_successfully") }}"></span>
<span id="message-deliveryman-charge-error-text"
      data-text="{{ translate("failed_to_add_deliveryman_charge") }}"></span>
<span id="message-deliveryman-charge-invalid-text" data-text="{{ translate("add_valid_data") }}"></span>
<span id="add-date-update-url" data-url="{{route('vendor.orders.amount-date-update')}}"></span>

<span id="customer-name" data-text="{{ $order->is_guest ? '' : ($order->customer['f_name'] ?? '') . ' ' . ($order->customer['l_name'] ?? '') }}"></span>
<span id="is-shipping-exist" data-status="{{$shippingAddress ? 'true':'false'}}"></span>
<span id="shipping-address" data-text="{{$shippingAddress->address??''}}"></span>
<span id="shipping-latitude" data-latitude="{{ $shippingMap['lat'] }}"></span>
<span id="shipping-longitude" data-longitude="{{ $shippingMap['lng'] }}"></span>
<span id="billing-latitude" data-latitude="{{ $billingMap['lat'] }}"></span>
<span id="billing-longitude" data-longitude="{{ $billingMap['lng'] }}"></span>
<span id="location-icon"
      data-path="{{dynamicAsset(path: 'public/assets/front-end/img/customer_location.png')}}"></span>
<span id="customer-image"
      data-path="{{dynamicStorage(path: 'storage/app/public/profile/')}}{{ $order->is_guest ? '' : ($order->customer->image ?? '') }}"></span>
<span id="deliveryman-charge-alert-message"
      data-message="{{translate('when_order_status_delivered_you_can`t_update_the_delivery_man_incentive').'.'}}"></span>
<span id="payment-status-alert-message"
      data-message="{{translate('when_payment_status_paid_then_you_can`t_change_payment_status_paid_to_unpaid').'.'}}"></span>
<span id="get-search-product-for-edit-order"
      data-action="{{ route('vendor.orders.search-for-edit-order-product') }}"
      data-order-id="{{ $order['id'] }}"></span>
<span id="edit-order-product-modal-view"
      data-action="{{ route('vendor.orders.edit-order-product-modal-view') }}"></span>
