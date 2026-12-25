<x-k.entry :title="translate('staff_login')" :heading="translate('staff_login')"
           :lead="translate('sign_in_with_the_credentials_your_shop_owner_gave_you')" :line="translate('your_orders_products_and_payouts_in_one_place')">
    <form action="{{ route('vendor.staff-auth.login.submit') }}" method="post">
        @csrf
        <div class="k-entry__field">
            <div class="k-entry__label"><label for="staff-email">{{ translate('email') }}</label></div>
            <input type="email" id="staff-email" name="email" class="form-control" dir="ltr" required value="{{ old('email') }}" autocomplete="username">
            @error('email') <small class="text-danger">{{ $message }}</small> @enderror
        </div>
        <div class="k-entry__field">
            <div class="k-entry__label"><label for="staff-password">{{ translate('password') }}</label></div>
            <input type="password" id="staff-password" name="password" class="form-control" required autocomplete="current-password">
            @error('password') <small class="text-danger">{{ $message }}</small> @enderror
        </div>
        <button type="submit" class="k-entry__button">{{ translate('login') }}</button>
    </form>

    <div class="k-entry__or">{{ translate('or') }}</div>
    <a href="{{ route('vendor.auth.login') }}" class="k-entry__button k-entry__button--quiet">{{ translate('shop_owner_login') }}</a>
</x-k.entry>
