@extends('layouts.front-end.app')

@section('title', translate('forgot_Password'))

@section('content')
    <x-lk.door object="lock" :title="translate('forgot_your_password')" :text="translate($mayBeAMail ? 'write_your_phone_number_or_your_email_and_we_send_you_what_you_need_to_choose_a_new_password' : 'write_your_phone_number_and_we_send_you_a_code_so_that_you_can_choose_a_new_password')"
               :steps="[[translate($mayBeAMail ? 'email_or_phone' : 'your_phone'), 'phone'], [translate('the_code'), 'message'], [translate('new_password'), 'lock']]">
        <form action="{{ route('customer.auth.forgot-password') }}" method="post" id="customer-forgot-password-form" data-lk-waits>
            @csrf
            <x-lk.field :label="translate($mayBeAMail ? 'email_or_phone' : 'phone_number')" for="recover-phone" icon="phone" :hint="strtr(translate('begin_a_number_with_the_code_of_the_country_like_:code'), [':code' => $diallingCode])">
                <input class="clean-phone-input-value" id="recover-phone" type="text" inputmode="{{ $mayBeAMail ? 'email' : 'tel' }}" name="identity" dir="ltr" placeholder="+{{ $diallingCode }}" autocomplete="{{ $mayBeAMail ? 'username' : 'tel' }}" required>
            </x-lk.field>
            @include('web-views.customer-views.auth.partials._recaptcha')
            <div class="lk-door__go"><x-lk.button kind="main" type="submit" wide>{{ translate('send_the_code') }}</x-lk.button></div>
        </form>
        <p class="lk-door__other">{{ translate('do_you_remember_it') }}<a href="{{ route('customer.auth.login') }}">{{ translate('sign_in') }}</a></p>
    </x-lk.door>
@endsection
