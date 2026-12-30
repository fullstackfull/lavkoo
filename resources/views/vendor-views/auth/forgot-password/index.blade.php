@php
    use App\Enums\DemoConstant;
    use App\Services\Storefront\HomeCountry;
    use App\Services\Storefront\StorefrontCatalog;
    $verificationBy = getWebConfig('vendor_forgot_password_method') ?? 'phone';
@endphp
<x-k.entry :title="translate('forgot_password')" :heading="translate('reset_password')" :line="translate('three_doors_and_you_are_back_in_your_shop')">
    <x-slot:under>@include('vendor-views.auth.partials._three-doors', ['at' => 1])</x-slot:under>
    <x-slot:styles>
        <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/plugins/intl-tel-input/css/intlTelInput.css') }}">
        <style>
            .iti__flag, .iti-flag { background-image: url('{{ dynamicAsset(path: "public/assets/backend/libs/intl-tel-input/img/flags.png") }}') !important; }
            @media (-webkit-min-device-pixel-ratio: 2), (min-resolution: 192dpi) {
                .iti__flag, .iti-flag { background-image: url('{{ dynamicAsset(path: "public/assets/backend/libs/intl-tel-input/img/flags@2x.png") }}') !important; }
            }
        </style>
    </x-slot:styles>

    <form id="vendor-forgot-password-form" action="{{ route('vendor.auth.forgot-password.index') }}" method="post">
        @csrf
        @if ($verificationBy == 'email')
            <ol class="k-entry__steps">
                <li>{{ translate('enter_your_email_address_below') }}.</li>
                <li>{{ translate('we_will_send_you_a_temporary_link_via_email') }}.</li>
                <li>{{ translate('by_clicking_the_link_to_change_your_password_on_our_secure_website') }}.</li>
            </ol>
            <div class="k-entry__field js-form-message">
                <div class="k-entry__label">
                    <label for="forgotVendorEmail">{{ translate('Email_Address') }}</label>
                    <a href="{{ route('vendor.auth.login') }}">{{ translate('back_to_login') }}</a>
                </div>
                <div class="k-entry__input">
                    <input type="email" class="form-control" name="identity" id="forgotVendorEmail" dir="ltr"
                           value="{{ old('identity') }}" placeholder="{{ translate('enter_email_address') }}" required>
                </div>
            </div>
        @else
            <ol class="k-entry__steps">
                <li>{{ translate('fill_in_your_phone_number_below') }}.</li>
                <li>{{ translate('we_will_send_you_a_temporary_OTP_via_phone') }}.</li>
                <li>{{ translate('use_the_OTP_to_change_your_password_on_our_secure_website') }}.</li>
            </ol>
            <div class="k-entry__field js-form-message">
                <div class="k-entry__label">
                    <label for="forgotVendorPassword">{{ translate('phone') }}</label>
                    <a href="{{ route('vendor.auth.login') }}">{{ translate('back_to_login') }}</a>
                </div>
                <div class="k-entry__input" dir="ltr">
                    <input type="tel" id="forgotVendorPassword" name="identity" value="{{ old('identity') }}"
                           class="form-control phone-input-with-country-picker-forgot-password"
                           placeholder="{{ translate('enter_phone_number') }}" required>
                </div>
            </div>
        @endif

        @if ($web_config['firebase_otp_verification'] && $web_config['firebase_otp_verification']['status'])
            <div class="generate-firebase-auth-recaptcha" id="firebase-auth-recaptcha-{{ rand(111, 999) }}"></div>
        @endif

        <button type="submit" id="vendor-forgot-password-btn" class="k-entry__button">
            {{ $verificationBy == 'email' ? translate('Send') : translate('Get_OTP') }}
        </button>
    </form>

    @if (config('app.mode') == 'demo')
        <div class="k-entry__demo">
            <div>
                <strong>{{ translate('demo_login') }}</strong>
                <span id="vendor-email" data-email="{{ DemoConstant::VENDOR['email'] }}">{{ translate('email') }} : {{ DemoConstant::VENDOR['email'] }}</span>
                <span id="vendor-password" data-password="{{ DemoConstant::VENDOR['password'] }}">{{ translate('password') }} : {{ DemoConstant::VENDOR['password'] }}</span>
            </div>
            <button type="button" id="copyLoginInfo" aria-label="{{ translate('copy') }}"><x-k.icon name="copy" :size="18" /></button>
        </div>
    @endif

    <x-slot:scripts>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/theme.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/toastr.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/backend/vendor/js/auth.js') }}"></script>
    </x-slot:scripts>

    <x-slot:after>
        <span class="system-default-country-code" data-value="{{ StorefrontCatalog::countryOfTheVisitor() ?? getWebConfig(name: 'country_code') ?? HomeCountry::code() }}"></span>
        <script src="{{ dynamicAsset(path: 'public/assets/backend/libs/intl-tel-input/js/intlTelInput.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/backend/libs/intl-tel-input/js/utils.js') }}"></script>
        @include('partials._words-of-borrowed-parts')
        <script src="{{ dynamicAsset(path: 'public/assets/backend/libs/intl-tel-input/js/intlTelInout-validation.js') }}"></script>
        @php($fcmCredentials = getWebConfig('fcm_credentials'))
        <span id="Firebase_Configuration_Config" 
              data-api-key="{{ $fcmCredentials['apiKey'] ?? '' }}"
              data-auth-domain="{{ $fcmCredentials['authDomain'] ?? '' }}"
              data-project-id="{{ $fcmCredentials['projectId'] ?? '' }}"
              data-storage-bucket="{{ $fcmCredentials['storageBucket'] ?? '' }}"
              data-messaging-sender-id="{{ $fcmCredentials['messagingSenderId'] ?? '' }}"
              data-app-id="{{ $fcmCredentials['appId'] ?? '' }}"
              data-measurement-id="{{ $fcmCredentials['measurementId'] ?? '' }}"
              data-csrf-token="{{ csrf_token() }}"
              data-route="{{ route('system.subscribeToTopic') }}"
              data-recaptcha-store="{{ route('g-recaptcha-response-store') }}"
              data-favicon="{{ $web_config['fav_icon']['path'] ?? '' }}"
              data-firebase-service-worker-file="{{ dynamicAsset(path: 'firebase-messaging-sw.js') }}"
              data-firebase-service-worker-scope="{{ dynamicAsset(path: 'firebase-cloud-messaging-push-scope') }}">
        </span>
        <script src="{{ dynamicAsset(path: 'public/assets/backend/libs/firebase/firebase.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/backend/libs/firebase/firebase-init.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/backend/libs/firebase/firebase-auth.js') }}"></script>
        <script>
            try {
                const topics = {!! json_encode(getFCMTopicListToSubscribe()) !!};
                subscribeToNotificationTopics(topics);
            } catch (e) {
                console.warn(e);
            }
        </script>
    </x-slot:after>
</x-k.entry>
