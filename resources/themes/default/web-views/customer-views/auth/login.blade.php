@extends('layouts.front-end.app')

@section('title', translate('sign_in'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/plugin/intl-tel-input/css/intlTelInput.css') }}">
@endpush

@php
    $customerManualLogin = $web_config['customer_login_options']['manual_login'] ?? 0;
    $customerOTPLogin = $web_config['customer_login_options']['otp_login'] ?? 0;
    $customerSocialLogin = $web_config['customer_login_options']['social_login'] ?? 0;
    $bothWays = $customerOTPLogin && $customerManualLogin;
@endphp

@section('content')
    <x-lk.door :title="translate('welcome_back')" :text="translate('one_account_keeps_your_orders_your_addresses_and_your_wishlist')">
        @if ($customerManualLogin || $customerOTPLogin)
            <form autocomplete="on" class="customer-centralize-login-form" action="{{ route('customer.auth.login') }}" method="post" id="{{ $customerManualLogin ? 'customer-login-form' : 'customer-otp-login-form' }}"
                  @if (!$customerManualLogin) data-firebase-auth="{{ $web_config['firebase_otp_verification_status'] ? 'active' : 'deactivate' }}" @endif>
                @csrf
                <input type="hidden" name="keep_customer_login_redirect_url" value="{{ $keepCustomerLoginRedirectUrl ?? old('keep_customer_login_redirect_url', url()->previous()) }}">
                <input type="hidden" name="login_type" class="auth-login-type-input" value="{{ $customerManualLogin ? 'manual-login' : 'otp-login' }}">

                @if ($customerManualLogin)
                    <div class="lk-door__part manual-login-items">
                        @include('web-views.customer-views.auth.partials._email')
                        @include('web-views.customer-views.auth.partials._password')
                        @include('web-views.customer-views.auth.partials._remember-me', ['forgotPassword' => true])
                    </div>
                @endif
                @if ($customerOTPLogin)
                    <div class="lk-door__part otp-login-items {{ $customerManualLogin ? 'd-none' : '' }}">
                        @include('web-views.customer-views.auth.partials._phone', ['needed' => !$customerManualLogin])
                    </div>
                @endif

                @include('web-views.customer-views.auth.partials._recaptcha')

                <div class="lk-door__go">
                    @if ($customerManualLogin)
                        <div class="manual-login-items"><x-lk.button kind="main" type="submit" wide>{{ translate('sign_in') }}</x-lk.button></div>
                    @endif
                    @if ($customerOTPLogin)
                        <div class="otp-login-items {{ $customerManualLogin ? 'd-none' : '' }}"><x-lk.button kind="main" type="submit" wide>{{ translate('send_the_code') }}</x-lk.button></div>
                    @endif
                </div>
            </form>
        @endif

        @if ($bothWays || $customerSocialLogin)
            @if ($customerManualLogin || $customerOTPLogin)<div class="lk-door__or">{{ translate('or_continue_with') }}</div>@endif
            <div class="lk-door__elsewhere">
                @if ($bothWays)
                    <x-lk.button kind="line" icon="message" class="otp-login-btn" wide><span class="text">{{ translate('a_code_to_my_phone') }}</span></x-lk.button>
                    <x-lk.button kind="line" icon="lock" class="manual-login-btn d-none" wide><span class="text">{{ translate('my_password') }}</span></x-lk.button>
                @endif
                @if ($customerSocialLogin)@include('web-views.customer-views.auth.partials._elsewhere')@endif
            </div>
        @endif

        @if ($customerManualLogin || ($customerOTPLogin && $customerSocialLogin))@include('web-views.customer-views.auth.partials._sign-up-instruction')@endif
    </x-lk.door>
@endsection
