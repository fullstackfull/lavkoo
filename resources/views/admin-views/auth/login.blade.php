@php
    use App\Enums\DemoConstant;
    use App\Services\Storefront\StorefrontChoice;

    $markets = app(StorefrontChoice::class)->offered();
@endphp
<x-k.entry panel="admin" :title="sideBySide([translate($role), translate('login')])" :heading="translate('sign_in')"
           :lead="translate('sign_in_to_run_the_stores')" :line="translate('every_shop_every_order_one_place')">
    @if ($markets !== [])
        <x-slot:under>
            <ul class="k-entry__shops">
                @foreach ($markets as $market)
                    <li><i aria-hidden="true"></i><x-k.flag :market="$market['country']" :size="18" /><span>{{ $market['name'] }}</span></li>
                @endforeach
            </ul>
        </x-slot:under>
    @endif

    <form action="{{ route('login') }}" method="post" id="admin-login-form" class="admin-login-form-form">
        @csrf
        <input type="hidden" name="role" id="role" value="{{ $role }}">

        <div class="k-entry__field js-form-message">
            <div class="k-entry__label"><label for="signingAdminEmail">{{ translate('your_email') }}</label></div>
            <div class="k-entry__input">
                <input type="email" class="form-control" name="email" id="signingAdminEmail" dir="ltr"
                       placeholder="name@example.com" value="{{ old('email') }}" autocomplete="email" required>
            </div>
        </div>

        <div class="k-entry__field js-form-message">
            <div class="k-entry__label"><label for="signingAdminPassword">{{ translate('password') }}</label></div>
            <div class="k-entry__input">
                <input type="password" class="js-toggle-password form-control" name="password" id="signingAdminPassword"
                       autocomplete="current-password" required>
                <a id="changePassTarget" class="k-entry__eye changePassTarget" href="javascript:void(0)" role="button" aria-label="{{ translate('show_password') }}">
                    <span id="changePassIcon"><x-k.icon name="eye" :size="20" /></span>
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
                <span id="admin-email" data-email="{{ DemoConstant::ADMIN['email'] }}">{{ translate('email') }}: {{ DemoConstant::ADMIN['email'] }}</span>
                <span id="admin-password" data-password="{{ DemoConstant::ADMIN['password'] }}">{{ translate('password') }}: {{ DemoConstant::ADMIN['password'] }}</span>
            </div>
            <button type="button" id="copyLoginInfo" aria-label="{{ translate('copy') }}"><x-k.icon name="copy" :size="18" /></button>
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
