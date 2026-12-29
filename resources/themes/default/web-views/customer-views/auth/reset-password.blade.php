@extends('layouts.front-end.app')

@section('title', translate('reset_password'))

@section('content')
    <x-lk.door object="lock" :title="translate('choose_a_new_password')" :text="translate('from_now_on_you_sign_in_with_it')"
               :steps="[[translate('your_phone'), 'phone'], [translate('the_code'), 'message'], [translate('new_password'), 'lock']]" :at="2">
        <form class="lk-recover__form" method="POST" action="{{ route('customer.auth.password-recovery') }}" data-lk-waits>
            @csrf
            <input type="hidden" name="reset_token" value="{{ $token }}" required>
            <input type="hidden" name="identity" value="{{ request('identity') }}" required>
            <x-lk.field :label="translate('new_password')" for="new-password" icon="lock" :hint="translate('minimum_8_characters_long')">
                <input id="new-password" name="password" type="password" autocomplete="new-password" required>
                <x-lk.eye />
            </x-lk.field>
            <x-lk.field :label="translate('the_password_once_more')" for="confirm-password" icon="lock">
                <input id="confirm-password" name="confirm_password" type="password" autocomplete="new-password" required>
                <x-lk.eye />
            </x-lk.field>
            <div class="lk-door__go"><x-lk.button kind="main" type="submit" wide>{{ translate('save_the_password') }}</x-lk.button></div>
        </form>
    </x-lk.door>
@endsection
