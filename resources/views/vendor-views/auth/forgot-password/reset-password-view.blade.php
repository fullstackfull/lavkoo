<x-k.entry :title="sideBySide([translate('vendor'), translate('reset_password')])" :heading="translate('reset_password')"
           :lead="translate('choose_a_new_password_for_your_shop_account')" :line="translate('three_doors_and_you_are_back_in_your_shop')">
    <x-slot:under>@include('vendor-views.auth.partials._three-doors', ['at' => 3])</x-slot:under>

    <ol class="k-entry__steps">
        <li>{{ translate('write_the_new_password') }}.</li>
        <li>{{ translate('enter_your_confirm_password') }}.</li>
    </ol>
    <form class="needs-validation" novalidate method="POST" action="{{ route('vendor.auth.forgot-password.reset-password') }}">
        @csrf
        <input type="hidden" name="reset_token" value="{{ $token }}">
        <div class="k-entry__field">
            <div class="k-entry__label"><label for="user_password">{{ translate('new_password') }}</label></div>
            <div class="k-entry__input">
                <input type="password" class="js-toggle-password form-control password-check" name="password" required id="user_password"
                       placeholder="{{ translate('password_minimum_8_characters') }}" autocomplete="new-password"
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
            <small class="password-error" role="status"></small>
        </div>
        <div class="k-entry__field">
            <div class="k-entry__label"><label for="confirm_password">{{ translate('confirm_password') }}</label></div>
            <div class="k-entry__input">
                <input type="password" class="js-toggle-password form-control" name="confirm_password" required id="confirm_password"
                       placeholder="{{ translate('confirm_password') }}" autocomplete="new-password"
                       data-hs-toggle-password-options='{
                           "target": "#changeConfirmPassTarget",
                           "defaultClass": "is-covered",
                           "showClass": "is-shown",
                           "classChangeTarget": "#changeConfirmPassIcon"
                       }'>
                <div id="changeConfirmPassTarget" class="k-entry__eye">
                    <a href="javascript:void(0)" role="button" aria-label="{{ translate('show_password') }}"><span id="changeConfirmPassIcon" class="k-entry__lids"><x-k.icon name="eye" :size="20" /><x-k.icon name="eye-off" :size="20" /></span></a>
                </div>
            </div>
        </div>
        <button type="submit" class="k-entry__button">{{ translate('reset_password') }}</button>
    </form>
    <span id="password-error-message" data-max-character="{{translate('at_least_8_characters').'.'}}" data-uppercase-character="{{translate('at_least_one_uppercase_letter_').'(A...Z)'.'.'}}" data-lowercase-character="{{translate('at_least_one_lowercase_letter_').'(a...z)'.'.'}}"
          data-number="{{translate('at_least_one_number').'(0...9)'.'.'}}" data-symbol="{{translate('at_least_one_symbol').'(!...%)'.'.'}}"></span>

    <x-slot:scripts>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/theme.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor/forgot-password.js') }}"></script>
    </x-slot:scripts>
</x-k.entry>
