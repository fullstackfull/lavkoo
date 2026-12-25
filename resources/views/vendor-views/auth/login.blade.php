@php use App\Enums\DemoConstant; @endphp
<x-k.entry :title="translate('vendor_Login')" :heading="translate('Vendor_Login')" :lead="translate('sign_in_to_run_your_shop')" :line="translate('your_orders_products_and_payouts_in_one_place')">
    <x-slot:styles>
        <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/vendor/icon-set/style.css') }}">
    </x-slot:styles>

    <form action="{{ route('vendor.auth.login') }}" method="post" id="vendor-login-form">
        @csrf
        <div class="k-entry__field js-form-message">
            <div class="k-entry__label"><label for="signingVendorEmail">{{ translate('your_email') }}</label></div>
            <div class="k-entry__input">
                <input type="email" class="form-control" name="email" id="signingVendorEmail" dir="ltr" placeholder="email@address.com"
                       value="{{ old('email') }}" autocomplete="email" required data-msg="{{ translate('please_enter_a_valid_email_address') }}">
            </div>
        </div>

        <div class="k-entry__field js-form-message">
            <div class="k-entry__label">
                <label for="signingVendorPassword">{{ translate('password') }}</label>
                <a href="{{ route('vendor.auth.forgot-password.index') }}">{{ translate('forgot_password') }}</a>
            </div>
            <div class="k-entry__input">
                <input type="password" class="js-toggle-password form-control" name="password" id="signingVendorPassword"
                       placeholder="{{ translate('8+_characters_required') }}" autocomplete="current-password" required
                       data-hs-toggle-password-options='{
                           "target": "#changePassTarget",
                           "defaultClass": "tio-hidden-outlined",
                           "showClass": "tio-visible-outlined",
                           "classChangeTarget": "#changePassIcon"
                       }'>
                <div id="changePassTarget" class="k-entry__eye">
                    <a href="javascript:void(0)" role="button" aria-label="{{ translate('show_password') }}"><i id="changePassIcon" class="tio-visible-outlined" aria-hidden="true"></i></a>
                </div>
            </div>
        </div>

        <div class="k-entry__remember">
            <input type="checkbox" id="termsCheckbox" name="remember">
            <label for="termsCheckbox">{{ translate('remember_me') }}</label>
        </div>

        <button type="submit" id="vendorLoginBtn" class="k-entry__button">{{ translate('sign_in') }}</button>
    </form>

    <div class="k-entry__or">{{ translate('or') }}</div>
    <a href="{{ route('vendor.auth.registration.index') }}" class="k-entry__button k-entry__button--quiet">{{ translate('Register_New_Account') }}</a>

    @if (config('app.mode') == 'demo')
        <div class="k-entry__demo">
            <div>
                <strong>{{ translate('demo_login') }}</strong>
                <span id="vendor-email" data-email="{{ DemoConstant::VENDOR['email'] }}">{{ translate('email') }} : {{ DemoConstant::VENDOR['email'] }}</span>
                <span id="vendor-password" data-password="{{ DemoConstant::VENDOR['password'] }}">{{ translate('password') }} : {{ DemoConstant::VENDOR['password'] }}</span>
            </div>
            <button type="button" id="copyLoginInfo" aria-label="{{ translate('copy') }}"><i class="tio-copy" aria-hidden="true"></i></button>
        </div>
    @endif

    <x-slot:scripts>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/theme.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/toastr.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor/login.js') }}"></script>
    </x-slot:scripts>
</x-k.entry>
