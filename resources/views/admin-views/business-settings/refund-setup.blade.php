@extends('layouts.admin.app')

@section('title', translate('Refund_Setup'))

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Business_Setup')" />
        @include('admin-views.business-settings.business-setup-inline-menu')
        @php
            $refundDayLimit = getWebConfig('refund_day_limit');
            $walletAddRefund = getWebConfig(name: 'wallet_add_refund');
        @endphp

        <form class="k-openform" data-k-bench action="{{ route('admin.business-settings.refund-setup') }}" method="post" enctype="multipart/form-data">
            @csrf
            <section class="k-pane k-moneyback" data-k-part="{{ translate('Refund_Order_Validity') }}">
                <div class="k-moneyback__say">
                    <h2>
                        <label for="refund_day_limit">{{ translate('from_the_day_an_order_arrives_the_customer_may_ask_for_his_money_back_for') }}</label>
                        <span class="k-moneyback__days form-group">
                            <input type="number" class="form-control" name="refund_day_limit" id="refund_day_limit" step="1" min="0" data-k-name="{{ translate('Refund_Order_Validity') }}" aria-describedby="refund-days-hint" placeholder="{{ translate('ex') . ': ' . '10' }}" value="{{ $refundDayLimit ?? 0 }}">
                            <x-k.counted of="day" field="refund_day_limit" :count="$refundDayLimit ?? 0" />
                        </span>
                    </h2>
                    <p id="refund-days-hint">{{ translate('Set_the_refund_validity_to_0_days_to_disable_the_refund_option_for_customers.') }}</p>
                    <p class="k-moneyback__shut" data-k-when="refund_day_limit=0|">{{ translate('customers_cannot_ask_for_their_money_back_now') }}</p>
                </div>
                <div class="k-moneyback__month" data-k-open-days="refund_day_limit" aria-hidden="true">
                    <span class="k-moneyback__came"><x-k.scene name="parcel" :height="44" /><b>{{ translate('it_arrives') }}</b></span>
                    @for ($day = 1; $day <= 33; $day++)<i>{{ $day }}</i>@endfor
                    <i class="k-moneyback__rest"></i>
                </div>
            </section>

            <section class="k-waysback" data-k-part="{{ translate('add_refunds_to_wallet') }}">
                <h2>{{ translate('how_the_money_goes_back') }}</h2>
                <div class="k-waysback__row">
                    <div class="k-waysback__way is-open">
                        <x-k.scene name="receipt" :height="84" />
                        <div>
                            <h3>{{ translate('cash') }}</h3>
                            <p>{{ translate('handed_over_and_written_down_when_you_accept_the_refund') }}</p>
                        </div>
                    </div>
                    <div class="k-waysback__way is-open">
                        <x-k.scene name="card" :height="84" />
                        <div>
                            <h3>{{ translate('digitally_paid') }}</h3>
                            <p>{{ translate('a_transfer_or_a_card_with_its_number_written_down') }}</p>
                        </div>
                    </div>
                    <div class="k-waysback__way form-group" data-k-follows="wallet_add_refund">
                        <x-k.scene name="ticket" :height="84" />
                        <div>
                            <h3><label for="wallet_add_refund">{{ translate('add_refunds_to_wallet') }}</label></h3>
                            <p>{{ translate('When_enabled,_the_Customer_Wallet_will_appear_as_a_refund_option_whenever_an_admin_processes_a_refund.') }} <a href="{{ route('admin.business-settings.customer-settings') }}" target="_blank">{{ translate('Customer_Settings') }}</a></p>
                            @if (getWebConfig(name: 'wallet_status') != 1)<p class="k-waysback__but"><x-k.word tone="warning">{{ translate('the_wallet_of_the_customers_is_switched_off_now') }}</x-k.word></p>@endif
                        </div>
                        <label class="switcher" for="wallet_add_refund">
                            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="wallet_add_refund" id="wallet_add_refund" {{ $walletAddRefund ? 'checked' : '' }}
                                   data-modal-type="input-change"
                                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/wallet-on.png') }}"
                                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/wallet-off.png') }}"
                                   data-on-title="{{ translate('want_to_Turn_ON_Refund_to_Wallet_option') }}?"
                                   data-off-title="{{ translate('Are_you_sure_you_want_to_turn_OFF_Wallet_option') }}?"
                                   data-on-message="<p>{{ translate('If_enabled,_the_Customer_Wallet_payment_method_will_appear_on_the_Admin_Refund_page_when_processing_order_refunds.') }}</p>"
                                   data-off-message="<p>{{ translate('If_disabled,_the_Customer_Wallet_payment_method_will_not_appear_on_the_Admin_Refund_page_during_order_refunds.') }}</p>">
                            <span class="switcher_control"></span>
                        </label>
                    </div>
                </div>
            </section>

            <x-k.save>
                <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                <button type="submit" class="btn btn-primary">{{ translate('save_information') }}</button>
            </x-k.save>
        </form>
    </div>
    @include("layouts.admin.partials.offcanvas._refund-setup")
@endsection
