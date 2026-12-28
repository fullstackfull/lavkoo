@extends('layouts.front-end.app')

@section('title', translate('Update_Info'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/plugin/intl-tel-input/css/intlTelInput.css') }}">
@endpush

@section('content')
    <x-lk.door :title="translate('one_last_step')" :text="$updateType == 'social' ? translate('write_your_name_and_your_phone_number_and_your_account_is_ready') : translate('write_your_name_and_your_account_is_ready')">
        <form id="sign-up-form" action="{{ $updateType == 'social' ? route('customer.auth.social-login-confirmation.update') : route('customer.auth.login.update-info') }}" method="post" data-lk-waits>
            @csrf
            <input type="hidden" name="identity" value="{{ $identity }}">
            <x-lk.field :label="translate('your_name')" for="user-name" icon="user">
                <input type="text" name="name" id="user-name" value="{{ request('fullName') ? base64_decode(request('fullName')) : '' }}" placeholder="{{ translate('Enter_your_name') }}" autocomplete="name" required>
            </x-lk.field>
            @if ($updateType == 'otp')
                <x-lk.field :label="translate('Email')" for="user-email" icon="mail" free>
                    <input type="email" name="email" id="user-email" dir="ltr" placeholder="name@example.com" autocomplete="email">
                </x-lk.field>
            @elseif ($updateType == 'social')
                <x-lk.field :label="translate('phone_number')">
                    <input class="phone-input-with-country-picker" type="tel" value="{{ old('phone') }}" name="phone" aria-label="{{ translate('phone_number') }}" placeholder="{{ translate('enter_phone_number') }}" autocomplete="tel" required>
                </x-lk.field>
            @endif
            @include('web-views.customer-views.auth.partials._recaptcha')
            <div class="lk-door__ticks">@include('web-views.partials._marketing-consent-boxes')</div>
            <div class="lk-door__go"><x-lk.button kind="main" type="submit" id="customerInfoUpdateBtn" wide>{{ translate('finish_and_come_in') }}</x-lk.button></div>
        </form>
    </x-lk.door>

    @if ($updateType == 'social')
        @include(VIEW_FILE_NAMES['modal_for_social_media_user_view'])
    @endif
@endsection

@push('script')
    @if ($user)
        <script>
            $(document).ready(function() {
                $('#social-media-user-modal').modal('show');
            })
        </script>
    @endif
@endpush

@push('phone_input_assets')
    @include('layouts.front-end.partials._phone-input-assets')
@endpush
