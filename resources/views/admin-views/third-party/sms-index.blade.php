@extends('layouts.admin.app')

@section('title', translate('SMS_configuration'))

@use('App\Services\Storefront\HomeCountry')

@php
    $zenderSettings = \App\Models\ZenderSetting::first();
    $nameOf = static fn ($gateway): string => ucwords(translateIfKnown(str_replace('_', ' ', $gateway['key_name'])));
    $carrier = collect($smsGateways)->firstWhere('is_active', 1);
    $providers = collect($smsGateways)->sortByDesc(static fn ($gateway): int => (int) $gateway['is_active'])->values();
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('SMS_Configuration')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--primary" data-bs-toggle="modal" data-bs-target="#send-mail-confirmation-modal">
                    <x-k.icon name="send" :size="16" />{{translate('send_test_SMS')}}
                </button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.third-party._third-party-others-menu')

        @include('admin-views.third-party.sms._switchboard')

        <section class="k-sims" aria-labelledby="k-sims-name">
            <header class="k-sims__head">
                <h2 id="k-sims-name" class="k-gates__title">{{ translate('the_providers_and_their_keys') }}</h2>
                <p>{{ translate('only_one_provider_carries_the_messages_at_a_time') }} {{ translate('please_recheck_if_you_have_put_all_the_data_correctly_or_contact_your_sms_gateway_provider_for_assistance.') }}</p>
            </header>
            @if ($providers->isEmpty())
                <x-k.empty scene="candle_out" :title="translate('no_sms_provider_is_installed')" />
            @else
                <ul class="k-sims__tray">
                    @foreach($providers as $smsConfig)
                        @include('admin-views.third-party.sms._provider')
                    @endforeach
                </ul>
            @endif
        </section>

        @include('admin-views.third-party._who-sends-in-each-market')
    </div>

    <x-k.dialog id="send-mail-confirmation-modal" size="narrow" :title="translate('send_test_sms')" :lead="translate('insert_a_valid_phone_number_to_get_sms')" scene="chat">
        <form action="{{ route('admin.third-party.send-test-sms') }}" method="post" class="k-trial modal-body">
            @csrf
            <x-k.field :label="translate('Phone')" for="test-sms-phone" :hint="translate('a_real_message_with_a_code_is_sent_to_this_phone')" required>
                <input class="form-control" type="tel" name="phone" id="test-sms-phone" value="" placeholder="+{{ HomeCountry::diallingCode() . HomeCountry::numberLike() }}">
            </x-k.field>
            @if($firebaseOtpVerification && $firebaseOtpVerification['status'])
                <div class="generate-firebase-auth-recaptcha" id="firebase-auth-recaptcha-{{ rand(111, 999) }}"></div>
            @endif
            <button type="submit" class="k-btn k-btn--primary k-btn--block">{{ translate('Send_SMS') }}</button>
        </form>
    </x-k.dialog>

    @include("layouts.admin.partials.offcanvas._3rd-party-sms-setup")

    <span id="payment-gateway-published-status" data-status="{{ $paymentGatewayPublishedStatus == 1 }}"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/third-party/sms-setup.js') }}"></script>
@endpush
