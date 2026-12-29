@extends('layouts.front-end.app')

@section('title', translate('register'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/plugin/intl-tel-input/css/intlTelInput.css') }}">
@endpush

@section('content')
    <x-lk.door wide :title="translate('open_your_account')" :text="translate('one_account_keeps_your_orders_your_addresses_and_your_wishlist')">
        <form id="customer-register-form" action="{{ route('customer.auth.sign-up') }}" method="post">
            @csrf
            <fieldset class="lk-door__part">
                <legend>{{ translate('your_name') }}</legend>
                <div class="lk-door__pair">
                    <x-lk.field :label="translate('first_name')" for="first-name">
                        <input id="first-name" type="text" name="f_name" value="{{ old('f_name') }}" autocomplete="given-name" required>
                    </x-lk.field>
                    <x-lk.field :label="translate('last_name')" for="last-name">
                        <input id="last-name" type="text" name="l_name" value="{{ old('l_name') }}" autocomplete="family-name" required>
                    </x-lk.field>
                </div>
            </fieldset>
            <fieldset class="lk-door__part">
                <legend>{{ translate('how_we_reach_you') }}</legend>
                <div class="lk-door__pair">
                    <x-lk.field :label="translate('phone_number')">
                        <input class="phone-input-with-country-picker" type="tel" name="phone" value="{{ old('phone') }}" aria-label="{{ translate('phone_number') }}" placeholder="{{ translate('enter_phone_number') }}" autocomplete="tel" required>
                    </x-lk.field>
                    <x-lk.field :label="translate('email')" for="email" icon="mail">
                        <input id="email" type="email" name="email" value="{{ old('email') }}" placeholder="name@example.com" dir="ltr" autocomplete="email" required>
                    </x-lk.field>
                </div>
            </fieldset>
            <fieldset class="lk-door__part">
                <legend>{{ translate('password') }}</legend>
                <div class="lk-door__pair">
                    <x-lk.field :label="translate('password')" for="si-password" icon="lock" :hint="translate('minimum_8_characters_long')">
                        <input id="si-password" type="password" name="password" autocomplete="new-password" required>
                        <x-lk.eye />
                    </x-lk.field>
                    <x-lk.field :label="translate('the_password_once_more')" for="si-confirm-password" icon="lock">
                        <input id="si-confirm-password" type="password" name="con_password" autocomplete="new-password" required>
                        <x-lk.eye />
                    </x-lk.field>
                </div>
            </fieldset>
            @if ($web_config['ref_earning_status'])
                <x-lk.field :label="translate('refer_code')" for="referral_code" icon="gift" free :hint="translate('if_a_friend_sent_you_a_code_write_it_here')">
                    <input id="referral_code" type="text" name="referral_code" value="{{ old('referral_code') }}" dir="ltr" autocomplete="off">
                </x-lk.field>
            @endif
            <div class="lk-door__ticks">
                <x-lk.choice many plain>
                    <x-slot:input><input type="checkbox" name="remember" id="inputChecked"></x-slot:input>
                    <span>{{ translate('i_agree_to_Your') }} <a target="_blank" href="{{ businessPageUrl(slug: 'terms-and-conditions') }}">{{ translate('terms_and_condition') }}</a></span>
                </x-lk.choice>
                {{-- The marketing choice, shown only while the store asks for one (A2-13); it draws nothing by default. --}}
                @include('web-views.partials._marketing-consent-boxes')
            </div>
            @include('web-views.customer-views.auth.partials._recaptcha')
            <div class="lk-door__go">
                <x-lk.button kind="main" type="submit" id="sign-up" wide disabled>{{ translate('sign_up') }}</x-lk.button>
                <p class="lk-door__why">{{ translate('the_button_wakes_when_you_agree_to_the_terms') }}</p>
            </div>
        </form>

        @if (isset($web_config['customer_login_options']['social_login']) && $web_config['customer_login_options']['social_login'])
            @if ($web_config['social_login_text'])<div class="lk-door__or">{{ translate('or_continue_with') }}</div>@endif
            <div class="lk-door__elsewhere">@include('web-views.customer-views.auth.partials._elsewhere')</div>
        @endif
        <p class="lk-door__other">{{ translate('do_you_have_an_account') }}<a href="{{ route('customer.auth.login') }}">{{ translate('sign_in') }}</a></p>
    </x-lk.door>
@endsection

@push('phone_input_assets')
    @include('layouts.front-end.partials._phone-input-assets')
@endpush
