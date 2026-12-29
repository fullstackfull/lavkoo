@extends('layouts.front-end.app')

@section('title', translate('OTP_verification'))

@section('content')
    <x-lk.door object="lock" :title="translate('write_the_code')"
               :steps="[[translate('your_phone'), 'phone'], [translate('the_code'), 'message'], [translate('new_password'), 'lock']]" :at="1">
        <p class="lk-door__text">{{ translate('we_have_sent_it_to') }} <bdi dir="ltr">{{ '******' . substr((string) request('identity'), -4) }}</bdi></p>
        <form class="otp-form" action="{{ route('customer.auth.otp-verification') }}" method="post" data-lk-waits>
            @csrf
            <input class="otp-value" type="hidden" name="otp">
            <x-lk.code :seconds="$time_count">
                <x-lk.button kind="text" class="resend-otp-button" id="customerOtpVerify" data-identity="{{ request('identity') }}" data-url="{{ route('customer.auth.resend-otp-reset-password') }}">{{ translate('send_a_new_code') }}</x-lk.button>
            </x-lk.code>
            <div class="lk-door__go"><x-lk.button kind="main" type="submit" wide>{{ translate('verify') }}</x-lk.button></div>
        </form>
    </x-lk.door>
@endsection
