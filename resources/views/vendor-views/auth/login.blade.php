@php use App\Enums\DemoConstant; @endphp
<x-k.entry :title="translate('vendor_Login')" :heading="translate('Vendor_Login')" :lead="translate('sign_in_to_run_your_shop')" :line="translate('your_orders_products_and_payouts_in_one_place')">

    <x-slot:under>@include('vendor-views.auth.partials._shop-front')</x-slot:under>

    <form action="{{ route('vendor.auth.login') }}" method="post" id="vendor-login-form">
        @csrf
        <div class="k-entry__field js-form-message">
            <div class="k-entry__label"><label for="signingVendorEmail">{{ translate('your_email') }}</label></div>
            <div class="k-entry__input">
                <input type="email" class="form-control" name="email" id="signingVendorEmail" dir="ltr" placeholder="name@example.com"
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
                           "defaultClass": "is-covered",
                           "showClass": "is-shown",
                           "classChangeTarget": "#changePassIcon"
                       }'>
                <div id="changePassTarget" class="k-entry__eye">
                    <a href="javascript:void(0)" role="button" aria-label="{{ translate('show_password') }}"><span id="changePassIcon" class="k-entry__lids"><x-k.icon name="eye" :size="20" /><x-k.icon name="eye-off" :size="20" /></span></a>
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
    <p class="k-entry__aside">{{ translate('do_you_work_in_a_shop') }} <a href="{{ route('vendor.staff-auth.login') }}">{{ translate('the_door_for_the_staff') }}</a></p>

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
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor/login.js') }}"></script>
    </x-slot:scripts>
</x-k.entry>
