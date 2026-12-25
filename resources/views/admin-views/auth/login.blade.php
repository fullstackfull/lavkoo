@php use App\Enums\DemoConstant; @endphp
<x-k.entry panel="admin" :title="translate($role) . ' | ' . translate('login')" :heading="translate('sign_in')"
           :lead="translate('sign_in_to_run_the_stores')" :line="translate('every_shop_every_order_one_place')">
    <x-slot:styles>
        <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/backend/webfonts/uicons-regular-rounded.css') }}">
        <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/backend/webfonts/uicons-solid-rounded.css') }}">
    </x-slot:styles>

    <form action="{{ route('login') }}" method="post" id="admin-login-form" class="admin-login-form-form">
        @csrf
        <input type="hidden" name="role" id="role" value="{{ $role }}">

        <div class="k-entry__field js-form-message">
            <div class="k-entry__label"><label for="signingAdminEmail">{{ translate('your_email') }}</label></div>
            <div class="k-entry__input">
                <input type="email" class="form-control" name="email" id="signingAdminEmail" dir="ltr"
                       placeholder="email@address.com" value="{{ old('email') }}" autocomplete="email" required>
            </div>
        </div>

        <div class="k-entry__field js-form-message">
            <div class="k-entry__label"><label for="signingAdminPassword">{{ translate('password') }}</label></div>
            <div class="k-entry__input">
                <input type="password" class="js-toggle-password form-control" name="password" id="signingAdminPassword"
                       placeholder="{{ translate('Minimum_8_characters_required') }}" autocomplete="current-password" required>
                <a id="changePassTarget" class="k-entry__eye changePassTarget" href="javascript:void(0)" role="button" aria-label="{{ translate('show_password') }}">
                    <i id="changePassIcon" class="fi fi-sr-eye-crossed" aria-hidden="true"></i>
                </a>
            </div>
        </div>

        @if ($asksForACode)
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="signingAdminCode">{{ translate('code_from_your_authenticator_app') }}</label></div>
                <div class="k-entry__input">
                    <input type="text" class="form-control" name="{{ \App\Services\Staff\AdminSecondFactor::CODE_FIELD }}" id="signingAdminCode" maxlength="32"
                           autocomplete="one-time-code" autocapitalize="off" spellcheck="false" aria-describedby="signingAdminCodeHelp">
                </div>
                <small id="signingAdminCodeHelp" class="k-entry__hint">
                    {{ translate('only_the_accounts_of_the_top_management_need_it_and_a_recovery_code_is_taken_in_its_place') }}
                </small>
            </div>
        @endif

        <div class="k-entry__remember">
            <input type="checkbox" id="termsCheckbox" name="remember">
            <label for="termsCheckbox">{{ translate('remember_me') }}</label>
        </div>

        <button type="submit" id="admin-login-btn" class="k-entry__button">{{ translate('sign_in') }}</button>
    </form>

    @if (config('app.mode') == 'demo')
        <div class="k-entry__demo">
            <div>
                <strong>{{ translate('demo_login') }}</strong>
                <span id="admin-email" data-email="{{ DemoConstant::ADMIN['email'] }}">{{ translate('email') }} : {{ DemoConstant::ADMIN['email'] }}</span>
                <span id="admin-password" data-password="{{ DemoConstant::ADMIN['password'] }}">{{ translate('password') }} : {{ DemoConstant::ADMIN['password'] }}</span>
            </div>
            <button type="button" id="copyLoginInfo" aria-label="{{ translate('copy') }}"><i class="fi fi-rr-copy" aria-hidden="true"></i></button>
        </div>
    @endif
    @if (SOFTWARE_VERSION)
        <p class="k-entry__hint">v{{ SOFTWARE_VERSION }}</p>
    @endif

    <x-slot:scripts>
        <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/libs/jquery/jquery-3.7.1.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/backend/libs/bootstrap/bootstrap.bundle.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/script.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/script-extended.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/auth.js') }}"></script>
    </x-slot:scripts>
</x-k.entry>
