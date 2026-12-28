<x-k.entry :title="translate('staff_sign_in')" :heading="translate('staff_sign_in')"
           :lead="translate('sign_in_with_what_the_owner_of_the_shop_gave_you')" :line="translate('everybody_finds_the_door_of_their_own_work')">
    <x-slot:under>@include('vendor-views.auth.partials._work-doors')</x-slot:under>

    <form action="{{ route('vendor.staff-auth.login.submit') }}" method="post">
        @csrf
        <div class="k-entry__field">
            <div class="k-entry__label"><label for="staff-email">{{ translate('email') }}</label></div>
            <input type="email" id="staff-email" name="email" class="form-control" dir="ltr" required value="{{ old('email') }}" autocomplete="username">
            @error('email') <small class="text-danger">{{ $message }}</small> @enderror
        </div>
        <div class="k-entry__field">
            <div class="k-entry__label"><label for="staff-password">{{ translate('password') }}</label></div>
            <div class="k-entry__input">
                <input type="password" id="staff-password" name="password" class="js-toggle-password form-control" required autocomplete="current-password"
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
            @error('password') <small class="text-danger">{{ $message }}</small> @enderror
        </div>
        <button type="submit" class="k-entry__button">{{ translate('login') }}</button>
    </form>

    <div class="k-entry__or">{{ translate('or') }}</div>
    <a href="{{ route('vendor.auth.login') }}" class="k-entry__button k-entry__button--quiet">{{ translate('shop_owner_login') }}</a>

    <x-slot:scripts>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/theme.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor/login.js') }}"></script>
    </x-slot:scripts>
</x-k.entry>
