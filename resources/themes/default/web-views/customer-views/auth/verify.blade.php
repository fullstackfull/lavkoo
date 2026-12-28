@extends('layouts.front-end.app')

@section('title', translate('verify'))

@php
    $verificationType = base64_decode(request('type'));
    $verificationText = match ($verificationType) {
        'phone_verification' => translate('we_have_sent_a_code_to_your_phone_in_a_text_message'),
        'email_verification' => translate('we_have_sent_a_code_to_your_e_mail'),
        default => translate('write_the_code_we_have_sent_you'),
    };
@endphp

@section('content')
    @if ($user_verify == 0)
        <x-lk.door object="lock" :title="translate('write_the_code')" :text="$verificationText">
            <form class="otp-form" id="sign-up-form" action="{{ route('customer.auth.verify') }}" data-verify="{{ route('customer.auth.verify') }}" data-resend="{{ route('customer.auth.resend_otp') }}" method="post" data-lk-waits>
                @csrf
                <input type="hidden" name="identity" value="{{ request('identity') }}">
                <input type="hidden" name="type" value="{{ request('type') }}">
                <input class="otp-value" type="hidden" name="token">
                <x-lk.code :seconds="$get_time">
                    <x-lk.button kind="text" class="resend-otp-button resendVerifyForm" data-url="{{ route('customer.auth.resend_otp') }}">{{ translate('send_a_new_code') }}</x-lk.button>
                </x-lk.code>
                @include('web-views.customer-views.auth.partials._recaptcha')
                <div class="lk-door__go"><x-lk.button kind="main" type="submit" wide>{{ translate('verify') }}</x-lk.button></div>
            </form>
        </x-lk.door>
    @else
        <x-lk.door data-lk-open :title="translate('hello') . ' ' . $user->f_name" :text="translate('your_account_is_confirmed_you_can_come_in_now')">
            <div class="lk-door__done"><x-lk.button kind="main" wide :href="route('customer.auth.login')">{{ translate('sign_in') }}</x-lk.button></div>
        </x-lk.door>
    @endif
@endsection
