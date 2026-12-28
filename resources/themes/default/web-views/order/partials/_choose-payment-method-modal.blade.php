<x-lk.area name="buying" />
{{-- How the rest of an order is paid by somebody who looked it up. payment.js keeps the choice in the hidden field and opens what belongs to it. --}}
@use('App\Services\Storefront\StorefrontPaymentMethods')
@php($customer_balance = app(\App\Services\Wallet\MarketBalanceReader::class)->forTheOrder(kind: \App\Enums\Wallet\MarketBalanceKind::Wallet, customer: auth('customer')->user(), orderId: $order['id']) ?? 0)
@php($remain_balance = $customer_balance - $order['edit_due_amount'])
@php($walletInsufficient = ($customer_balance ?? 0) < ($order['edit_due_amount'] ?? 0))
<form action="{{ route('customer.customer-order-edit-pay-amount') }}" method="POST" class="needs-validation lk-paying" id="cash_on_delivery_form">
    @csrf
    <input type="hidden" name="external_redirect_link" value="{{ route('web-payment-success') }}">
    <input type="hidden" name="payment_platform" value="web">
    <input type="hidden" name="order_id" value="{{ $order['id'] }}">
    <x-lk.button kind="text" icon="chevron-start" directional class="back-to-order">{{ translate('Go_Back') }}</x-lk.button>
    <div class="lk-paying__sum">
        <h3>{{ translate('choose_Payment_Method') }}</h3>
        <p>{{ translate('still_to_pay') }}</p>
        <x-lk.price size="large" :now="webCurrencyConverter(amount: $order?->edit_due_amount ?? 0 )" />
    </div>

    <div class="lk-paying__ways">
        @if($isPhysicalProduct && $cashOnDeliveryStatus && !app(StorefrontPaymentMethods::class)->isSwitchedOff(method: StorefrontPaymentMethods::CASH_ON_DELIVERY))
            <input type="hidden" name="payment_method" value="cash_on_delivery" checked>
            <x-lk.choice id="cod-for-cart" class="payment-method-active cod-for-cart" :title="translate('Cash_on_Delivery')">
                <x-slot:input><input type="radio" id="cash_on_delivery" name="way_of_paying" checked></x-slot:input>
                <x-slot:end><x-lk.icon name="cash" /></x-slot:end>
            </x-lk.choice>
            <div class="bring_change_amount_section">
                <div class="collapse show" id="bring_change_amount" data-more="{{ translate('See_More') }}" data-less="{{ translate('See_Less') }}">
                    <x-lk.field class="lk-paying__change" :label="translate('Change_Amount') . ' (' . getCurrencySymbol(type: 'web') . ')'" for="bring_change_amount_input" :hint="translate('insert_amount_of_you_need_deliveryman_to_bring')" free>
                        <input type="text" inputmode="numeric" class="only-integer-input-field" name="bring_change_amount_input" id="bring_change_amount_input">
                    </x-lk.field>
                </div>
                <a id="bring_change_amount_btn" class="lk-btn is-text is-small" data-toggle="collapse" href="#bring_change_amount" role="button" aria-expanded="true" aria-controls="bring_change_amount">{{ translate('See_Less') }}</a>
            </div>
        @endif
        @if(getWebConfig(name: 'wallet_status') == 1 && $order['is_guest'] != 1  && auth('customer')->check() && $order['customer_id'] == auth('customer')->id())
            <x-lk.choice :class="'pay-via-wallet' . ($walletInsufficient ? ' wallet-disabled' : '')" :title="translate('Pay_via_Wallet')" :text="$walletInsufficient ? translate('Insufficient wallet balance') : null">
                <x-slot:input><input type="radio" name="way_of_paying" @disabled($walletInsufficient)></x-slot:input>
                <x-slot:end><x-lk.icon name="wallet" /></x-slot:end>
            </x-lk.choice>
        @endif
        @if ($walletStatus == 1)
            <p id="wallet-info-section" class="d-none wallet-info-section lk-paying__left">
                {{ translate('You’re paying') }} <strong>{{ webCurrencyConverter(amount: $order['edit_due_amount'] ?? 0) }}</strong> {{ translate('from your wallet.') }}
                {{ translate('Remaining wallet balance') }} <strong>{{ webCurrencyConverter(amount: $remain_balance ?? 0) }}</strong>
            </p>
        @endif
        @if($digitalPayment)
            @foreach ($paymentGatewayList as $payment_gateway)
                @php($additionalData = $payment_gateway['additional_data'] != null ? json_decode($payment_gateway['additional_data']) : [])
                <?php
                $gatewayImgPath = dynamicAsset(path: 'public/assets/back-end/img/modal/payment-methods/' . $payment_gateway->key_name . '.png');
                if ($additionalData != null && $additionalData?->gateway_image && file_exists(base_path('storage/app/public/payment_modules/gateway_image/' . $additionalData->gateway_image))) {
                    $gatewayImgPath = $additionalData->gateway_image ? dynamicStorage(path: 'storage/app/public/payment_modules/gateway_image/' . $additionalData->gateway_image) : $gatewayImgPath;
                }
                ?>
                <x-lk.choice :title="$payment_gateway->additional_data && json_decode($payment_gateway->additional_data)->gateway_title != null ? json_decode($payment_gateway->additional_data)->gateway_title : translateIfKnown(str_replace('_', ' ', $payment_gateway->key_name))" :text="translate('Pay_via_online')">
                    <x-slot:input><input type="radio" id="{{ $payment_gateway->key_name }}" name="payment_method" value="{{ $payment_gateway->key_name }}"></x-slot:input>
                    <x-slot:end><img class="lk-paying__logo" src="{{ $gatewayImgPath }}" alt="" width="84" height="30" loading="lazy"></x-slot:end>
                </x-lk.choice>
            @endforeach
        @endif
        @if (isset($offlinePaymentMethods) && $offlinePaymentStatus['status'])
            <x-lk.choice :title="translate('Pay_offline')">
                <x-slot:input><input type="radio" id="pay_offline" name="online_payment" class="pay_offline" value="pay_offline"></x-slot:input>
                <x-slot:end><x-lk.icon name="bank" /></x-slot:end>
            </x-lk.choice>
            <div class="pay_offline_card d-none lk-paying__banks">
                @foreach ($offlinePaymentMethods as $method)
                    <button type="button" class="lk-chip offline_payment_method_button" id="{{ $method->id }}" data-order-id="{{ $order['id'] }}" data-edit-due-amount="{{ $order['edit_due_amount'] }}">{{ $method->method_name }}</button>
                @endforeach
            </div>
        @endif
    </div>
    <x-lk.button kind="main" type="submit" wide class="payment-proceed-btn">{{ translate('Proceed') }}</x-lk.button>
</form>
