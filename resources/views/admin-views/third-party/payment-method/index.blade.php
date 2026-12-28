@extends('layouts.admin.app')

@section('title', translate('Digital_payment'))

@php
    use App\Services\Payments\NameOfAGateway;

    $gatewaysOfThePage = collect($paymentGatewaysList)->map(function (object $gateway) use ($waysToPay): array {
        $additionalData = $gateway['additional_data'] != null ? json_decode($gateway['additional_data']) : null;
        $ownPicture = $additionalData?->gateway_image ?? null;
        $picture = 'public/assets/back-end/img/modal/payment-methods/' . $gateway->key_name . '.png';
        $gatewayImgPath = match (true) {
            !empty($ownPicture) && file_exists(base_path('storage/app/public/payment_modules/gateway_image/' . $ownPicture)) => dynamicStorage(path: 'storage/app/public/payment_modules/gateway_image/' . $ownPicture),
            file_exists(base_path($picture)) => dynamicAsset(path: $picture),
            default => null,
        };
        $gatewayReadyToUse = collect($gateway['live_values'])->every(static fn (mixed $value): bool => !(empty($value) && $value != 0));
        $collectsIn = array_column(array_filter($waysToPay, static fn (array $market): bool => in_array($gateway->key_name, $market['gateways'], true)), 'market');

        return ['gateway' => $gateway, 'gatewayName' => NameOfAGateway::shown(key: $gateway->key_name), 'additionalData' => $additionalData, 'gatewayImgPath' => $gatewayImgPath, 'gatewayReadyToUse' => $gatewayReadyToUse, 'collectsIn' => $collectsIn];
    })->sortByDesc(static fn (array $shown): array => [$shown['gateway']->is_active, $shown['collectsIn'] !== [], $shown['gatewayReadyToUse']])->values();
    $questionMark = Session::get('direction') === 'rtl' ? '؟' : '?';
    $namesOf = static fn (array $keys): string => $gatewaysOfThePage->whereIn('gateway.key_name', $keys)->pluck('gatewayName')->implode(Session::get('direction') === 'rtl' ? '، ' : ', ');
    $totalSupportedCurrencies = $gatewaysOfThePage->contains(static fn (array $shown): bool => $shown['gateway']['total_supported_currencies'] > 0) ? 1 : 0;
@endphp

@section('content')
    <x-k.area name="connections" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Payment_&_Withdraw_Methods_Setup')" />
        @include('admin-views.third-party._third-party-payment-method-menu')

        @include('admin-views.third-party.payment-method._ways-in-each-market')

        <div class="k-gates">
            <section class="k-gates__wall" aria-labelledby="k-gates-name">
                <header class="k-gates__head">
                    <h2 id="k-gates-name" class="k-title k-gates__title">{{ translate('payment_gateways') }} <span class="k-tab__count k-num">{{ count($paymentGatewaysList) }}</span></h2>
                    <div class="k-search k-gates__search">
                        <x-k.icon name="search" :size="15" />
                        <input type="search" id="payment-method-search" class="k-input" placeholder="{{ translate('search_by_payment_method_name') }}" aria-label="{{ translate('search_by_payment_method_name') }}">
                    </div>
                </header>

                @if($paymentGatewayPublishedStatus)
                    <x-k.word tone="warning">
                        {{ translate('your_current_payment_settings_are_disabled,because_you_have_enabled_payment_gateway_addon').' '.translate('To_visit_your_currently_active_payment_gateway_settings_please_follow_the_link').'.' }}
                        <a href="{{ !empty($paymentUrl) ? $paymentUrl : '' }}">{{ translate('settings') }}</a>
                    </x-k.word>
                @endif
                {{-- Credentials live as two separate sets, and each gateway reads only the one of its mode. So a gateway whose keys were typed into
                     the mode that is switched off looks complete here and refuses every payment at the checkout. --}}
                @if (!empty($brokenGateways))
                    <x-k.word tone="danger">{{ translate('these_gateways_are_switched_on_and_cannot_take_a_payment') }}: <b>{{ $namesOf($brokenGateways) }}</b></x-k.word>
                @endif
                @if (!empty($rehearsingGateways))
                    <x-k.word tone="warning">{{ translate('these_gateways_are_live_on_your_checkout_in_test_mode_so_no_money_moves') }}: <b>{{ $namesOf($rehearsingGateways) }}</b></x-k.word>
                @endif
                @if($totalSupportedCurrencies <= 0)
                    <x-k.word tone="danger">
                        {{ translate('currently_no_payment_gateway_supported_your_currency_active_at_least_one_gateway_that_support_your_currency._to_change_currency_setup_visit') }}
                        <a href="{{ route('admin.system-setup.currency.view') }}" target="_blank">{{ translate('Currency') }}</a> {{ translate('page') }}
                    </x-k.word>
                @endif

                <div class="k-plates k-gates__plates" id="payment-gateway-cards">
                    @foreach($gatewaysOfThePage as $shown)
                        @include('admin-views.third-party.payment-method._gateway-plate', $shown)
                    @endforeach
                </div>
                <x-k.empty class="empty-state-for-payment d-none" scene="search_none" :title="translate('no_payment_method_found')" :text="translate('try_another_name')" />
            </section>

            <aside class="k-gates__side" aria-labelledby="k-gates-rules">
                <h2 id="k-gates-rules" class="k-title">{{ translate('before_you_open_a_gateway') }}</h2>
                @include('admin-views.third-party.payment-method._currency-refusal')
                <ul class="k-gates__notes">
                    <li><x-k.icon name="key" :size="18" /><span>{{ translate('the_keys_come_from_the_provider') }}</span></li>
                    <li><x-k.icon name="power" :size="18" /><span>{{ translate('gateways_are_shown_while_digital_payment_is_open_in') }} <a href="{{ route('admin.business-settings.web-config.index') }}">{{ translate('Business_Information') }}</a></span></li>
                    <li><x-k.icon name="hourglass" :size="18" /><span>{{ translate('If_the_last_payment_method_is_turned_off,_the_auction_entry_fee_will_be_disabled_and_customers_can_bid_for_free.') }}</span></li>
                </ul>
            </aside>
        </div>

        @foreach($gatewaysOfThePage as $shown)
            @php($gateway = $shown['gateway'])
            @if(!(($gateway->is_active == 0 && $gateway->is_enabled_to_use) || ($gateway->is_active == 1 && $gateway->must_required_for_currency != 1)))
                @include('admin-views.third-party.payment-method._gateway-without-a-currency')
            @endif
            {{-- Skipped for MyFatoorah: its settings live on their own page, and rendering this form
                 would offer a second place to type an API key that would be stored unencrypted. --}}
            @continue($gateway->key_name === 'fatoorah')
            @include("admin-views.third-party.payment-method._payment-gateways-offcanvas", $shown)
        @endforeach
    </div>

    @include("layouts.admin.partials.offcanvas._digital-payment-setup")
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/payment-method-setup.js') }}"></script>
    <script>
        'use strict';
        @if($paymentGatewayPublishedStatus)
            let paymentGatewayCards = $('#payment-gateway-cards');
            paymentGatewayCards.find('input').each(function () {
                $(this).attr('disabled', true);
            });
            paymentGatewayCards.find('select').each(function () {
                $(this).attr('disabled', true);
            });
            paymentGatewayCards.find('.switcher_input').each(function () {
                $(this).removeAttr('checked', true);
            });
            paymentGatewayCards.find('button').each(function () {
                $(this).attr('disabled', true);
            });
        @endif
    </script>
@endpush
