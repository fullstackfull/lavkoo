@extends('layouts.admin.app')

@section('title', translate('Firebase_Authentication'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Firebase_Authentication')" />
        @include('admin-views.third-party._third-party-firebase-menu')
        @include('admin-views.third-party.firebase-configuration._what-it-carries')

        <form action="{{ route('admin.third-party.firebase-configuration.update') }}" method="post">
            @csrf
            <div class="k-codes" data-k-bench>
                <figure class="k-codes__door" aria-hidden="true">
                    <span>{{ translate('codes_for_signing_in') }}</span>
                    <p><i>3</i><i>0</i><i>7</i><i>1</i><i>9</i><i>4</i></p>
                </figure>
                <div class="k-codes__form">
                    <div class="k-talk__head">
                        <div><h3>{{ translate('a_customer_signs_in_with_a_code_from_firebase') }}</h3><p>{{ translate('if_this_feature_is_active_customers_get_the_otp_through_firebase') }}.</p></div>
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
                    </div>
                    <x-k.field :label="translate('Web_Api_Key')" for="fire-web-key" :hint="translate('web_api_key_field_need_to_fill_properly_otherwise_otp_authentication_can_not_work.')">
                        <input type="text" id="fire-web-key" dir="ltr" class="form-control" name="web_api_key" autocomplete="off" spellcheck="false" {{ config('app.mode') != 'demo' ? '' : 'disabled' }}
                               value="{{ showDemoModeInputValue(value: $firebaseOTPVerification && $firebaseOTPVerification['web_api_key'] ? $firebaseOTPVerification['web_api_key'] : '') }}">
                    </x-k.field>
                    @if (! $configStatus)
                        <p class="k-codes__first"><x-k.icon name="alert" :size="18" /><span>{{ translate('please_ensure_that_your_firebase_configuration_is_set_up_before_using_these_features_check') }} <a href="{{ route('admin.third-party.firebase-configuration.setup') }}">{{ translate('Firebase_Configuration') }}</a>.</span></p>
                    @endif
                    <x-k.step-up id="firebase-authentication" action="credential_change" />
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
