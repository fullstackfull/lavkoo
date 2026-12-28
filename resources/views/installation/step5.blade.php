@php($say = \App\Services\Installation\OpeningWords::for(request: request()))
@extends('layouts.blank', ['step' => 5])

@section('title', $say('the_account_of_the_manager'))

@section('content')
    <h1>{{ $say('the_account_of_the_manager') }}</h1>
    <p class="k-entry__lead">{{ $say('with_this_email_and_password_you_enter_the_panel') }}</p>

    <form method="POST" action="{{ route('system_settings') }}">
        @csrf
        <div class="k-opening__pair">
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="first-name">{{ $say('name_of_the_shop') }}</label></div>
                <div class="k-entry__input"><input type="text" id="first-name" class="form-control" name="company_name" autocomplete="organization" required></div>
            </div>
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="admin-name">{{ ucfirst($say('your_name')) }}</label></div>
                <div class="k-entry__input"><input type="text" id="admin-name" class="form-control" name="admin_name" autocomplete="name" required></div>
            </div>
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="admin_phone">{{ ucfirst($say('phone')) }}</label></div>
                <div class="k-entry__input"><input type="tel" id="admin_phone" class="form-control" name="admin_phone" autocomplete="tel" dir="ltr" required></div>
                <span class="k-entry__hint">{{ $say('codes_for_signing_in_go_here') }}</span>
            </div>
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="admin_email">{{ $say('email') }}</label></div>
                <div class="k-entry__input"><input type="email" id="admin_email" class="form-control" name="admin_email" autocomplete="email" placeholder="you@example.com" dir="ltr" required></div>
                <span class="k-entry__hint">{{ $say('codes_for_signing_in_go_here') }}</span>
            </div>
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="admin_password">{{ ucfirst($say('password')) }}</label></div>
                <div class="k-entry__input"><input type="password" id="admin_password" class="form-control" name="admin_password" autocomplete="new-password" minlength="8" required><button type="button" class="togglePassword k-entry__eye" aria-label="{{ $say('show_or_hide_the_password') }}"><span class="eye"><x-k.icon name="eye" :size="20" /></span><span class="eye-off"><x-k.icon name="eye-off" :size="20" /></span></button></div>
                <span class="k-entry__hint">{{ $say('at_least_eight_characters') }}</span>
            </div>
            <div class="k-entry__field k-opening__money">
                <div class="k-entry__label"><label for="currency_model">{{ $say('currencies_of_the_shop') }}</label></div>
                <div class="k-entry__input">
                    <select class="form-control form-select action-installation-currency-select" id="currency_model" name="currency_model">
                        <option value="single_currency">{{ $say('single_currency') }}</option>
                        <option value="multi_currency">{{ $say('multi_currency') }}</option>
                    </select>
                </div>
            </div>
            <p class="k-opening__rates">{{ $say('several_currencies_need_exchange_rates') }}</p>
        </div>
        <button type="submit" class="k-entry__button">{{ $say('open_the_shop') }}</button>
    </form>
@endsection
