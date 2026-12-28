@extends('layouts.front-end.app')

@section('title', translate('verify'))

@php
    [$verifyRoute, $resendRoute] = match (isset($otpFromType) ? base64_decode($otpFromType) : null) {
        'social-login-verify' => [route('customer.auth.login.social.verify-account'), route('customer.auth.resend_otp')],
        'password-reset' => [route('customer.auth.verify-recover-password'), route('customer.auth.resend-otp-reset-password')],
        default => [route('customer.auth.login.verify-account.submit'), route('customer.auth.resend_otp')],
    };
    $forgotten = isset($otpFromType) && base64_decode($otpFromType) === 'password-reset';
    $steps = $forgotten ? [[translate('your_phone'), 'phone'], [translate('the_code'), 'message'], [translate('new_password'), 'lock']] : [];
@endphp

@section('content')
    @if ($userVerify == 0)
        <x-lk.door object="lock" :title="translate('write_the_code')" :steps="$steps" :at="1">
            <p class="lk-door__text">{{ translate('we_have_sent_it_to') }} <bdi dir="ltr">{{ '******' . substr(base64_decode($identity), -4) }}</bdi></p>
            <form class="otp-form" method="post" id="customer-otp-login-form" action="{{ $verifyRoute }}" data-verify="{{ $verifyRoute }}" data-resend="{{ $resendRoute }}" data-lk-waits>
                @csrf
                <input type="hidden" name="identity" value="{{ $identity }}">
                <input type="hidden" name="type" value="{{ request('type') }}">
                <input class="otp-value" type="hidden" name="token">
                <x-lk.code :seconds="$getTimeInSecond">
                    <x-lk.button kind="text" class="resend-otp-button resendVerifyForm">{{ translate('send_a_new_code') }}</x-lk.button>
                </x-lk.code>
                @include('web-views.customer-views.auth.partials._recaptcha')
                <div class="lk-door__go"><x-lk.button kind="main" type="submit" class="submitOTpVerifyForm" wide>{{ translate('verify') }}</x-lk.button></div>
            </form>
        </x-lk.door>
    @else
        <x-lk.door data-lk-open :title="translate('hello') . ' ' . $user->f_name" :text="translate('your_account_is_confirmed_you_can_come_in_now')">
            <div class="lk-door__done"><x-lk.button kind="main" wide :href="route('customer.auth.login')">{{ translate('sign_in') }}</x-lk.button></div>
        </x-lk.door>
    @endif
@endsection
