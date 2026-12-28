@extends('layouts.front-end.app')

@section('title', translate('vendor_Apply'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/plugin/intl-tel-input/css/intlTelInput.css') }}">
@endpush

@section('content')
    <x-lk.area name="forms" script />
    <x-lk.area name="join" script />
    <div class="container lk-join">
        @include('web-views.seller-view.auth.partial.header')

        <form id="seller-registration" class="lk-join__form" action="{{ route('vendor.auth.registration.add') }}" method="POST" enctype="multipart/form-data" novalidate
              data-lk-asks="{{ translate('this_number_is_not_complete_look_at_it_again') }}">
            @csrf
            <ol class="lk-join__way">
                @foreach ([['the_way_in', 'mail_phone_and_a_password', 'user'], ['your_shop', 'its_name_its_place_and_three_pictures', 'store']] as $place => [$name, $need, $icon])
                    <li @if ($place === 0) aria-current="step" @endif><button type="button" data-step="{{ $place }}">
                        <span class="lk-join__mark" aria-hidden="true"><x-lk.icon :name="$icon" /><x-lk.icon name="check" /></span>
                        <b>{{ translate($name) }}</b><small>{{ translate($need) }}</small>
                    </button></li>
                @endforeach
                <li><div><span class="lk-join__mark" aria-hidden="true"><x-lk.icon name="mail" /></span><b>{{ translate('then_our_answer') }}</b><small>{{ translate('we_read_it_and_write_to_you') }}</small></div></li>
            </ol>
            <x-lk.notice kind="wrong" class="lk-join__trouble" hidden data-lk-trouble data-old="{{ translate('this_page_stood_open_for_long_open_it_again') }}" data-many="{{ translate('you_have_tried_many_times_wait_a_minute_and_try_again') }}"><p></p></x-lk.notice>

            <section class="lk-join__step first-el" data-lk-step>
                <h2 tabindex="-1">{{ translate('create_an_account') }}</h2>
                <div class="lk-join__fields">
                    <x-lk.field :label="translate('email')" for="email" icon="mail" needed>
                        <input type="email" id="email" name="email" dir="ltr" autocomplete="email" maxlength="190" required>
                    </x-lk.field>
                    <x-lk.field :label="translate('phone')" for="vendor-phone" needed>
                        <input class="phone-input-with-country-picker" type="tel" id="vendor-phone" name="phone" autocomplete="tel" placeholder="{{ translate('enter_phone_number') }}" required>
                    </x-lk.field>
                    <x-lk.field :label="translate('password')" for="password" icon="lock" needed :hint="translate('at_least_8_signs_with_a_large_and_a_small_letter_a_number_and_a_mark')">
                        <input class="password-check" name="password" type="password" id="password" autocomplete="new-password" required><x-lk.eye />
                    </x-lk.field>
                    <x-lk.field :label="translate('confirm_password')" for="confirm_password" icon="lock" needed>
                        <input name="confirm_password" type="password" id="confirm_password" autocomplete="new-password" required><x-lk.eye />
                    </x-lk.field>
                </div>
                <div class="lk-join__go"><x-lk.button kind="main" class="proceed-to-next-btn">{{ translate('next_your_shop') }}</x-lk.button></div>
            </section>
            @include('web-views.seller-view.auth.partial.vendor-information-form')
        </form>

        <div class="lk-front" data-lk-front data-lk-scheme="dark">
            <span class="lk-front__glow" aria-hidden="true"></span>
            <div class="lk-front__house" aria-hidden="true">
                <span class="lk-front__logo"><x-lk.icon name="store" /></span>
                <span class="lk-front__sign"><bdi data-of="shop_name" data-empty="{{ translate('the_name_of_your_shop') }}">{{ translate('the_name_of_your_shop') }}</bdi></span>
                <span class="lk-front__awning"></span>
                <span class="lk-front__window"><x-lk.scene name="shelf" :height="120" early /></span>
                <span class="lk-front__door"></span>
            </div>
            <p>{{ translate('your_shop_front_fills_as_you_write') }}</p>
        </div>

        <section class="lk-join__done registration-success-modal" hidden>
            <div data-lk-scheme="dark" class="lk-join__arch"><x-lk.scene name="door" :height="230" /></div>
            <div>
                <h2 tabindex="-1">{{ translate('your_shop_is_with_us') }}</h2>
                <p>{{ translate('we_read_what_you_wrote_and_our_answer_comes_to') }} <bdi dir="ltr" data-lk-mail></bdi></p>
                <x-lk.button kind="line" :href="route('vendor.auth.login')">{{ translate('to_the_door_of_the_sellers') }}</x-lk.button>
            </div>
        </section>
    </div>

    <div class="lk-join__tale">
        @include('web-views.seller-view.auth.partial.why-with-us')
        @include('web-views.seller-view.auth.partial.business-process')
        @include('web-views.seller-view.auth.partial.download-app')
        @include('web-views.seller-view.auth.partial.faq')
    </div>

    <span id="get-confirm-and-cancel-button-text" data-sure="{{ translate('do_we_send_your_request') }}"
        data-message="{{ translate('we_read_it_then_write_to_your_mail_go_back_to_change_something') }}" data-confirm="{{ translate('send_the_request') }}"
        data-cancel="{{ translate('back') }}"></span>
@endsection

@push('phone_input_assets')
    @include('layouts.front-end.partials._phone-input-assets')
@endpush
