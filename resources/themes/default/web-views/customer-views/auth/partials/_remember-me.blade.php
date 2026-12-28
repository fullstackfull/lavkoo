<div class="lk-door__line">
    <x-lk.choice many plain :title="translate('remember_me')">
        <x-slot:input><input type="checkbox" name="remember" @checked(old('remember'))></x-slot:input>
    </x-lk.choice>
    @if (isset($forgotPassword) && $forgotPassword)
        <a href="{{ route('customer.auth.recover-password') }}">{{ translate('forgot_your_password') }}</a>
    @endif
</div>
