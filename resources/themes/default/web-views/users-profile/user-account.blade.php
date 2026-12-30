@extends('layouts.front-end.app')

@use('App\Services\Platform\PasswordPolicy')
@section('title', translate('my_Profile'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/plugin/intl-tel-input/css/intlTelInput.css') }}">
@endpush

@section('content')
    <x-lk.area name="forms" script />
    @php($portrait = $customerDetail->image_full_url)
    <x-lk.room :title="translate('my_Profile')">
        <form action="{{ route('user-update') }}" method="post" id="profile_form" class="lk-profile" enctype="multipart/form-data" data-lk-waits
              data-lk-asks="{{ translate('this_number_is_not_complete_look_at_it_again') }}">
            @csrf
            <section class="lk-pane lk-profile__me">
                <div class="lk-profile__face" data-lk-scheme="dark">
                    <label for="files">
                        <span class="lk-self__niche">
                            <img id="blah" alt="" width="132" height="164" @if (($portrait['status'] ?? 404) == 200) src="{{ getStorageImages(path: $portrait, type: 'avatar') }}" @endif>
                            <b aria-hidden="true">{{ mb_substr(trim($customerDetail['f_name'] . $customerDetail['l_name']), 0, 1) }}</b>
                        </span>
                        <span class="lk-btn is-quiet is-small"><x-lk.icon name="camera" />{{ translate('change_the_picture') }}</span>
                    </label>
                    <input id="files" name="image" type="file" data-picture="person" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" data-max-size="{{ getFileUploadMaxSize() }}">
                    <x-media-guide for="person" />
                </div>
                <fieldset class="lk-profile__part">
                    <legend>{{ translate('your_name') }}</legend>
                    <x-lk.field :label="translate('first_name')" for="f_name" needed :error="$errors->first('f_name')">
                        <input type="text" id="f_name" name="f_name" data-required-msg="{{ translate('first_name_is_required') }}" value="{{ old('f_name', $customerDetail['f_name']) }}" autocomplete="given-name" required>
                    </x-lk.field>
                    <x-lk.field :label="translate('last_name')" for="l_name" needed :error="$errors->first('l_name')">
                        <input type="text" id="l_name" name="l_name" value="{{ old('l_name', $customerDetail['l_name']) }}" autocomplete="family-name" required>
                    </x-lk.field>
                </fieldset>
            </section>

            <section class="lk-pane">
                <fieldset class="lk-profile__part is-pair">
                    <legend>{{ translate('how_we_reach_you') }}</legend>
                    <div>
                        <x-lk.field :label="translate('phone_number')" for="phone" :error="$errors->first('phone')">
                            <input class="phone-input-with-country-picker" id="phone" type="tel" name="phone" value="{{ old('phone', $customerDetail['phone']) }}" placeholder="{{ translate('enter_phone_number') }}" autocomplete="tel" required
                                {{ $customerDetail['is_phone_verified'] ? 'disabled' : '' }}>
                        </x-lk.field>
                        @if($customerDetail['phone'] && getLoginConfig(key: 'phone_verification'))
                            @if($customerDetail['is_phone_verified'])
                                <p class="lk-proof is-good"><x-lk.icon name="check-circle" size="18" />{{ translate('Your_phone_is_verified') }}</p>
                            @else
                                <p class="lk-proof"><x-lk.icon name="clock" size="18" />{{ translate('Phone_not_verified.') }} {{ translate('Please_verify_through_the_user_app') }}</p>
                            @endif
                        @endif
                    </div>
                    <div>
                        <x-lk.field :label="translate('email')" for="account-email" icon="mail" :error="$errors->first('email')">
                            <input type="email" id="account-email" name="email" value="{{ old('email', $customerDetail['email']) }}" dir="ltr" autocomplete="email">
                        </x-lk.field>
                        @if($customerDetail['email'] && getLoginConfig(key: 'email_verification'))
                            @if($customerDetail['is_email_verified'])
                                <p class="lk-proof is-good"><x-lk.icon name="check-circle" size="18" />{{ translate('Your_email_is_verified') }}</p>
                            @else
                                <p class="lk-proof"><x-lk.icon name="clock" size="18" />{{ translate('Email_not_verified.') }} {{ translate('Please_verify_through_the_user_app') }}</p>
                            @endif
                        @endif
                    </div>
                    {{-- The marketing choice, shown only while the store asks for one (A2-13); it draws nothing by default. --}}
                    @include('web-views.partials._marketing-consent-boxes', ['marketingConsentCustomerId' => auth('customer')->id()])
                </fieldset>
            </section>

            <section class="lk-pane">
                <fieldset class="lk-profile__part is-pair">
                    <legend>{{ translate('password') }}<small>{{ translate('leave_it_empty_to_keep_your_password') }}</small></legend>
                    <x-lk.field :label="translate('new_password')" for="password" icon="lock" :hint="app(PasswordPolicy::class)->sentence()" :error="$errors->first('password')">
                        <input name="password" type="password" id="password" autocomplete="new-password" minlength="{{ app(PasswordPolicy::class)->minimumLength() }}">
                        <x-lk.eye />
                    </x-lk.field>
                    <x-lk.field :label="translate('the_password_once_more')" for="confirm_password" icon="lock" :error="$errors->first('confirm_password')">
                        <input name="confirm_password" type="password" id="confirm_password" autocomplete="new-password">
                        <x-lk.eye />
                    </x-lk.field>
                    <x-lk.field :label="translate('your_present_password')" for="current_password" icon="lock" :hint="translate('only_for_a_new_password_or_another_email_or_phone_number')" :error="$errors->first('current_password')">
                        <input name="current_password" type="password" id="current_password" autocomplete="current-password">
                        <x-lk.eye />
                    </x-lk.field>
                </fieldset>
            </section>

            <div class="lk-profile__end">
                <x-lk.button kind="main" type="submit">{{ translate('save_Changes') }}</x-lk.button>
                <x-lk.button kind="text" data-lk-open="account-goes">{{ translate('delete_account') }}</x-lk.button>
            </div>
        </form>
        @include('web-views.partials._account-data-copy')
    </x-lk.room>
    @include('web-views.partials._account-goes')
@endsection

@push('phone_input_assets')
    @include('layouts.front-end.partials._phone-input-assets')
@endpush
