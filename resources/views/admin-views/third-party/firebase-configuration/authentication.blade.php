@extends('layouts.admin.app')

@section('title', translate('Firebase_Authentication'))

@php
    $isOn = ($firebaseOTPVerification['status'] ?? 0) == 1;
    $hasKey = filled($firebaseOTPVerification['web_api_key'] ?? '');
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Firebase_Authentication')" />
        @include('admin-views.third-party._third-party-firebase-menu')
        <form action="{{ route('admin.third-party.firebase-configuration.update') }}" method="post">
            @csrf
            <div data-k-bench>
                <section @class(['k-pane', 'k-night', 'k-stage', 'k-knock', 'is-on' => $isOn && $hasKey]) aria-labelledby="k-knock-name">
                    <header class="k-knock__head">
                        <div>
                            <h2 id="k-knock-name">{{ $isOn ? ($hasKey ? translate('a_customer_signs_in_with_a_code_from_firebase') : translate('signing_in_by_code_waits_for_its_key')) : translate('signing_in_by_code_is_switched_off') }}</h2>
                            <p>{{ translate('if_this_feature_is_active_customers_get_the_otp_through_firebase') }}.</p>
                        </div>
                        <label class="switcher" for="otp-verification-status">
                            <input
                               class="switcher_input custom-modal-plugin firebase-auth-verification"
                               type="checkbox" value="1" name="status"
                               id="otp-verification-status"
                               data-status="{{ $configStatus ? 'true' : 'false' }}"
                               {{ $firebaseOTPVerification && $firebaseOTPVerification['status'] ? 'checked' : '' }}
                               data-route="{{ route('admin.third-party.firebase-configuration.config-status-validation') }}"
                               data-verification="firebase-auth"
                               data-key="firebase"
                               data-modal-type="input-change"
                               data-on-image="{{ dynamicAsset(path: 'public/assets/back-end/img/firebase-settings.png') }}"
                               data-off-image="{{ dynamicAsset(path: 'public/assets/back-end/img/firebase-settings.png') }}"
                               data-on-title="{{ translate('Turn_ON_Firebase_otp_Verification').'?' }}"
                               data-off-title="{{ translate('Turn_OFF_Firebase_otp_Verification').'?' }}"
                               data-on-message="<p>{{ translate('Firebase_Auth_Verification') }}</p>"
                               data-off-message="<p>{{ translate('Firebase_Auth_Verification_off') }}</p>">
                            <span class="switcher_control"></span>
                        </label>
                    </header>
                    <ol class="k-knock__way">
                        <li>
                            <span class="k-knock__thing" aria-hidden="true"><span class="k-knock__number"><x-k.icon name="smartphone" :size="20" /><i></i><i></i><i></i></span></span>
                            <b>{{ translate('the_customer_writes_a_number') }}</b>
                        </li>
                        <li>
                            <span class="k-knock__thing" aria-hidden="true"><span class="k-knock__code"><i></i><i></i><i></i><i></i><i></i><i></i></span></span>
                            <b>{{ translate('firebase_sends_the_code') }}</b>
                        </li>
                        <li>
                            <span class="k-knock__thing" aria-hidden="true"><x-k.scene :name="$isOn && $hasKey ? 'door_open' : 'door'" :height="150" /></span>
                            <b>{{ translate('the_door_of_the_shop_opens') }}</b>
                        </li>
                    </ol>
                </section>

                <div class="k-knock__key">
                    <x-k.field :label="translate('Web_Api_Key')" for="fire-web-key" :hint="translate('web_api_key_field_need_to_fill_properly_otherwise_otp_authentication_can_not_work.')">
                        <input type="text" id="fire-web-key" dir="ltr" class="form-control" name="web_api_key" autocomplete="off" spellcheck="false" {{ config('app.mode') != 'demo' ? '' : 'disabled' }}
                               value="{{ showDemoModeInputValue(value: $firebaseOTPVerification && $firebaseOTPVerification['web_api_key'] ? $firebaseOTPVerification['web_api_key'] : '') }}">
                    </x-k.field>
                    @if (! $configStatus)
                        <p class="k-knock__first"><x-k.icon name="alert" :size="18" /><span>{{ translate('please_ensure_that_your_firebase_configuration_is_set_up_before_using_these_features_check') }} <a href="{{ route('admin.third-party.firebase-configuration.setup') }}">{{ translate('Firebase_Configuration') }}</a>.</span></p>
                    @endif
                    <x-k.step-up id="firebase-authentication" action="credential_change" class="k-step-up" />
                    <x-k.save>
                        <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                        <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('Save_information') }}</button>
                    </x-k.save>
                </div>
            </div>
        </form>
    </div>

    <x-k.dialog id="firebaseAuthConfigValidation" size="narrow" scene="candle_out" :title="translate('set_up_firebase_configuration_first')">
        <div class="modal-body"></div>
    </x-k.dialog>
    @include("layouts.admin.partials.offcanvas._firebase-auth-setup")
@endsection
