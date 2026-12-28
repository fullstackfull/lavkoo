@extends('layouts.admin.app')

@section('title', translate('order_settings'))

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('business_Setup')" />
        @include('admin-views.business-settings.business-setup-inline-menu')
        @php
            $orderVerification = getWebConfig('order_verification');
            $minimumOrderAmountStatus = getWebConfig('minimum_order_amount_status');
            $billingInputByCustomer = getWebConfig('billing_input_by_customer');
            $guestCheckout = getWebConfig('guest_checkout');
            $freeDelivery = getWebConfig('free_delivery_status');
            $freeDeliveryResponsibility = getWebConfig('free_delivery_responsibility');
            $freeDeliveryOverAmountSeller = getWebConfig('free_delivery_over_amount_seller');
        @endphp

        <form class="k-openform" data-k-bench action="{{ route('admin.business-settings.order-settings.update-order-settings') }}" method="post" enctype="multipart/form-data">
            @csrf
            <header class="k-trip__head">
                <h2>{{ translate('from_the_basket_to_the_door') }}</h2>
                <p>{{ translate('every_order_goes_this_way_each_stop_has_its_own_rule') }}</p>
            </header>
            <ol class="k-trip">
                <li class="k-trip__stop form-group" data-k-part="{{ translate('Vendor_Can_Set_Minimum_Order_Amount') }}">
                    <span class="k-trip__thing" data-k-follows="minimum_order_amount_status" aria-hidden="true"><x-k.scene name="bag_full" :height="132" /></span>
                    <div class="k-trip__rule">
                        <span class="k-trip__where">{{ translate('in_the_basket') }}</span>
                        <h3><label for="minimum-order-amount-status">{{ translate('Vendor_Can_Set_Minimum_Order_Amount') }}</label></h3>
                        <label class="switcher" for="minimum-order-amount-status">
                            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="minimum_order_amount_status" id="minimum-order-amount-status" {{ $minimumOrderAmountStatus == 1 ? 'checked' : '' }}
                                   data-modal-type="input-change"
                                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/minimum-order-amount-on.png') }}"
                                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/minimum-order-amount-off.png') }}"
                                   data-on-title="{{ translate('want_to_turn_on_Vendor_can_set_minimum_order_amount') }}?"
                                   data-off-title="{{ translate('want_to_turn_off_Vendor_can_set_minimum_order_amount') }}?"
                                   data-on-message="<p>{{ translate('turning_on_the_option,_the_vendor_can_set_up_the_minimum_order_amount_for_their_shop_product.') }}</p>"
                                   data-off-message="<p>{{ translate('turning_off_the_option,_the_vendor_can_not_set_up_the_minimum_order_amount_for_their_shop_product.') }}</p>">
                            <span class="switcher_control"></span>
                        </label>
                        <p>{{ translate('set_a_certain_amount_below_that_customer_can_not_place_any_order_for_others_vendor_and_in-house_vendor') }}</p>
                        <p>{{ translate('for_your_shop_setup_from_this_page') }} <a href="{{ route('admin.business-settings.inhouse-shop') }}" target="_blank">{{ translate('in_house_shop') }}</a></p>
                    </div>
                </li>
                <li class="k-trip__stop form-group" data-k-part="{{ translate('Guest_Checkout') }}">
                    <span class="k-trip__thing" data-k-follows="guest_checkout" aria-hidden="true"><x-k.scene name="door" :height="132" /></span>
                    <div class="k-trip__rule">
                        <span class="k-trip__where">{{ translate('who_is_ordering') }}</span>
                        <h3><label for="guest-checkout-status">{{ translate('Guest_Checkout') }}</label></h3>
                        <label class="switcher" for="guest-checkout-status">
                            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="guest_checkout" id="guest-checkout-status" {{ $guestCheckout == 1 ? 'checked' : '' }}
                                   data-modal-type="input-change"
                                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/guest-checkout-on.png') }}"
                                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/guest-checkout-off.png') }}"
                                   data-on-title="{{ translate('by_Turning_ON_Guest_Checkout_Mode') }}"
                                   data-off-title="{{ translate('by_Turning_Off_Guest_Checkout_Mode') }}"
                                   data-on-message="<p>{{ translate('user_can_place_order_without_login') }}</p>"
                                   data-off-message="<p>{{ translate('user_cannot_place_order_without_login') }}</p>">
                            <span class="switcher_control"></span>
                        </label>
                        <p>{{ translate('if_enabled_this_option_customers_can_complete_order_checkout_process_without_the_need_to_create_or_log_in_to_an_account') }}</p>
                    </div>
                </li>
                <li class="k-trip__stop form-group" data-k-part="{{ translate('Show_Billing_Address') }}">
                    <span class="k-trip__thing" data-k-follows="billing_input_by_customer" aria-hidden="true"><x-k.scene name="pin" :height="132" /></span>
                    <div class="k-trip__rule">
                        <span class="k-trip__where">{{ translate('where_to') }}</span>
                        <h3><label for="billing-input-by-customer-status">{{ translate('Show_Billing_Address') }}</label></h3>
                        <label class="switcher" for="billing-input-by-customer-status">
                            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="billing_input_by_customer" id="billing-input-by-customer-status" {{ $billingInputByCustomer == 1 ? 'checked' : '' }}
                                   data-modal-type="input-change"
                                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/billing-address-on.png') }}"
                                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/billing-address-off.png') }}"
                                   data-on-title="{{ translate('want_to_Turn_ON_Billing_Address_in_Checkout') }}"
                                   data-off-title="{{ translate('want_to_Turn_OFF_Billing_Address_in_Checkout') }}"
                                   data-on-message="<p>{{ translate('if_enabled_the_billing_address_will_be_shown_on_the_checkout_page') }}</p>"
                                   data-off-message="<p>{{ translate('if_disabled_the_billing_address_will_be_hidden_from_the_checkout_page') }}</p>">
                            <span class="switcher_control"></span>
                        </label>
                        <p>{{ translate('If_billing_address_is_off,_customer_is_unable_to_order_only_digital_product') }}</p>
                    </div>
                </li>
                <li class="k-trip__stop k-trip__stop--wide form-group" data-k-part="{{ translate('Setup_Free_Delivery') }}">
                    <span class="k-trip__thing" data-k-follows="free_delivery_status" aria-hidden="true"><x-k.scene name="van" :height="132" /></span>
                    <div class="k-trip__rule">
                        <span class="k-trip__where">{{ translate('on_the_road') }}</span>
                        <h3><label for="free-delivery-status">{{ translate('Setup_Free_Delivery') }}</label></h3>
                        <label class="switcher" for="free-delivery-status">
                            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="free_delivery_status" id="free-delivery-status" {{ $freeDelivery == 1 ? 'checked' : '' }}
                                   data-modal-type="input-change"
                                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/free-delivery-on.png') }}"
                                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/free-delivery-off.png') }}"
                                   data-on-title="{{ translate('want_to_Turn_ON_Free_Delivery') }}"
                                   data-off-title="{{ translate('want_to_Turn_OFF_Free_Delivery') }}"
                                   data-on-message="<p>{{ translate('if_enabled_the_free_delivery_feature_will_be_shown_from_the_system') }}</p>"
                                   data-off-message="<p>{{ translate('if_disabled_the_free_delivery_feature_will_be_hidden_from_the_system') }}</p>">
                            <span class="switcher_control"></span>
                        </label>
                        <p>{{ translate('if_enabled_free_delivery_will_be_available_when_customers_order_over_a_certain_amount.') }}</p>
                        <div class="k-trip__more">
                            <div class="form-group">
                                <span class="k-line__name" id="who-pays-the-way">{{ translate('Free_Delivery_Responsibility') }}</span>
                                <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-labelledby="who-pays-the-way" id="free-delivery-responsibility" data-default="{{ $freeDeliveryResponsibility }}">
                                    <label for="free-delivery-responsible-admin"><input class="visually-hidden radio--input" type="radio" value="admin" name="free_delivery_responsibility" id="free-delivery-responsible-admin" {{ $freeDeliveryResponsibility == 'admin' ? 'checked' : '' }}>{{ translate('Admin_Responsibility') }}</label>
                                    <label for="free-delivery-responsible-vendor"><input class="visually-hidden radio--input" type="radio" value="seller" name="free_delivery_responsibility" id="free-delivery-responsible-vendor" {{ $freeDeliveryResponsibility == 'seller' ? 'checked' : '' }}>{{ translate('Vendors_Responsibility') }}</label>
                                </div>
                            </div>
                            <div id="free-delivery-over-amount-admin-area" data-k-when="free_delivery_responsibility=admin" @if ($freeDeliveryResponsibility == 'seller') hidden @endif>
                                <x-k.field :label="translate('Free_Delivery_Over')" for="free_delivery_over_amount_vendor" :hint="translate('free_delivery_over_amount_for_every_vendor_if_they_do_not_set_any_range_yet')">
                                    <span class="k-unit k-short">
                                        <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" class="form-control" min="0" name="free_delivery_over_amount_seller" id="free_delivery_over_amount_vendor" placeholder="{{ translate('ex') . ': ' . '10' }}" value="{{ usdToDefaultCurrency($freeDeliveryOverAmountSeller) ?? 0 }}">
                                        <span class="k-unit__of">{{ getCurrencySymbol(currencyCode: getCurrencyCode()) }}</span>
                                    </span>
                                </x-k.field>
                            </div>
                            <p data-k-when="free_delivery_responsibility=seller">{{ translate('each_shop_sets_its_own_amount_and_pays_the_delivery_itself') }}</p>
                        </div>
                    </div>
                </li>
                <li class="k-trip__stop form-group" data-k-part="{{ translate('Order_Delivery_Verification') }}">
                    <span class="k-trip__thing" data-k-follows="order_verification" aria-hidden="true"><x-k.scene name="lock" :height="132" /></span>
                    <div class="k-trip__rule">
                        <span class="k-trip__where">{{ translate('at_the_door') }}</span>
                        <h3><label for="order-verification-status">{{ translate('Order_Delivery_Verification') }}</label></h3>
                        <label class="switcher" for="order-verification-status">
                            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="order_verification" id="order-verification-status" {{ $orderVerification == 1 ? 'checked' : '' }}
                                   data-modal-type="input-change"
                                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/order-verifications-on.png') }}"
                                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/order-verifications-off.png') }}"
                                   data-on-title="{{ translate('want_to_Turn_ON_Order_Delivery_Verification') }}"
                                   data-off-title="{{ translate('want_to_Turn_OFF_Order_Delivery_Verification') }}"
                                   data-on-message="<p>{{ translate('if_enabled_deliverymen_must_verify_the_order_deliveries_by_collecting_the_OTP_from_customers') }}</p>"
                                   data-off-message="<p>{{ translate('if_disabled_deliverymen_do_not_need_to_verify_the_order_deliveries') }}</p>">
                            <span class="switcher_control"></span>
                        </label>
                        <p>{{ translate('customers_receive_a_verification_code_after_placing_an_order_deliveryman_must_get_the_code_to_verify_from_the_customer_when_deliver_the_order') }}</p>
                    </div>
                </li>
            </ol>
            <x-k.save>
                <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                <button type="submit" id="submit" class="btn btn-primary">{{ translate('save_information') }}</button>
            </x-k.save>
        </form>
    </div>
    @include("layouts.admin.partials.offcanvas._order-settings")
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/business-settings/order-settings.js') }}"></script>
@endpush
