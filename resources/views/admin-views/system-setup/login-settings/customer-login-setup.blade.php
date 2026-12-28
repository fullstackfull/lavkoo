@extends('layouts.admin.app')

@section('title', translate('ways_to_sign_in'))

@section('content')
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('ways_to_sign_in')" />
        @include('admin-views.system-setup.login-settings.partials.login-settings-menu')

        <form action="{{ route('admin.system-setup.login-settings.customer-login-setup') }}" method="post" enctype="multipart/form-data" id="customer-login-setup-update">
            @csrf
            <x-k.bench>
                <div class="k-pane k-sheet">
                    <x-k.part :title="translate('which_doors_stand_open_for_a_customer')" :lead="translate('at_least_one_of_them_stays_on')">
                        <x-k.line kind="switch" :label="translate('Manual_Login')" for="customer-manual-login" :hint="translate('with_an_email_or_a_phone_and_a_password_they_choose')">
                            <label class="switcher" for="customer-manual-login"><input type="checkbox" name="manual_login" id="customer-manual-login" value="1" class="switcher_input login-option-type" {{ $loginOptions['manual_login'] ? 'checked' : '' }}><span class="switcher_control"></span></label>
                        </x-k.line>
                        <x-k.line kind="switch" :label="translate('OTP_Login')" for="customer-otp-login" :hint="translate('with_a_code_sent_to_their_phone_no_password')">
                            <x-slot:ask><a class="k-ways-link" href="{{ route('admin.third-party.sms-module') }}" target="_blank">{{ translate('set_up_text_messages') }}</a></x-slot:ask>
                            <label class="switcher" for="customer-otp-login"><input type="checkbox" name="otp_login" id="customer-otp-login" value="1" class="switcher_input {{ showDemoModeInputValue(value: 'social-media-status-checkbox') }} {{ getDemoModeFormButton(type: 'class') }}" data-route="{{ route('admin.system-setup.login-settings.config-status-validation') }}" data-key="otp-login" {{ $loginOptions['otp_login'] ? 'checked' : '' }}><span class="switcher_control"></span></label>
                        </x-k.line>
                        <x-k.line kind="switch" :label="translate('Social_Media_Login')" for="customer-social-login" :hint="translate('with_an_account_they_already_have_elsewhere')">
                            <x-slot:ask><a class="k-ways-link" href="{{ route('admin.third-party.social-login.view') }}" target="_blank">{{ translate('link_these_accounts') }}</a></x-slot:ask>
                            <label class="switcher" for="customer-social-login"><input type="checkbox" name="social_login" id="customer-social-login" value="1" class="switcher_input login-option-type" {{ $loginOptions['social_login'] ? 'checked' : '' }}><span class="switcher_control"></span></label>
                        </x-k.line>
                        <div class="social-media-login-container {{ $loginOptions['social_login'] ? '' : 'd--none' }}">
                            <div class="k-houses">
                                @foreach (['google' => ['Google', 'google-logo.png'], 'facebook' => ['Facebook', 'facebook-logo.png'], 'apple' => ['Apple', 'apple-logo.png']] as $house => [$itsName, $itsMark])
                                    @php $isLinked = (bool) $configStatus[$house]; @endphp
                                    <div @class(['k-house', 'disabled' => !$isLinked])>
                                        <img src="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/' . $itsMark) }}" width="26" height="26" alt="">
                                        <label for="{{ $house }}_login">{{ translate($itsName) }}<small>{{ $isLinked ? translate('linked_and_ready') : translate('not_linked_yet') }}</small></label>
                                        <span class="switcher">
                                            <input type="checkbox" name="{{ $house }}_login" id="{{ $house }}_login" value="1" data-status="{{ $isLinked ? 'true' : 'false' }}"
                                                   class="switcher_input {{ showDemoModeInputValue(value: 'social-media-status-checkbox') }} {{ getDemoModeFormButton(type: 'class') }}"
                                                   data-route="{{ route('admin.system-setup.login-settings.config-status-validation') }}" data-key="{{ $house }}"
                                                   {{ $socialMediaLoginOptions[$house] && $isLinked ? 'checked' : '' }}>
                                            <span class="switcher_control"></span>
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </x-k.part>
                    <x-k.part :title="translate('proof_that_it_is_really_them')" :lead="translate('asked_once_when_a_new_account_is_made')">
                        <x-k.line kind="switch" :label="translate('Email_Verification')" for="email-verification" :hint="translate('a_link_or_code_goes_to_their_email')">
                            <label class="switcher" for="email-verification"><input type="checkbox" name="email_verification" id="email-verification" value="1" class="switcher_input {{ showDemoModeInputValue(value: 'social-media-status-checkbox') }} {{ getDemoModeFormButton(type: 'class') }}" data-route="{{ route('admin.system-setup.login-settings.config-status-validation') }}" data-key="email" {{ $emailVerification ? 'checked' : '' }}><span class="switcher_control"></span></label>
                        </x-k.line>
                        <x-k.line kind="switch" :label="translate('Phone_Number_Verification')" for="phone_verification" :hint="translate('a_code_goes_to_their_phone_and_it_comes_first_where_both_are_on')">
                            <label class="switcher" for="phone_verification"><input type="checkbox" name="phone_verification" id="phone_verification" value="1" class="switcher_input {{ showDemoModeInputValue(value: 'social-media-status-checkbox') }} {{ getDemoModeFormButton(type: 'class') }}" data-route="{{ route('admin.system-setup.login-settings.config-status-validation') }}" data-key="otp" {{ $phoneVerification ? 'checked' : '' }}><span class="switcher_control"></span></label>
                        </x-k.line>
                    </x-k.part>
                    <x-k.save>
                        <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                        <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('save') }}</button>
                    </x-k.save>
                </div>
                <x-slot:side>@include('admin-views.system-setup.login-settings.partials._doorway')</x-slot:side>
            </x-k.bench>
        </form>
    </div>

    <div class="modal fade k-dialog" id="customerLoginConfigValidation" tabindex="-1" aria-labelledby="customerLoginConfigValidationName" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <button type="button" class="k-dialog__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
                <div class="modal-body"></div>
            </div>
        </div>
    </div>

    <span id="customer-login-setup-validation-msg"
          data-title="{{ translate("no_login_option_selected") }}!"
          data-text="{{ translate("please_select_at_least_one_login_option.") }}"
          data-ok="{{ translate("ok") }}"
    ></span>
    <span class="select-google-or-facebook"
          data-text="{{ translate("please_select_at_least_one_between_Google_or_Facebook.") }}"
          data-text-two="{{ translate("please_select_at_least_one_between_Google_or_Facebook_or_Apple.") }}"
    ></span>

    @include("layouts.admin.partials.offcanvas._customer-login")
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/backend/admin/js/business-settings/customer-login-setup.js')}}"></script>
@endpush
